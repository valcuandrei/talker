<?php

namespace App\Services\Training;

use App\Services\Audio\StoredAudioNormalizer;
use App\Support\Debug\TrainingDebugLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Transcription;
use RuntimeException;
use Throwable;

class AudioTranscriptionService
{
    public function __construct(
        private readonly StoredAudioNormalizer $storedAudioNormalizer,
    ) {}

    /**
     * @return array{text: string, audio_path: string, raw_response: array<string, mixed>}
     */
    public function transcribe(UploadedFile $audio, ?string $language = null): array
    {
        $startedAt = microtime(true);
        $provider = (string) config('training.transcription.provider');
        $providerKey = (string) config("ai.providers.{$provider}.key");
        $disk = (string) config('training.audio.disk');
        $directory = trim((string) config('training.audio.directory'), '/');
        $resolvedLanguage = $this->resolveLanguage($language);

        if (blank($providerKey)) {
            throw new RuntimeException(sprintf(
                'The %s transcription provider is not configured.',
                $provider,
            ));
        }

        Storage::disk($disk)->makeDirectory($directory);

        $normalizedAudio = $this->storedAudioNormalizer->normalizeAndStore(
            audio: $audio,
            disk: $disk,
            directory: $directory,
            timeout: (int) config('training.transcription.timeout'),
        );

        $attempts = max(1, (int) config('training.pipeline.transcription_retry_attempts', 2));
        $response = null;
        $lastException = null;
        $attemptsUsed = 0;

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            $attemptsUsed = $attempt;

            try {
                $response = Transcription::fromPath($normalizedAudio['absolute_path'], 'audio/wav')
                    ->language($resolvedLanguage)
                    ->timeout((int) config('training.transcription.timeout'))
                    ->generate(
                        provider: $provider,
                        model: (string) config('training.transcription.model'),
                    );

                break;
            } catch (Throwable $exception) {
                $lastException = $exception;

                if ($attempt === $attempts) {
                    break;
                }

                usleep($this->retryDelayMicroseconds());
            }
        }

        if (! $response) {
            $errorMessage = filled(trim((string) $lastException?->getMessage()))
                ? sprintf('Transcription failed: %s', trim((string) $lastException?->getMessage()))
                : 'Transcription failed.';

            TrainingDebugLogger::transcription([
                'source' => 'audio',
                'provider' => $provider,
                'model' => (string) config('training.transcription.model'),
                'requested_language' => $language,
                'resolved_language' => $resolvedLanguage,
                'duration_ms' => $this->elapsedMilliseconds($startedAt),
                'attempts' => $attemptsUsed,
                'failed' => true,
                'error' => $errorMessage,
            ]);

            throw new RuntimeException(
                $errorMessage,
                previous: $lastException,
            );
        }

        if (blank(trim((string) $response->text))) {
            throw new RuntimeException('The transcription provider returned an empty transcript.');
        }

        $meta = $response->meta->toArray();
        $transcriptConfidence = $this->extractTranscriptConfidence($meta);
        $text = trim((string) $response);

        TrainingDebugLogger::transcription([
            'source' => 'audio',
            'provider' => $provider,
            'model' => (string) config('training.transcription.model'),
            'requested_language' => $language,
            'resolved_language' => $resolvedLanguage,
            'language' => Arr::get($meta, 'language', $resolvedLanguage),
            'transcript_confidence' => $transcriptConfidence,
            'text' => $text,
            'duration_ms' => $this->elapsedMilliseconds($startedAt),
            'attempts' => $attemptsUsed,
            'failed' => false,
        ]);

        return [
            'text' => $text,
            'audio_path' => $normalizedAudio['audio_path'],
            'raw_response' => [
                ...$meta,
                'usage' => $response->usage->toArray(),
                'requested_language' => $language,
                'resolved_language' => $resolvedLanguage,
                'transcript_confidence' => $transcriptConfidence,
                'text' => $text,
            ],
        ];
    }

    /**
     * @return array{text: string, audio_path: null, raw_response: array<string, mixed>}
     */
    public function typedFallback(string $typedMessage): array
    {
        $transcript = trim($typedMessage);

        if (blank($transcript)) {
            throw new RuntimeException('A typed fallback message is required when no audio is provided.');
        }

        TrainingDebugLogger::transcription([
            'source' => 'typed_fallback',
            'provider' => 'typed_fallback',
            'language' => null,
            'transcript_confidence' => 1.0,
            'text' => $transcript,
            'duration_ms' => 0,
            'attempts' => 1,
            'failed' => false,
        ]);

        return [
            'text' => $transcript,
            'audio_path' => null,
            'raw_response' => [
                'provider' => 'typed_fallback',
                'source' => 'typed_message',
                'transcript_confidence' => 1.0,
            ],
        ];
    }

    private function extractTranscriptConfidence(array $meta): ?float
    {
        $candidate = Arr::first([
            Arr::get($meta, 'transcript_confidence'),
            Arr::get($meta, 'confidence'),
        ], fn (mixed $value): bool => is_numeric($value));

        if (! is_numeric($candidate)) {
            return null;
        }

        return max(0.0, min(1.0, (float) $candidate));
    }

    private function resolveLanguage(?string $language): string
    {
        $candidate = trim((string) $language);

        if ($candidate !== '') {
            return $candidate;
        }

        return (string) config('training.transcription.language');
    }

    private function retryDelayMicroseconds(): int
    {
        return max(0, (int) config('training.pipeline.retry_delay_ms', 200)) * 1000;
    }

    private function elapsedMilliseconds(float $startedAt): int
    {
        return (int) round((microtime(true) - $startedAt) * 1000);
    }
}
