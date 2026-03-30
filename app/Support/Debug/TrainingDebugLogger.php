<?php

namespace App\Support\Debug;

use Illuminate\Support\Facades\Log;
use Throwable;

class TrainingDebugLogger
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function log(string $event, array $data = []): void
    {
        if (! app()->environment('local')) {
            return;
        }

        try {
            Log::debug(
                sprintf('[TrainingDebug] %s', strtoupper(trim($event))),
                self::normalize($data),
            );
        } catch (Throwable) {
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function transcription(array $data): void
    {
        self::log('transcription', $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function speakerVerification(array $data): void
    {
        self::log('speaker_verification', $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function utteranceEmbedding(array $data): void
    {
        self::log('utterance_embedding', $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function retrieval(array $data): void
    {
        self::log('retrieval', $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function interpretation(array $data): void
    {
        self::log('interpretation', $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function pipeline(array $data): void
    {
        self::log('pipeline', $data);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function normalize(array $data): array
    {
        $normalized = [];

        foreach ($data as $key => $value) {
            $normalized[$key] = self::normalizeValue($value);
        }

        return $normalized;
    }

    private static function normalizeValue(mixed $value): mixed
    {
        if (is_string($value)) {
            $trimmed = trim($value);

            return mb_strlen($trimmed) > 500
                ? mb_substr($trimmed, 0, 500).'...'
                : $trimmed;
        }

        if (is_array($value)) {
            $normalized = array_map(
                fn (mixed $item): mixed => self::normalizeValue($item),
                $value,
            );

            return array_slice($normalized, 0, 10, true);
        }

        if (is_object($value) && method_exists($value, 'value')) {
            return $value->value;
        }

        return $value;
    }
}
