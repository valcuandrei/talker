<?php

use App\Ai\Agents\TrainingAssistantReplyAgent;
use App\Ai\Agents\TrainingInterpretationAgent;
use App\Models\Message;
use App\Models\TrainingExample;
use App\Models\VoiceProfile;
use App\SpeakerType;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Embeddings;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Transcription;

beforeEach(function () {
    config()->set('ai.providers.openai.key', 'test-key');
    config()->set('training.transcription.provider', 'openai');
    config()->set('training.transcription.model', 'gpt-4o-transcribe');
    config()->set('training.interpretation.provider', 'openai');
    config()->set('training.interpretation.model', 'gpt-4.1-mini');
    config()->set('training.reply.provider', 'openai');
    config()->set('training.reply.model', 'gpt-4.1-mini');
    config()->set('training.audio.disk', 'local');
    config()->set('training.audio.directory', 'training-recordings');
    config()->set('speaker_verification.service_url', 'http://voice.test');
    config()->set('speaker_verification.audio.disk', 'local');
    config()->set('speaker_verification.user_threshold', 0.78);
    config()->set('speaker_verification.unknown_threshold', 0.58);

    Storage::fake('local');
    Process::fake();
    Transcription::fake(['hello there']);
});

it('interprets and saves training memory for enrolled-user turns', function () {
    $profileEmbedding = array_replace(array_fill(0, 192, 0.0), [0 => 0.3, 1 => 0.4, 2 => 0.5]);
    $utteranceEmbedding = array_replace(array_fill(0, 192, 0.0), [0 => 0.31, 1 => 0.4, 2 => 0.49]);

    VoiceProfile::factory()->active()->create([
        'user_id' => null,
        'embedding' => $profileEmbedding,
    ]);

    Http::fake([
        'http://voice.test/verify' => Http::response([
            'similarity' => 0.91,
            'utterance_embedding' => $utteranceEmbedding,
        ]),
    ]);

    Embeddings::fake([[[0.11, 0.22, 0.33]]]);
    TrainingInterpretationAgent::fake(['Hello there']);
    TrainingAssistantReplyAgent::fake(['Hi Andy.']);

    $response = $this->post('/api/training/chat', [
        'audio' => UploadedFile::fake()->createWithContent('turn.wav', 'verified-user-audio'),
    ], [
        'Accept' => 'application/json',
    ]);

    $response
        ->assertSuccessful()
        ->assertJsonPath('speaker_type', 'user')
        ->assertJsonPath('user_message.speaker_type', 'user')
        ->assertJsonPath('interpreted_text', 'Hello there')
        ->assertJsonPath('assistant_message.content', 'Hi Andy.');

    expect(Message::query()->where('role', 'user')->sole()->speaker_type)->toBe(SpeakerType::User);
    expect((string) $response->json('audio_path'))->toEndWith('.wav');
    expect(TrainingExample::query()->count())->toBe(1);

    Http::assertSent(fn (Request $request): bool => $request->url() === 'http://voice.test/verify');
    TrainingInterpretationAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === 'hello there');
});

it('stores other-speaker turns as transcript-only context and skips interpretation', function () {
    $profileEmbedding = array_replace(array_fill(0, 192, 0.0), [0 => 0.3, 1 => 0.4, 2 => 0.5]);
    $utteranceEmbedding = array_replace(array_fill(0, 192, 0.0), [0 => 0.01, 1 => 0.02, 2 => 0.03]);

    VoiceProfile::factory()->active()->create([
        'user_id' => null,
        'embedding' => $profileEmbedding,
    ]);

    Http::fake([
        'http://voice.test/verify' => Http::response([
            'similarity' => 0.32,
            'utterance_embedding' => $utteranceEmbedding,
        ]),
    ]);

    TrainingInterpretationAgent::fake(['should not run']);
    TrainingAssistantReplyAgent::fake(['should not run']);

    $response = $this->post('/api/training/chat', [
        'audio' => UploadedFile::fake()->createWithContent('turn.wav', 'other-speaker-audio'),
    ], [
        'Accept' => 'application/json',
    ]);

    $response
        ->assertSuccessful()
        ->assertJsonPath('speaker_type', 'other')
        ->assertJsonPath('user_message.speaker_type', 'other')
        ->assertJsonPath('interpreted_text', null)
        ->assertJsonPath('assistant_reply', '')
        ->assertJsonPath('assistant_message', null);

    expect(Message::query()->where('role', 'user')->sole()->speaker_type)->toBe(SpeakerType::Other);
    expect(TrainingExample::query()->count())->toBe(0);

    TrainingInterpretationAgent::assertNeverPrompted();
    TrainingAssistantReplyAgent::assertNeverPrompted();
});

it('stores unknown-speaker turns as transcript-only context and skips interpretation', function () {
    $profileEmbedding = array_replace(array_fill(0, 192, 0.0), [0 => 0.3, 1 => 0.4, 2 => 0.5]);
    $utteranceEmbedding = array_replace(array_fill(0, 192, 0.0), [0 => 0.11, 1 => 0.12, 2 => 0.13]);

    VoiceProfile::factory()->active()->create([
        'user_id' => null,
        'embedding' => $profileEmbedding,
    ]);

    Http::fake([
        'http://voice.test/verify' => Http::response([
            'similarity' => 0.62,
            'utterance_embedding' => $utteranceEmbedding,
        ]),
    ]);

    TrainingInterpretationAgent::fake(['should not run']);
    TrainingAssistantReplyAgent::fake(['should not run']);

    $response = $this->post('/api/training/chat', [
        'audio' => UploadedFile::fake()->createWithContent('turn.wav', 'unknown-speaker-audio'),
    ], [
        'Accept' => 'application/json',
    ]);

    $response
        ->assertSuccessful()
        ->assertJsonPath('speaker_type', 'unknown')
        ->assertJsonPath('user_message.speaker_type', 'unknown')
        ->assertJsonPath('interpreted_text', null)
        ->assertJsonPath('assistant_message', null);

    expect(Message::query()->where('role', 'user')->sole()->speaker_type)->toBe(SpeakerType::Unknown);
    expect(TrainingExample::query()->count())->toBe(0);

    TrainingInterpretationAgent::assertNeverPrompted();
});

it('classifies audio safely as unknown when no active voice profile exists', function () {
    TrainingInterpretationAgent::fake(['should not run']);
    TrainingAssistantReplyAgent::fake(['should not run']);

    $response = $this->post('/api/training/chat', [
        'audio' => UploadedFile::fake()->createWithContent('turn.wav', 'no-profile-audio'),
    ], [
        'Accept' => 'application/json',
    ]);

    $response
        ->assertSuccessful()
        ->assertJsonPath('speaker_type', 'unknown')
        ->assertJsonPath('interpreted_text', null)
        ->assertJsonPath('assistant_message', null);

    expect(TrainingExample::query()->count())->toBe(0);
    TrainingInterpretationAgent::assertNeverPrompted();
});

it('classifies audio safely as unknown when the speaker verification service fails', function () {
    $profileEmbedding = array_replace(array_fill(0, 192, 0.0), [0 => 0.3, 1 => 0.4, 2 => 0.5]);

    VoiceProfile::factory()->active()->create([
        'user_id' => null,
        'embedding' => $profileEmbedding,
    ]);

    Http::fake([
        'http://voice.test/verify' => Http::failedConnection(),
    ]);

    TrainingInterpretationAgent::fake(['should not run']);
    TrainingAssistantReplyAgent::fake(['should not run']);

    $response = $this->post('/api/training/chat', [
        'audio' => UploadedFile::fake()->createWithContent('turn.wav', 'service-failure-audio'),
    ], [
        'Accept' => 'application/json',
    ]);

    $response
        ->assertSuccessful()
        ->assertJsonPath('speaker_type', 'unknown')
        ->assertJsonPath('interpreted_text', null)
        ->assertJsonPath('assistant_message', null);

    expect(TrainingExample::query()->count())->toBe(0);
    TrainingInterpretationAgent::assertNeverPrompted();
});
