<?php

namespace App\Services\Voice;

use App\Models\VoiceProfile;
use App\SpeakerType;
use Illuminate\Support\Facades\Storage;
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
        $voiceProfile = $this->activeProfile($userId);

        if (! $voiceProfile || ! is_array($voiceProfile->embedding) || $voiceProfile->embedding === []) {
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

        $similarity = $result['similarity'];
        $speakerType = $this->classifySimilarity($similarity);

        return [
            'speaker_type' => $speakerType,
            'speaker_confidence' => $similarity,
            'voice_profile_id' => $speakerType === SpeakerType::User ? $voiceProfile->id : null,
            'utterance_embedding' => $result['utterance_embedding'],
            'raw_response' => [
                ...$result['raw_response'],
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
}
