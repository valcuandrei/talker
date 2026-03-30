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
    public function transcribe(UploadedFile $audio): array
    {
        $provider = (string) config('training.transcription.provider');
        $providerKey = (string) config("ai.providers.{$provider}.key");
        $disk = (string) config('training.audio.disk');
        $directory = trim((string) config('training.audio.directory'), '/');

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

        try {
            $response = Transcription::fromPath($normalizedAudio['absolute_path'], 'audio/wav')
                ->language((string) config('training.transcription.language'))
                ->timeout((int) config('training.transcription.timeout'))
                ->generate(
                    provider: $provider,
                    model: (string) config('training.transcription.model'),
                );
        } catch (Throwable $exception) {
            throw new RuntimeException(
                filled(trim($exception->getMessage()))
                    ? sprintf('Transcription failed: %s', trim($exception->getMessage()))
                    : 'Transcription failed.',
                previous: $exception,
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
            'language' => Arr::get($meta, 'language', (string) config('training.transcription.language')),
            'transcript_confidence' => $transcriptConfidence,
            'text' => $text,
        ]);

        return [
            'text' => $text,
            'audio_path' => $normalizedAudio['audio_path'],
            'raw_response' => [
                ...$meta,
                'usage' => $response->usage->toArray(),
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
}
