<?php

namespace App\Services\Voice;

use App\Models\VoiceProfile;
use App\Models\VoiceSample;
use App\Services\Audio\StoredAudioNormalizer;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class VoiceEnrollmentService
{
    public function __construct(
        private readonly SpeakerVerificationClient $speakerVerificationClient,
        private readonly StoredAudioNormalizer $storedAudioNormalizer,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function status(?Authenticatable $user = null): array
    {
        $activeProfile = $this->visibleProfilesQuery($user)
            ->with('voiceSamples')
            ->where('is_active', true)
            ->latest('id')
            ->first();

        $draftProfile = $this->visibleProfilesQuery($user)
            ->with('voiceSamples')
            ->where('is_active', false)
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->first();

        return [
            'sample_target_count' => (int) config('speaker_verification.sample_target_count', 5),
            'active_profile' => $activeProfile ? $this->serializeProfile($activeProfile) : null,
            'draft_profile' => $draftProfile ? $this->serializeProfile($draftProfile) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function storeSample(UploadedFile $audio, ?string $name = null, ?Authenticatable $user = null, ?int $voiceProfileId = null): array
    {
        $disk = (string) config('speaker_verification.audio.disk');
        $directory = trim((string) config('speaker_verification.audio.directory'), '/');

        $normalizedAudio = $this->storedAudioNormalizer->normalizeAndStore(
            audio: $audio,
            disk: $disk,
            directory: $directory,
            timeout: (int) config('speaker_verification.timeout', 20),
        );

        $embedding = $this->speakerVerificationClient->embedContents(
            Storage::disk($disk)->get($normalizedAudio['audio_path']),
            basename($normalizedAudio['audio_path']),
        );

        $profile = DB::transaction(function () use ($voiceProfileId, $user, $name, $normalizedAudio, $embedding): VoiceProfile {
            $profile = $this->resolveDraftProfile($voiceProfileId, $user);

            $profile->forceFill([
                'user_id' => $user?->getAuthIdentifier(),
                'name' => filled($name) ? trim((string) $name) : $profile->name,
                'is_active' => false,
            ])->save();

            $profile->voiceSamples()->create([
                'audio_path' => $normalizedAudio['audio_path'],
                'embedding' => $embedding['embedding'],
                'duration_ms' => $embedding['duration_ms'],
                'metadata' => [
                    'provider' => data_get($embedding['raw_response'], 'provider'),
                    'model' => data_get($embedding['raw_response'], 'model'),
                ],
            ]);

            return $this->refreshProfileEmbedding($profile);
        });

        return $this->serializeProfile($profile->load('voiceSamples'));
    }

    /**
     * @return array<string, mixed>
     */
    public function finalize(VoiceProfile $voiceProfile, ?string $name = null, ?Authenticatable $user = null): array
    {
        $profile = $this->authorizeVisibleProfile($voiceProfile, $user);

        if ($profile->voiceSamples()->count() === 0) {
            throw new RuntimeException('Record at least one voice sample before finalizing enrollment.');
        }

        $profile = DB::transaction(function () use ($profile, $user, $name): VoiceProfile {
            $this->visibleProfilesQuery($user)->whereKeyNot($profile->id)->update(['is_active' => false]);

            $profile = $this->refreshProfileEmbedding($profile);
            $profile->forceFill([
                'name' => filled($name) ? trim((string) $name) : ($profile->name ?: 'My voice'),
                'is_active' => true,
            ])->save();

            return $profile->fresh(['voiceSamples']);
        });

        return $this->serializeProfile($profile);
    }

    /**
     * @return array<string, mixed>
     */
    public function deleteSample(VoiceSample $voiceSample, ?Authenticatable $user = null): array
    {
        $voiceSample->loadMissing('voiceProfile.voiceSamples');
        $profile = $this->authorizeVisibleProfile($voiceSample->voiceProfile, $user);
        $disk = (string) config('speaker_verification.audio.disk');

        if (filled($voiceSample->audio_path)) {
            Storage::disk($disk)->delete($voiceSample->audio_path);
        }

        $voiceSample->delete();

        $profile = $this->refreshProfileEmbedding($profile);

        return [
            'deleted_voice_sample_id' => $voiceSample->id,
            'profile' => $this->serializeProfile($profile->load('voiceSamples')),
        ];
    }

    private function authorizeVisibleProfile(VoiceProfile $voiceProfile, ?Authenticatable $user = null): VoiceProfile
    {
        $visibleProfile = $this->visibleProfilesQuery($user)->find($voiceProfile->id);

        if (! $visibleProfile) {
            throw new RuntimeException('The selected voice profile could not be found.');
        }

        return $visibleProfile->load('voiceSamples');
    }

    private function resolveDraftProfile(?int $voiceProfileId, ?Authenticatable $user = null): VoiceProfile
    {
        if ($voiceProfileId !== null) {
            $profile = $this->visibleProfilesQuery($user)->find($voiceProfileId);

            if ($profile) {
                return $profile;
            }
        }

        $draftProfile = $this->visibleProfilesQuery($user)
            ->where('is_active', false)
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->first();

        if ($draftProfile) {
            return $draftProfile;
        }

        return new VoiceProfile;
    }

    private function visibleProfilesQuery(?Authenticatable $user = null): Builder
    {
        return VoiceProfile::query()
            ->when($user, function ($query, Authenticatable $user) {
                return $query->where(function ($query) use ($user): void {
                    $query
                        ->where('user_id', $user->getAuthIdentifier())
                        ->orWhereNull('user_id');
                });
            }, fn (Builder $query): Builder => $query->whereNull('user_id'));
    }

    private function refreshProfileEmbedding(VoiceProfile $voiceProfile): VoiceProfile
    {
        $voiceProfile->load('voiceSamples');

        /** @var Collection<int, VoiceSample> $samples */
        $samples = $voiceProfile->voiceSamples
            ->filter(fn (VoiceSample $voiceSample): bool => is_array($voiceSample->embedding) && $voiceSample->embedding !== [])
            ->values();

        $embedding = $samples->isEmpty()
            ? null
            : $this->speakerVerificationClient->averageEmbeddings(
                $samples->map(fn (VoiceSample $voiceSample): array => $voiceSample->embedding ?? [])
                    ->all(),
            );

        $voiceProfile->forceFill([
            'embedding_input' => $this->buildEmbeddingInput($voiceProfile, $samples),
            'embedding' => $embedding,
            'sample_count' => $voiceProfile->voiceSamples->count(),
        ])->save();

        return $voiceProfile->fresh(['voiceSamples']);
    }

    /**
     * @param  Collection<int, VoiceSample>  $samples
     */
    private function buildEmbeddingInput(VoiceProfile $voiceProfile, Collection $samples): ?string
    {
        if ($samples->isEmpty()) {
            return null;
        }

        return implode("\n", array_filter([
            'Voice Enrollment Profile',
            filled($voiceProfile->name) ? sprintf('Name: %s', trim((string) $voiceProfile->name)) : null,
            sprintf('Sample count: %d', $samples->count()),
            sprintf('Sample ids: %s', $samples->pluck('id')->implode(', ')),
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeProfile(VoiceProfile $voiceProfile): array
    {
        $voiceProfile->loadMissing('voiceSamples');

        return [
            'id' => $voiceProfile->id,
            'name' => $voiceProfile->name,
            'is_active' => $voiceProfile->is_active,
            'sample_count' => $voiceProfile->sample_count,
            'has_embedding' => is_array($voiceProfile->embedding) && $voiceProfile->embedding !== [],
            'samples' => $voiceProfile->voiceSamples
                ->sortByDesc('id')
                ->values()
                ->map(fn (VoiceSample $voiceSample): array => [
                    'id' => $voiceSample->id,
                    'audio_path' => $voiceSample->audio_path,
                    'duration_ms' => $voiceSample->duration_ms,
                    'created_at' => $voiceSample->created_at?->toIso8601String(),
                ])->all(),
        ];
    }
}
