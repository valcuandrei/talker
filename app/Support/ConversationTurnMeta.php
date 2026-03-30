<?php

namespace App\Support;

class ConversationTurnMeta
{
    /**
     * @param  array<string, mixed>|null  $metadata
     * @return array{
     *     speaker_decision_score: float|null,
     *     speaker_user_threshold: float|null,
     *     speaker_unknown_threshold: float|null
     * }
     */
    public static function speakerVerificationFields(?array $metadata): array
    {
        $speakerVerification = is_array($metadata['speaker_verification'] ?? null)
            ? $metadata['speaker_verification']
            : [];

        return [
            'speaker_decision_score' => self::floatOrNull($speakerVerification['decision_score'] ?? null),
            'speaker_user_threshold' => self::floatOrNull($speakerVerification['user_threshold'] ?? null),
            'speaker_unknown_threshold' => self::floatOrNull($speakerVerification['unknown_threshold'] ?? null),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $metadata
     * @return array{
     *     retrieval_examples_used: int,
     *     retrieval_source: string|null
     * }
     */
    public static function retrievalFields(?array $metadata): array
    {
        $retrievalSummary = is_array($metadata['interpretation']['retrieval_summary'] ?? null)
            ? $metadata['interpretation']['retrieval_summary']
            : [];

        $examplesUsed = (int) ($retrievalSummary['examples_used'] ?? 0);

        return [
            'retrieval_examples_used' => max(0, $examplesUsed),
            'retrieval_source' => self::retrievalSource($retrievalSummary),
        ];
    }

    /**
     * @param  array<string, mixed>  $retrievalSummary
     */
    public static function retrievalSource(array $retrievalSummary): ?string
    {
        $hasText = self::floatOrNull($retrievalSummary['strongest_text_similarity'] ?? null) !== null;
        $hasAudio = self::floatOrNull($retrievalSummary['strongest_audio_similarity'] ?? null) !== null;

        if ($hasText && $hasAudio) {
            return 'both';
        }

        if ($hasText) {
            return 'text';
        }

        if ($hasAudio) {
            return 'audio';
        }

        return null;
    }

    private static function floatOrNull(mixed $value): ?float
    {
        if (! is_numeric($value)) {
            return null;
        }

        return (float) $value;
    }
}
