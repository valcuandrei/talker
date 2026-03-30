<?php

namespace App\Services\Training;

use App\Contracts\Embeddings\GeneratesEmbeddings;
use App\Models\TrainingExample;
use App\SpeakerType;
use App\Support\Debug\TrainingDebugLogger;
use App\TrainingExampleConfirmationType;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RetrieveSimilarTrainingExamplesService
{
    public function __construct(
        private readonly GeneratesEmbeddings $embeddings,
    ) {}

    /**
     * @param  array<int, float>|null  $utteranceEmbedding
     * @return Collection<int, TrainingExample>
     */
    public function search(
        string $queryText,
        ?int $limit = null,
        ?float $minSimilarity = null,
        ?int $languageId = null,
        ?array $utteranceEmbedding = null,
    ): Collection {
        $queryEmbedding = $this->embeddings->generate($queryText);
        $limit ??= (int) config('training.embeddings.default_limit', 5);
        $minSimilarity ??= (float) config('training.embeddings.min_similarity', 0.6);

        $textResults = $this->supportsVectorSearch()
            ? $this->searchWithPgvector($queryEmbedding, $limit, $minSimilarity, $languageId)
            : $this->searchInMemory($queryEmbedding, $limit, $minSimilarity, $languageId);

        $audioResults = $this->searchWithAudioPgvector(
            utteranceEmbedding: $utteranceEmbedding,
            limit: min($limit, $this->audioRetrievalLimit()),
            languageId: $languageId,
        );

        /** @var Collection<int, TrainingExample> $results */
        $results = $textResults
            ->concat($audioResults)
            ->unique(fn (TrainingExample $trainingExample): int => $trainingExample->id)
            ->take($limit)
            ->values();

        TrainingDebugLogger::retrieval([
            'language_id' => $languageId,
            'text_matches' => $textResults->count(),
            'audio_matches' => $audioResults->count(),
            'final_results' => $results->count(),
            'selected_example_ids' => $results->pluck('id')->take(5)->all(),
        ]);

        return $results;
    }

    private function supportsVectorSearch(): bool
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return false;
        }

        return DB::table('pg_extension')
            ->where('extname', 'vector')
            ->exists();
    }

    private function supportsAudioVectorSearch(): bool
    {
        return $this->supportsVectorSearch() && Schema::hasColumn('messages', 'utterance_embedding');
    }

    /**
     * @param  array<int, float>  $queryEmbedding
     * @return Collection<int, TrainingExample>
     */
    private function searchWithPgvector(array $queryEmbedding, int $limit, float $minSimilarity, ?int $languageId): Collection
    {
        /** @var Collection<int, TrainingExample> $results */
        $results = TrainingExample::query()
            ->with(['message.session'])
            ->select('training_examples.*')
            ->selectVectorDistance('embedding', $queryEmbedding, as: 'distance')
            ->whereNotNull('embedding')
            ->trustedMemory()
            ->when(
                $languageId !== null,
                fn ($query) => $query->where('language_id', $languageId),
                fn ($query) => $query->whereNull('language_id'),
            )
            ->whereVectorSimilarTo('embedding', $queryEmbedding, $minSimilarity)
            ->limit($limit)
            ->get();

        return $results;
    }

    /**
     * @param  array<int, float>  $queryEmbedding
     * @return Collection<int, TrainingExample>
     */
    private function searchInMemory(array $queryEmbedding, int $limit, float $minSimilarity, ?int $languageId): Collection
    {
        /** @var Collection<int, TrainingExample> $trainingExamples */
        $trainingExamples = TrainingExample::query()
            ->with(['message.session'])
            ->whereNotNull('embedding')
            ->trustedMemory()
            ->when(
                $languageId !== null,
                fn ($query) => $query->where('language_id', $languageId),
                fn ($query) => $query->whereNull('language_id'),
            )
            ->get();

        return $this->rankMatches($trainingExamples, $queryEmbedding, $limit, $minSimilarity);
    }

    /**
     * @param  array<int, float>|null  $utteranceEmbedding
     * @return Collection<int, TrainingExample>
     */
    private function searchWithAudioPgvector(?array $utteranceEmbedding, int $limit, ?int $languageId): Collection
    {
        if (
            $utteranceEmbedding === null
            || $utteranceEmbedding === []
            || ! $this->supportsAudioVectorSearch()
        ) {
            return new Collection;
        }

        /** @var Collection<int, TrainingExample> $results */
        $results = TrainingExample::query()
            ->join('messages', 'messages.id', '=', 'training_examples.message_id')
            ->with(['message.session'])
            ->select('training_examples.*')
            ->selectVectorDistance('messages.utterance_embedding', $utteranceEmbedding, as: 'audio_distance')
            ->whereNotNull('messages.utterance_embedding')
            ->where('messages.speaker_type', SpeakerType::User->value)
            ->whereIn('training_examples.confirmation_type', [
                TrainingExampleConfirmationType::Accepted->value,
                TrainingExampleConfirmationType::Corrected->value,
            ])
            ->when(
                $languageId !== null,
                fn ($query) => $query->where('training_examples.language_id', $languageId),
                fn ($query) => $query->whereNull('training_examples.language_id'),
            )
            ->whereVectorSimilarTo(
                'messages.utterance_embedding',
                $utteranceEmbedding,
                (float) config('training.utterance_embeddings.min_similarity', 0.55),
            )
            ->limit($limit)
            ->get();

        return $results;
    }

    /**
     * @param  Collection<int, TrainingExample>  $trainingExamples
     * @param  array<int, float>  $queryEmbedding
     * @return Collection<int, TrainingExample>
     */
    protected function rankMatches(Collection $trainingExamples, array $queryEmbedding, int $limit, float $minSimilarity): Collection
    {
        /** @var Collection<int, TrainingExample> $results */
        $results = $trainingExamples
            ->map(function (TrainingExample $trainingExample) use ($queryEmbedding): TrainingExample {
                $similarity = $this->cosineSimilarity($queryEmbedding, $trainingExample->embedding ?? []);

                $trainingExample->setAttribute('distance', 1 - $similarity);
                $trainingExample->setAttribute('similarity', $similarity);

                return $trainingExample;
            })
            ->filter(fn (TrainingExample $trainingExample): bool => $trainingExample->getAttribute('similarity') >= $minSimilarity)
            ->sortBy('distance')
            ->take($limit)
            ->values();

        return $results;
    }

    /**
     * @param  array<int, float>  $left
     * @param  array<int, float>  $right
     */
    protected function cosineSimilarity(array $left, array $right): float
    {
        if ($left === [] || $right === [] || count($left) !== count($right)) {
            return 0.0;
        }

        $dotProduct = 0.0;
        $leftMagnitude = 0.0;
        $rightMagnitude = 0.0;

        foreach ($left as $index => $value) {
            $leftValue = (float) $value;
            $rightValue = (float) $right[$index];

            $dotProduct += $leftValue * $rightValue;
            $leftMagnitude += $leftValue ** 2;
            $rightMagnitude += $rightValue ** 2;
        }

        if ($leftMagnitude === 0.0 || $rightMagnitude === 0.0) {
            return 0.0;
        }

        return $dotProduct / (sqrt($leftMagnitude) * sqrt($rightMagnitude));
    }

    private function audioRetrievalLimit(): int
    {
        return max(1, min((int) config('training.utterance_embeddings.audio_limit', 3), 5));
    }
}
