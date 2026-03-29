<?php

namespace App\Services\Training;

use App\Contracts\Embeddings\GeneratesEmbeddings;
use App\Models\TrainingExample;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class RetrieveSimilarTrainingExamplesService
{
    public function __construct(
        private readonly GeneratesEmbeddings $embeddings,
    ) {}

    /**
     * @return Collection<int, TrainingExample>
     */
    public function search(string $queryText, ?int $limit = null, ?float $minSimilarity = null, ?int $languageId = null): Collection
    {
        $queryEmbedding = $this->embeddings->generate($queryText);
        $limit ??= (int) config('training.embeddings.default_limit', 5);
        $minSimilarity ??= (float) config('training.embeddings.min_similarity', 0.6);

        return $this->supportsVectorSearch()
            ? $this->searchWithPgvector($queryEmbedding, $limit, $minSimilarity, $languageId)
            : $this->searchInMemory($queryEmbedding, $limit, $minSimilarity, $languageId);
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
}
