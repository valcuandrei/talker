<?php

namespace App\Services\Training;

use Illuminate\Contracts\Process\ProcessResult as ProcessResultContract;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Transcription;
use RuntimeException;
use Throwable;

class AudioTranscriptionService
{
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

        $audioPath = $audio->storeAs(
            $directory,
            sprintf('%s.%s', (string) str()->uuid(), $audio->getClientOriginalExtension() ?: 'webm'),
            $disk,
        );

        if (! is_string($audioPath) || blank($audioPath)) {
            throw new RuntimeException('The training audio could not be stored.');
        }

        $normalizedAudioPath = $directory.'/'.(string) str()->uuid().'.wav';
        $normalizedAudioAbsolutePath = Storage::disk($disk)->path($normalizedAudioPath);
        $sourceAudioAbsolutePath = Storage::disk($disk)->path($audioPath);

        $normalizationResult = Process::timeout((int) config('training.transcription.timeout'))
            ->run([
                'ffmpeg',
                '-y',
                '-i', $sourceAudioAbsolutePath,
                '-vn',
                '-acodec', 'pcm_s16le',
                '-ar', '16000',
                '-ac', '1',
                $normalizedAudioAbsolutePath,
            ]);

        if ($normalizationResult->failed()) {
            Storage::disk($disk)->delete($normalizedAudioPath);

            throw new RuntimeException(sprintf(
                'Audio normalization failed: %s',
                $this->summarizeNormalizationFailure($normalizationResult),
            ));
        }

        try {
            $response = Transcription::fromPath($normalizedAudioAbsolutePath, 'audio/wav')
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
        } finally {
            Storage::disk($disk)->delete($normalizedAudioPath);
        }

        if (blank(trim((string) $response->text))) {
            throw new RuntimeException('The transcription provider returned an empty transcript.');
        }

        $meta = $response->meta->toArray();
        $transcriptConfidence = $this->extractTranscriptConfidence($meta);

        return [
            'text' => trim((string) $response),
            'audio_path' => $audioPath,
            'raw_response' => [
                ...$meta,
                'usage' => $response->usage->toArray(),
                'transcript_confidence' => $transcriptConfidence,
                'text' => trim((string) $response),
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

    private function summarizeNormalizationFailure(ProcessResultContract $result): string
    {
        $usefulLines = collect(preg_split("/\r\n|\n|\r/", $result->errorOutput() ?: ''))
            ->map(fn (string $line): string => trim($line))
            ->filter()
            ->reject(function (string $line): bool {
                return str_starts_with($line, 'ffmpeg version')
                    || str_starts_with($line, 'built with')
                    || str_starts_with($line, 'configuration:')
                    || str_starts_with($line, 'libav')
                    || str_starts_with($line, 'libsw')
                    || str_starts_with($line, 'libpostproc');
            })
            ->values();

        return $usefulLines->last() ?: 'ffmpeg could not process the uploaded audio.';
    }
}
