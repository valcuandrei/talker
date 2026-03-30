<?php

namespace App\Services\Training;

use App\Services\Voice\SpeakerVerificationClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Throwable;

class UtteranceEmbeddingService
{
    public function __construct(
        private readonly SpeakerVerificationClient $speakerVerificationClient,
    ) {}

    /**
     * @return array{embedding: array<int, float>|null, raw_response: array<string, mixed>}
     */
    public function embedStoredAudio(?string $audioPath): array
    {
        if (blank($audioPath)) {
            return [
                'embedding' => null,
                'raw_response' => [
                    'skipped' => true,
                    'reason' => 'missing_audio_path',
                ],
            ];
        }

        if (! $this->supportsStorage()) {
            return [
                'embedding' => null,
                'raw_response' => [
                    'skipped' => true,
                    'reason' => 'pgvector_unavailable',
                ],
            ];
        }

        try {
            $result = $this->speakerVerificationClient->embedUtteranceContents(
                Storage::disk((string) config('training.audio.disk'))->get($audioPath),
                basename($audioPath),
            );

            return [
                'embedding' => $result['embedding'],
                'raw_response' => $result['raw_response'],
            ];
        } catch (Throwable $exception) {
            report($exception);

            return [
                'embedding' => null,
                'raw_response' => array_filter([
                    'skipped' => true,
                    'reason' => 'service_failure',
                    'error' => filled(trim($exception->getMessage())) ? trim($exception->getMessage()) : null,
                ], fn (mixed $value): bool => $value !== null),
            ];
        }
    }

    public function supportsStorage(): bool
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return false;
        }

        if (! Schema::hasColumn('messages', 'utterance_embedding')) {
            return false;
        }

        return DB::table('pg_extension')
            ->where('extname', 'vector')
            ->exists();
    }
}
