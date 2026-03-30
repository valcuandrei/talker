<?php

namespace App\Services\Voice;

use App\Models\VoiceProfile;
use App\Models\VoiceSample;
use App\SpeakerType;
use App\Support\Debug\TrainingDebugLogger;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Throwable;

class SpeakerVerificationService
{
    public function __construct(
        private readonly SpeakerVerificationClient $client,
    ) {}

    /**
     * @return array{
     *     speaker_type: SpeakerType,
     *     speaker_confidence: float|null,
     *     voice_profile_id: int|null,
     *     utterance_embedding: array<int, float>,
     *     raw_response: array<string, mixed>
     * }
     */
    public function classifyStoredAudio(string $audioPath, ?int $userId = null): array
    {
        $startedAt = microtime(true);
        $voiceProfile = $this->activeProfile($userId);

        if (! $voiceProfile || ! is_array($voiceProfile->embedding) || $voiceProfile->embedding === []) {
            TrainingDebugLogger::speakerVerification([
                'speaker_type' => SpeakerType::Unknown,
                'decision_score' => null,
                'user_threshold' => (float) config('speaker_verification.user_threshold', 0.78),
                'unknown_threshold' => (float) config('speaker_verification.unknown_threshold', 0.58),
                'reason' => 'no_active_profile',
                'sample_count' => 0,
                'duration_ms' => $this->elapsedMilliseconds($startedAt),
                'fallback' => true,
            ]);

            return [
                'speaker_type' => SpeakerType::Unknown,
                'speaker_confidence' => null,
                'voice_profile_id' => null,
                'utterance_embedding' => [],
                'raw_response' => [
                    'fallback' => true,
                    'reason' => 'no_active_profile',
                ],
            ];
        }

        try {
            $result = $this->client->verifyContents(
                $voiceProfile->embedding,
                Storage::disk((string) config('speaker_verification.audio.disk'))->get($audioPath),
                basename($audioPath),
            );
        } catch (Throwable $exception) {
            report($exception);

            TrainingDebugLogger::speakerVerification([
                'speaker_type' => SpeakerType::Unknown,
                'decision_score' => null,
                'user_threshold' => (float) config('speaker_verification.user_threshold', 0.78),
                'unknown_threshold' => (float) config('speaker_verification.unknown_threshold', 0.58),
                'reason' => 'service_failure',
                'error' => trim((string) $exception->getMessage()),
                'sample_count' => $voiceProfile->voiceSamples->count(),
                'duration_ms' => $this->elapsedMilliseconds($startedAt),
                'fallback' => true,
            ]);

            return [
                'speaker_type' => SpeakerType::Unknown,
                'speaker_confidence' => null,
                'voice_profile_id' => null,
                'utterance_embedding' => [],
                'raw_response' => [
                    'fallback' => true,
                    'reason' => 'service_failure',
                    'error' => trim((string) $exception->getMessage()),
                ],
            ];
        }

        $similarityBreakdown = $this->similarityBreakdown(
            $voiceProfile,
            $result['similarity'],
            $result['utterance_embedding'],
        );
        $speakerType = $this->classifySimilarity($similarityBreakdown['decision_score']);

        TrainingDebugLogger::speakerVerification([
            'speaker_type' => $speakerType,
            'decision_score' => $similarityBreakdown['decision_score'],
            'profile_similarity' => $similarityBreakdown['profile_similarity'],
            'best_sample_similarity' => $similarityBreakdown['best_sample_similarity'],
            'sample_count' => $voiceProfile->voiceSamples->count(),
            'user_threshold' => (float) config('speaker_verification.user_threshold', 0.78),
            'unknown_threshold' => (float) config('speaker_verification.unknown_threshold', 0.58),
            'duration_ms' => $this->elapsedMilliseconds($startedAt),
            'fallback' => false,
        ]);

        return [
            'speaker_type' => $speakerType,
            'speaker_confidence' => $similarityBreakdown['decision_score'],
            'voice_profile_id' => $speakerType === SpeakerType::User ? $voiceProfile->id : null,
            'utterance_embedding' => $result['utterance_embedding'],
            'raw_response' => [
                ...$result['raw_response'],
                'decision_score' => $similarityBreakdown['decision_score'],
                'profile_similarity' => $similarityBreakdown['profile_similarity'],
                'best_sample_similarity' => $similarityBreakdown['best_sample_similarity'],
                'user_threshold' => (float) config('speaker_verification.user_threshold', 0.78),
                'unknown_threshold' => (float) config('speaker_verification.unknown_threshold', 0.58),
                'sample_count' => $voiceProfile->voiceSamples->count(),
                'speaker_type' => $speakerType->value,
                'voice_profile_id' => $speakerType === SpeakerType::User ? $voiceProfile->id : null,
            ],
        ];
    }

    /**
     * @return array{
     *     speaker_type: SpeakerType,
     *     speaker_confidence: float,
     *     voice_profile_id: int|null,
     *     utterance_embedding: array<int, float>,
     *     raw_response: array<string, mixed>
     * }
     */
    public function typedFallback(): array
    {
        return [
            'speaker_type' => SpeakerType::User,
            'speaker_confidence' => 1.0,
            'voice_profile_id' => null,
            'utterance_embedding' => [],
            'raw_response' => [
                'fallback' => true,
                'reason' => 'typed_fallback',
                'speaker_type' => SpeakerType::User->value,
            ],
        ];
    }

    private function activeProfile(?int $userId = null): ?VoiceProfile
    {
        return VoiceProfile::query()
            ->with('voiceSamples')
            ->when(
                $userId !== null,
                fn ($query) => $query->where('user_id', $userId),
                fn ($query) => $query->whereNull('user_id'),
            )
            ->where('is_active', true)
            ->latest('id')
            ->first();
    }

    private function classifySimilarity(?float $similarity): SpeakerType
    {
        if (! is_numeric($similarity)) {
            return SpeakerType::Unknown;
        }

        if ((float) $similarity >= (float) config('speaker_verification.user_threshold', 0.78)) {
            return SpeakerType::User;
        }

        if ((float) $similarity >= (float) config('speaker_verification.unknown_threshold', 0.58)) {
            return SpeakerType::Unknown;
        }

        return SpeakerType::Other;
    }

    /**
     * @param  array<int, float>  $utteranceEmbedding
     */
    private function similarityBreakdown(VoiceProfile $voiceProfile, ?float $profileSimilarity, array $utteranceEmbedding): array
    {
        $normalizedProfileSimilarity = is_numeric($profileSimilarity) ? (float) $profileSimilarity : null;
        $bestSampleSimilarity = null;

        if ($utteranceEmbedding === []) {
            return [
                'decision_score' => $normalizedProfileSimilarity,
                'profile_similarity' => $normalizedProfileSimilarity,
                'best_sample_similarity' => $bestSampleSimilarity,
            ];
        }

        foreach ($voiceProfile->voiceSamples as $voiceSample) {
            $sampleSimilarity = $this->sampleSimilarity($voiceSample, $utteranceEmbedding);

            if ($sampleSimilarity === null) {
                continue;
            }

            $bestSampleSimilarity = $bestSampleSimilarity === null
                ? $sampleSimilarity
                : max($bestSampleSimilarity, $sampleSimilarity);
        }

        return [
            'decision_score' => max(
                $normalizedProfileSimilarity ?? -1.0,
                $bestSampleSimilarity ?? -1.0,
            ) >= 0
                ? max($normalizedProfileSimilarity ?? -1.0, $bestSampleSimilarity ?? -1.0)
                : null,
            'profile_similarity' => $normalizedProfileSimilarity,
            'best_sample_similarity' => $bestSampleSimilarity,
        ];
    }

    /**
     * @param  array<int, float>  $utteranceEmbedding
     */
    private function sampleSimilarity(VoiceSample $voiceSample, array $utteranceEmbedding): ?float
    {
        if (! is_array($voiceSample->embedding) || $voiceSample->embedding === []) {
            return null;
        }

        try {
            return $this->cosineSimilarity($voiceSample->embedding, $utteranceEmbedding);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /**
     * @param  array<int, float>  $left
     * @param  array<int, float>  $right
     */
    private function cosineSimilarity(array $left, array $right): float
    {
        if ($left === [] || $right === [] || count($left) !== count($right)) {
            throw new InvalidArgumentException('Embeddings must be non-empty and have the same dimension.');
        }

        $dotProduct = 0.0;
        $leftMagnitude = 0.0;
        $rightMagnitude = 0.0;

        foreach ($left as $index => $leftValue) {
            $leftFloat = (float) $leftValue;
            $rightFloat = (float) $right[$index];

            $dotProduct += $leftFloat * $rightFloat;
            $leftMagnitude += $leftFloat ** 2;
            $rightMagnitude += $rightFloat ** 2;
        }

        if ($leftMagnitude === 0.0 || $rightMagnitude === 0.0) {
            return 0.0;
        }

        return $dotProduct / (sqrt($leftMagnitude) * sqrt($rightMagnitude));
    }

    private function elapsedMilliseconds(float $startedAt): int
    {
        return (int) round((microtime(true) - $startedAt) * 1000);
    }
}
