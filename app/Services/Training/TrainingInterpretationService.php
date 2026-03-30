<?php

namespace App\Services\Training;

use App\Ai\Agents\TrainingInterpretationAgent;
use App\Models\TrainingExample;
use App\Support\Debug\TrainingDebugLogger;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

class TrainingInterpretationService
{
    public function __construct(
        private readonly RetrieveSimilarTrainingExamplesService $retrieveSimilarTrainingExamplesService,
    ) {}

    /**
     * @param  list<array{role: string, content: string}>  $history
     * @param  array<int, string>  $contextHints
     * @return array{interpreted_text: string, raw_response: array<string, mixed>}
     */
    public function interpret(
        string $rawTranscript,
        array $history = [],
        ?string $sessionSubject = null,
        array $contextHints = [],
        ?int $languageId = null,
        ?array $queryUtteranceEmbedding = null,
    ): array {
        $similarExamples = $this->retrieveSimilarTrainingExamplesService->search(
            $this->buildRetrievalQuery($rawTranscript, $sessionSubject, $contextHints),
            $this->retrievalLimit(),
            languageId: $languageId,
            utteranceEmbedding: $queryUtteranceEmbedding,
        );

        $provider = (string) config('training.interpretation.provider');
        $model = (string) config('training.interpretation.model');
        $timeout = (int) config('training.interpretation.timeout');

        try {
            $response = TrainingInterpretationAgent::make(
                history: $history,
                sessionSubject: $sessionSubject,
            )->prompt(
                $this->buildInterpretationPrompt($rawTranscript, $similarExamples),
                provider: $provider,
                model: $model,
                timeout: $timeout,
            );
        } catch (Throwable $exception) {
            return $this->fallbackInterpretation(
                $rawTranscript,
                $provider,
                $model,
                $similarExamples->count(),
                $exception,
            );
        }

        $interpretedText = trim((string) $response);

        if ($interpretedText === '') {
            return $this->fallbackInterpretation(
                $rawTranscript,
                $provider,
                $model,
                $similarExamples->count(),
            );
        }

        TrainingDebugLogger::interpretation([
            'raw_transcript' => $rawTranscript,
            'interpreted_text' => $interpretedText,
            'used_retrieved_examples' => $similarExamples->isNotEmpty(),
            'injected_examples_count' => min($similarExamples->count(), $this->retrievalLimit()),
        ]);

        return [
            'interpreted_text' => $interpretedText,
            'raw_response' => [
                ...$response->meta->toArray(),
                'usage' => $response->usage->toArray(),
                'text' => $interpretedText,
            ],
        ];
    }

    /**
     * @return array{interpreted_text: string, raw_response: array<string, mixed>}
     */
    private function fallbackInterpretation(
        string $rawTranscript,
        string $provider,
        string $model,
        int $retrievedExamplesCount = 0,
        ?Throwable $exception = null,
    ): array {
        $interpretedText = trim($rawTranscript);

        TrainingDebugLogger::interpretation([
            'raw_transcript' => $rawTranscript,
            'interpreted_text' => $interpretedText,
            'used_retrieved_examples' => $retrievedExamplesCount > 0,
            'injected_examples_count' => min($retrievedExamplesCount, $this->retrievalLimit()),
            'fallback' => true,
            'error' => filled(trim((string) $exception?->getMessage())) ? trim((string) $exception?->getMessage()) : null,
        ]);

        return [
            'interpreted_text' => $interpretedText,
            'raw_response' => array_filter([
                'provider' => $provider,
                'model' => $model,
                'fallback' => true,
                'source' => 'raw_transcript',
                'text' => $interpretedText,
                'error' => filled(trim((string) $exception?->getMessage())) ? trim((string) $exception?->getMessage()) : null,
            ], fn (mixed $value): bool => $value !== null),
        ];
    }

    /**
     * @param  array<int, string>  $contextHints
     */
    private function buildRetrievalQuery(string $rawTranscript, ?string $sessionSubject, array $contextHints): string
    {
        $sections = array_filter([
            "Raw transcript:\n".trim($rawTranscript),
            filled($sessionSubject) ? "Session subject:\n".trim($sessionSubject) : null,
            $contextHints !== []
                ? "Context hints:\n".collect($contextHints)
                    ->map(fn (string $hint): string => trim($hint))
                    ->filter()
                    ->implode("\n")
                : null,
        ]);

        return implode("\n\n", $sections);
    }

    /**
     * @param  Collection<int, TrainingExample>  $similarExamples
     */
    private function buildInterpretationPrompt(string $rawTranscript, Collection $similarExamples): string
    {
        $rawTranscript = trim($rawTranscript);
        $retrievedExamplesSection = $this->buildRetrievedExamplesSection($similarExamples);

        if ($retrievedExamplesSection === null) {
            return $rawTranscript;
        }

        return implode("\n\n", [
            'Use the similar corrected examples below as guidance. Preserve full meaning and sentence structure when the transcript is already clear. Do not invent details, summarize, shorten, compress, or reduce the text to keywords or fragments. Prefer exact technical terms only when the transcript is supported by those prior corrections. If unsure, stay close to the transcript.',
            'Similar corrected examples:',
            $retrievedExamplesSection,
            "Current raw transcript:\n{$rawTranscript}",
        ]);
    }

    /**
     * @param  Collection<int, TrainingExample>  $similarExamples
     */
    private function buildRetrievedExamplesSection(Collection $similarExamples): ?string
    {
        if ($similarExamples->isEmpty()) {
            return null;
        }

        return $similarExamples
            ->take($this->retrievalLimit())
            ->values()
            ->map(function (TrainingExample $trainingExample, int $index): string {
                $trainingExample->loadMissing('message');

                $sections = array_filter([
                    sprintf('Example %d', $index + 1),
                    $this->formatExampleField('Raw transcript', $trainingExample->message?->raw_transcript),
                    $this->formatExampleField('Previous interpreted text', $trainingExample->message?->interpreted_text),
                    $this->formatExampleField('Trusted meaning', $trainingExample->message?->content),
                ]);

                return implode("\n", $sections);
            })
            ->implode("\n\n");
    }

    private function formatExampleField(string $label, ?string $value): ?string
    {
        if (! filled($value)) {
            return null;
        }

        return sprintf('%s: %s', $label, trim($value));
    }

    private function retrievalLimit(): int
    {
        return max(3, min((int) config('training.embeddings.default_limit', 5), 5));
    }
}
