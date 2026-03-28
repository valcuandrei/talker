<?php

namespace App\Services\Embeddings;

use App\Contracts\Embeddings\GeneratesEmbeddings;
use Laravel\Ai\Embeddings;

class LaravelAiEmbeddingsGenerator implements GeneratesEmbeddings
{
    /**
     * @return array<int, float>
     */
    public function generate(string $input): array
    {
        $pendingEmbeddings = Embeddings::for([$input])
            ->dimensions((int) config('training.embeddings.dimensions', 1536))
            ->timeout((int) config('training.embeddings.timeout', 30));

        if ((bool) config('training.embeddings.cache', true)) {
            $pendingEmbeddings->cache();
        }

        $response = $pendingEmbeddings->generate(
            provider: config('training.embeddings.provider'),
            model: config('training.embeddings.model'),
        );

        return array_map(
            static fn (mixed $value): float => (float) $value,
            $response->first(),
        );
    }
}
