<?php

use App\Models\VoiceProfile;
use App\Models\VoiceSample;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

it('persists voice profiles and voice samples when an enrollment sample is uploaded', function () {
    $embedding = array_replace(array_fill(0, 192, 0.0), [0 => 0.1, 1 => 0.2, 2 => 0.3]);

    config()->set('speaker_verification.service_url', 'http://voice.test');
    config()->set('speaker_verification.audio.disk', 'local');
    config()->set('speaker_verification.audio.directory', 'voice-enrollment');

    Storage::fake('local');
    Process::fake();

    Http::fake([
        'http://voice.test/embed' => Http::response([
            'embedding' => $embedding,
            'duration_ms' => 1200,
            'provider' => 'speechbrain',
            'model' => 'ecapa',
        ]),
        'http://voice.test/average-embeddings' => Http::response([
            'embedding' => $embedding,
        ]),
    ]);

    $response = $this->post('/api/training/voice-enrollment/samples', [
        'name' => 'Andy',
        'audio' => UploadedFile::fake()->createWithContent('sample.wav', 'voice-sample-audio'),
    ], [
        'Accept' => 'application/json',
    ]);

    $response
        ->assertCreated()
        ->assertJsonPath('data.name', 'Andy')
        ->assertJsonPath('data.sample_count', 1)
        ->assertJsonPath('data.is_active', false);

    $voiceProfile = VoiceProfile::query()->sole();
    $voiceSample = VoiceSample::query()->sole();

    expect($voiceProfile->name)->toBe('Andy');
    expect($voiceProfile->sample_count)->toBe(1);
    expect($voiceProfile->embedding)->toHaveCount(192);
    expect($voiceProfile->embedding[0])->toBe(0.1);
    expect($voiceProfile->embedding[1])->toBe(0.2);
    expect($voiceProfile->embedding[2])->toBe(0.3);
    expect($voiceSample->voice_profile_id)->toBe($voiceProfile->id);
    expect($voiceSample->duration_ms)->toBe(1200);
    expect($voiceSample->audio_path)->toEndWith('.wav');

    Storage::disk('local')->assertExists($voiceSample->audio_path);

    Http::assertSent(function (Request $request): bool {
        return $request->url() === 'http://voice.test/embed';
    });
});

it('finalizes a voice profile and marks it active', function () {
    $embedding = array_replace(array_fill(0, 192, 0.0), [0 => 0.2, 1 => 0.3, 2 => 0.4]);

    config()->set('speaker_verification.service_url', 'http://voice.test');

    $voiceProfile = VoiceProfile::factory()->create([
        'user_id' => null,
        'is_active' => false,
        'sample_count' => 2,
        'embedding' => null,
    ]);
    VoiceSample::factory()->for($voiceProfile)->count(2)->create([
        'embedding' => $embedding,
    ]);

    Http::fake([
        'http://voice.test/average-embeddings' => Http::response([
            'embedding' => $embedding,
        ]),
    ]);

    $response = $this->postJson('/api/training/voice-enrollment/finalize', [
        'voice_profile_id' => $voiceProfile->id,
        'name' => 'Andy voice',
    ]);

    $response
        ->assertSuccessful()
        ->assertJsonPath('data.id', $voiceProfile->id)
        ->assertJsonPath('data.name', 'Andy voice')
        ->assertJsonPath('data.is_active', true)
        ->assertJsonPath('data.sample_count', 2);

    expect($voiceProfile->fresh()?->is_active)->toBeTrue();
    expect($voiceProfile->fresh()?->embedding)->toHaveCount(192);
    expect($voiceProfile->fresh()?->embedding[0])->toBe(0.2);
    expect($voiceProfile->fresh()?->embedding[1])->toBe(0.3);
    expect($voiceProfile->fresh()?->embedding[2])->toBe(0.4);
});
