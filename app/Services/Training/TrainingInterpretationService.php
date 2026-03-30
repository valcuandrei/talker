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
     * @return array{
     *     interpreted_text: string,
     *     raw_response: array<string, mixed>,
     *     retrieval_summary: array{
     *         examples_used: int,
     *         strongest_text_similarity: float|null,
     *         strongest_audio_similarity: float|null
     *     }
     * }
     */
    public function interpret(
        string $rawTranscript,
        array $history = [],
        ?string $sessionSubject = null,
        array $contextHints = [],
        ?int $languageId = null,
        ?array $queryUtteranceEmbedding = null,
    ): array {
        $startedAt = microtime(true);
        $retrievalSkipReason = null;

        try {
            $similarExamples = $this->retrieveSimilarTrainingExamplesService->search(
                $this->buildRetrievalQuery($rawTranscript, $sessionSubject, $contextHints),
                $this->retrievalLimit(),
                languageId: $languageId,
                utteranceEmbedding: $queryUtteranceEmbedding,
            );
        } catch (Throwable $exception) {
            report($exception);
            $retrievalSkipReason = 'retrieval_failure';
            $similarExamples = new Collection;
        }

        $provider = (string) config('training.interpretation.provider');
        $model = (string) config('training.interpretation.model');
        $attempts = max(1, (int) config('training.pipeline.interpretation_retry_attempts', 2));
        $response = null;
        $lastException = null;
        $attemptsUsed = 0;

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            $attemptsUsed = $attempt;

            try {
                $response = TrainingInterpretationAgent::make(
                    history: $history,
                    sessionSubject: $sessionSubject,
                )->prompt(
                    $this->buildInterpretationPrompt($rawTranscript, $similarExamples),
                    provider: $provider,
                    model: $model,
                    timeout: (int) config('training.interpretation.timeout'),
                );

                break;
            } catch (Throwable $exception) {
                $lastException = $exception;

                if ($attempt === $attempts) {
                    break;
                }

                usleep(max(0, (int) config('training.pipeline.retry_delay_ms', 200)) * 1000);
            }
        }

        if (! $response) {
            $retrievalSummary = $this->summarizeRetrievedExamples($similarExamples);

            return $this->fallbackInterpretation(
                $rawTranscript,
                $provider,
                $model,
                $retrievalSummary,
                $lastException,
                $retrievalSkipReason,
                $this->elapsedMilliseconds($startedAt),
                $attemptsUsed,
            );
        }

        $interpretedText = trim((string) $response);
        $retrievalSummary = $this->summarizeRetrievedExamples($similarExamples);

        if ($interpretedText === '') {
            return $this->fallbackInterpretation(
                $rawTranscript,
                $provider,
                $model,
                $retrievalSummary,
                null,
                $retrievalSkipReason,
                $this->elapsedMilliseconds($startedAt),
                $attemptsUsed,
            );
        }

        TrainingDebugLogger::interpretation([
            'raw_transcript' => $rawTranscript,
            'interpreted_text' => $interpretedText,
            'used_retrieved_examples' => $similarExamples->isNotEmpty(),
            'injected_examples_count' => min($similarExamples->count(), $this->retrievalLimit()),
            'retrieval_skipped' => $retrievalSkipReason !== null,
            'retrieval_skip_reason' => $retrievalSkipReason,
            'duration_ms' => $this->elapsedMilliseconds($startedAt),
            'attempts' => $attemptsUsed,
            'fallback' => false,
        ]);

        return [
            'interpreted_text' => $interpretedText,
            'retrieval_summary' => $retrievalSummary,
            'raw_response' => [
                ...$response->meta->toArray(),
                'usage' => $response->usage->toArray(),
                'text' => $interpretedText,
                'retrieval_skipped' => $retrievalSkipReason !== null,
                'retrieval_skip_reason' => $retrievalSkipReason,
                'attempts' => $attemptsUsed,
            ],
        ];
    }

    /**
     * @param  array{
     *     examples_used: int,
     *     strongest_text_similarity: float|null,
     *     strongest_audio_similarity: float|null
     * }|null  $retrievalSummary
     * @return array{
     *     interpreted_text: string,
     *     raw_response: array<string, mixed>,
     *     retrieval_summary: array{
     *         examples_used: int,
     *         strongest_text_similarity: float|null,
     *         strongest_audio_similarity: float|null
     *     }
     * }
     */
    private function fallbackInterpretation(
        string $rawTranscript,
        string $provider,
        string $model,
        ?array $retrievalSummary = null,
        ?Throwable $exception = null,
        ?string $retrievalSkipReason = null,
        ?int $durationMs = null,
        int $attemptsUsed = 1,
    ): array {
        $interpretedText = trim($rawTranscript);
        $retrievalSummary ??= [
            'examples_used' => 0,
            'strongest_text_similarity' => null,
            'strongest_audio_similarity' => null,
        ];

        TrainingDebugLogger::interpretation([
            'raw_transcript' => $rawTranscript,
            'interpreted_text' => $interpretedText,
            'used_retrieved_examples' => $retrievalSummary['examples_used'] > 0,
            'injected_examples_count' => min($retrievalSummary['examples_used'], $this->retrievalLimit()),
            'fallback' => true,
            'error' => filled(trim((string) $exception?->getMessage())) ? trim((string) $exception?->getMessage()) : null,
            'retrieval_skipped' => $retrievalSkipReason !== null,
            'retrieval_skip_reason' => $retrievalSkipReason,
            'duration_ms' => $durationMs,
            'attempts' => $attemptsUsed,
        ]);

        return [
            'interpreted_text' => $interpretedText,
            'retrieval_summary' => $retrievalSummary,
            'raw_response' => array_filter([
                'provider' => $provider,
                'model' => $model,
                'fallback' => true,
                'source' => 'raw_transcript',
                'text' => $interpretedText,
                'error' => filled(trim((string) $exception?->getMessage())) ? trim((string) $exception?->getMessage()) : null,
                'retrieval_skipped' => $retrievalSkipReason !== null,
                'retrieval_skip_reason' => $retrievalSkipReason,
                'attempts' => $attemptsUsed,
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

    /**
     * @param  Collection<int, TrainingExample>  $similarExamples
     * @return array{
     *     examples_used: int,
     *     strongest_text_similarity: float|null,
     *     strongest_audio_similarity: float|null
     * }
     */
    private function summarizeRetrievedExamples(Collection $similarExamples): array
    {
        return [
            'examples_used' => $similarExamples->count(),
            'strongest_text_similarity' => $this->strongestSimilarity($similarExamples, 'text_similarity'),
            'strongest_audio_similarity' => $this->strongestSimilarity($similarExamples, 'audio_similarity'),
        ];
    }

    /**
     * @param  Collection<int, TrainingExample>  $similarExamples
     */
    private function strongestSimilarity(Collection $similarExamples, string $attribute): ?float
    {
        $value = $similarExamples
            ->pluck($attribute)
            ->filter(fn (mixed $similarity): bool => is_numeric($similarity))
            ->map(fn (mixed $similarity): float => round((float) $similarity, 4))
            ->max();

        return is_numeric($value) ? (float) $value : null;
    }

    private function elapsedMilliseconds(float $startedAt): int
    {
        return (int) round((microtime(true) - $startedAt) * 1000);
    }
}
