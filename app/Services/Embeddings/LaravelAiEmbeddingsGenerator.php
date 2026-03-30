<?php

namespace App\Services\Embeddings;

use App\Contracts\Embeddings\GeneratesEmbeddings;
use Laravel\Ai\Embeddings;
use Throwable;

class LaravelAiEmbeddingsGenerator implements GeneratesEmbeddings
{
    /**
     * @return array<int, float>
     */
    public function generate(string $input): array
    {
        $attempts = max(1, (int) config('training.pipeline.embedding_retry_attempts', 2));
        $lastException = null;

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            try {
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
            } catch (Throwable $exception) {
                $lastException = $exception;

                if ($attempt === $attempts) {
                    break;
                }

                usleep(max(0, (int) config('training.pipeline.retry_delay_ms', 200)) * 1000);
            }
        }

        throw $lastException;
    }
}
