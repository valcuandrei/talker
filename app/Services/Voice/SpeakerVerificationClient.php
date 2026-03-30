<?php

namespace App\Services\Voice;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class SpeakerVerificationClient
{
    /**
     * @return array{status: string}
     */
    public function health(): array
    {
        $response = $this->baseRequest()
            ->post('/health')
            ->throw();

        return $response->json();
    }

    /**
     * @return array{embedding: array<int, float>, duration_ms: int|null, raw_response: array<string, mixed>}
     */
    public function embedContents(string $audioContents, string $filename): array
    {
        $response = $this->attachAudio(
            $this->baseRequest(),
            $audioContents,
            $filename,
        )->post('/embed', [])->throw();

        return [
            'embedding' => $this->normalizeEmbedding($response),
            'duration_ms' => $this->normalizeNullableInteger($response->json('duration_ms')),
            'raw_response' => $response->json(),
        ];
    }

    /**
     * @return array{embedding: array<int, float>, duration_ms: int|null, raw_response: array<string, mixed>}
     */
    public function embedUtteranceContents(string $audioContents, string $filename): array
    {
        $response = $this->attachAudio(
            $this->baseRequest(),
            $audioContents,
            $filename,
        )->post('/embed-utterance', [])->throw();

        return [
            'embedding' => $this->normalizeEmbedding($response),
            'duration_ms' => $this->normalizeNullableInteger($response->json('duration_ms')),
            'raw_response' => $response->json(),
        ];
    }

    /**
     * @param  array<int, float>  $referenceEmbedding
     * @return array{similarity: float|null, utterance_embedding: array<int, float>, raw_response: array<string, mixed>}
     */
    public function verifyContents(array $referenceEmbedding, string $audioContents, string $filename): array
    {
        $response = $this->attachAudio(
            $this->baseRequest(),
            $audioContents,
            $filename,
        )->post('/verify', [
            'reference_embedding' => json_encode(array_values($referenceEmbedding), JSON_THROW_ON_ERROR),
        ])->throw();

        $similarity = $response->json('similarity');

        return [
            'similarity' => is_numeric($similarity) ? max(-1.0, min(1.0, (float) $similarity)) : null,
            'utterance_embedding' => $this->normalizeEmbedding($response, 'utterance_embedding'),
            'raw_response' => $response->json(),
        ];
    }

    /**
     * @param  list<array<int, float>>  $embeddings
     * @return array<int, float>
     */
    public function averageEmbeddings(array $embeddings): array
    {
        try {
            $response = $this->baseRequest()
                ->post('/average-embeddings', [
                    'embeddings' => $embeddings,
                ])
                ->throw();

            return $this->normalizeEmbedding($response, 'embedding');
        } catch (RequestException $exception) {
            return $this->averageLocally($embeddings);
        }
    }

    private function baseRequest(): PendingRequest
    {
        $serviceUrl = rtrim((string) config('speaker_verification.service_url'), '/');

        if ($serviceUrl === '') {
            throw new RuntimeException('The speaker verification service URL is not configured.');
        }

        return Http::baseUrl($serviceUrl)
            ->acceptJson()
            ->connectTimeout((int) config('speaker_verification.connect_timeout', 5))
            ->timeout((int) config('speaker_verification.timeout', 20))
            ->retry(
                times: max(1, (int) config('speaker_verification.retry_attempts', 2)),
                sleepMilliseconds: fn (int $attempt): int => $attempt * (int) config('speaker_verification.retry_delay_ms', 200),
                when: fn (Throwable $exception): bool => $exception instanceof ConnectionException || $exception instanceof RequestException,
            );
    }

    private function attachAudio(PendingRequest $request, string $audioContents, string $filename): PendingRequest
    {
        return $request->attach('audio', $audioContents, $filename);
    }

    /**
     * @return array<int, float>
     */
    private function normalizeEmbedding(Response $response, string $key = 'embedding'): array
    {
        $embedding = $response->json($key);

        if (! is_array($embedding)) {
            throw new RuntimeException(sprintf('The speaker verification service did not return a valid %s payload.', $key));
        }

        return array_map(
            fn (mixed $value): float => (float) $value,
            array_values($embedding),
        );
    }

    private function normalizeNullableInteger(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * @param  list<array<int, float>>  $embeddings
     * @return array<int, float>
     */
    private function averageLocally(array $embeddings): array
    {
        if ($embeddings === []) {
            return [];
        }

        $dimension = count($embeddings[0]);

        if ($dimension === 0) {
            return [];
        }

        $totals = array_fill(0, $dimension, 0.0);

        foreach ($embeddings as $embedding) {
            foreach ($embedding as $index => $value) {
                $totals[$index] += (float) $value;
            }
        }

        return array_map(
            fn (float $value): float => $value / count($embeddings),
            $totals,
        );
    }
}
