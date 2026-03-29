<?php

namespace App\Services\Audio;

use Illuminate\Contracts\Process\ProcessResult as ProcessResultContract;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class StoredAudioNormalizer
{
    /**
     * @return array{audio_path: string, absolute_path: string}
     */
    public function normalizeAndStore(UploadedFile $audio, string $disk, string $directory, int $timeout): array
    {
        $cleanDirectory = trim($directory, '/');
        $sourceAudioAbsolutePath = $audio->getRealPath();

        if (! is_string($sourceAudioAbsolutePath) || $sourceAudioAbsolutePath === '') {
            throw new RuntimeException('The uploaded audio could not be read.');
        }

        Storage::disk($disk)->makeDirectory($cleanDirectory);

        $normalizedAudioPath = $cleanDirectory.'/'.(string) str()->uuid().'.wav';
        $normalizedAudioAbsolutePath = Storage::disk($disk)->path($normalizedAudioPath);

        Storage::disk($disk)->put($normalizedAudioPath, file_get_contents($sourceAudioAbsolutePath) ?: '');

        $normalizationResult = Process::timeout($timeout)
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
                $this->summarizeFailure($normalizationResult),
            ));
        }

        return [
            'audio_path' => $normalizedAudioPath,
            'absolute_path' => $normalizedAudioAbsolutePath,
        ];
    }

    private function summarizeFailure(ProcessResultContract $result): string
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
