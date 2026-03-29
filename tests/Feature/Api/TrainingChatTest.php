<?php

use App\Ai\Agents\TrainingAssistantReplyAgent;
use App\Ai\Agents\TrainingInterpretationAgent;
use App\MessageRole;
use App\Models\Language;
use App\Models\Message;
use App\Models\Session;
use App\Models\TrainingExample;
use App\Models\VoiceProfile;
use App\Services\Training\AudioTranscriptionService;
use App\SessionMode;
use App\TrainingExampleConfirmationType;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\Fluent\AssertableJson;
use Laravel\Ai\Embeddings;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Prompts\TranscriptionPrompt;
use Laravel\Ai\Transcription;
use Mockery\MockInterface;

it('handles a successful voice training request', function () {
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

    Storage::fake('local');
    Process::fake();
    $language = Language::factory()->english()->create();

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

    Transcription::fake(['lara con']);
    Embeddings::fake([[[0.11, 0.22, 0.33]]]);
    TrainingInterpretationAgent::fake(['Laracon']);
    TrainingAssistantReplyAgent::fake(['That sounds great. Are you talking about the Laravel conference?']);

    $response = $this->post('/api/training/chat', [
        'audio' => UploadedFile::fake()->createWithContent('turn.wav', 'laravel-training-audio'),
        'language_id' => $language->id,
    ], [
        'Accept' => 'application/json',
    ]);

    $session = Session::query()->with('messages')->first();

    $response
        ->assertSuccessful()
        ->assertJsonPath('session_id', $session?->id)
        ->assertJsonPath('raw_transcript', 'lara con')
        ->assertJsonPath('interpreted_text', 'Laracon')
        ->assertJsonPath('assistant_reply', 'That sounds great. Are you talking about the Laravel conference?')
        ->assertJsonPath('session_language_id', $language->id)
        ->assertJsonPath('speaker_type', 'user')
        ->assertJsonPath('user_message.language_id', $language->id)
        ->assertJsonPath('user_message.role', 'user')
        ->assertJsonPath('user_message.speaker_type', 'user')
        ->assertJsonPath('assistant_message.role', 'assistant')
        ->assertJsonPath('assistant_message.reply_to_message_id', $response->json('user_message.id'))
        ->assertJsonPath('debug.transcription.text', 'lara con')
        ->assertJsonPath('debug.transcription.model', 'gpt-4o-transcribe')
        ->assertJsonPath('debug.speaker_verification.speaker_type', 'user')
        ->assertJsonPath('debug.interpretation.model', 'gpt-4.1-mini')
        ->assertJsonPath('debug.assistant.model', 'gpt-4.1-mini');

    $response->assertJson(fn (AssertableJson $json) => $json
        ->where('transcript_confidence', fn (mixed $value): bool => is_numeric($value) && $value >= 0.0 && $value <= 1.0)
        ->where('user_message.transcript_confidence', fn (mixed $value): bool => is_numeric($value) && $value >= 0.0 && $value <= 1.0)
        ->etc());

    expect((string) $response->json('audio_path'))->toStartWith('training-recordings/');
    expect((string) $response->json('audio_path'))->toEndWith('.wav');
    Storage::disk('local')->assertExists((string) $response->json('audio_path'));
    expect($session)->not->toBeNull();
    expect($session?->language_id)->toBe($language->id);
    expect($session?->mode)->toBe(SessionMode::Training);
    expect($session?->messages)->toHaveCount(2);
    expect($session?->messages[0]->language_id)->toBe($language->id);
    expect(TrainingExample::query()->sole()->language_id)->toBe($language->id);
    expect($session?->messages->pluck('role')->all())->toBe([
        MessageRole::User,
        MessageRole::Assistant,
    ]);
    expect($session?->messages[1]->reply_to_message_id)->toBe($session?->messages[0]->id);

    Transcription::assertGenerated(function (TranscriptionPrompt $prompt) {
        return $prompt->model === 'gpt-4o-transcribe';
    });

    TrainingInterpretationAgent::assertPrompted(function (AgentPrompt $prompt) {
        return $prompt->prompt === 'lara con';
    });

    TrainingAssistantReplyAgent::assertPrompted(function (AgentPrompt $prompt) {
        return $prompt->prompt === 'Laracon';
    });
});

it('accepts typed fallback training requests without audio', function () {
    config()->set('training.interpretation.provider', 'openai');
    config()->set('training.interpretation.model', 'gpt-4.1-mini');
    config()->set('training.reply.provider', 'openai');
    config()->set('training.reply.model', 'gpt-4.1-mini');

    Embeddings::fake([[[0.11, 0.22, 0.33]]]);
    TrainingInterpretationAgent::fake(['pest-e2e']);
    TrainingAssistantReplyAgent::fake(['I know that package. What are you building with it?']);

    $language = Language::factory()->romanian()->create();

    $response = $this->postJson('/api/training/chat', [
        'typed_message' => 'pest e two e',
        'language_id' => $language->id,
    ]);

    $session = Session::query()->first();

    $response
        ->assertSuccessful()
        ->assertJsonPath('raw_transcript', 'pest e two e')
        ->assertJsonPath('transcript_confidence', 1)
        ->assertJsonPath('interpreted_text', 'pest-e2e')
        ->assertJsonPath('session_id', $session?->id)
        ->assertJsonPath('session_language_id', $language->id)
        ->assertJsonPath('user_message.confirmation_type', 'accepted')
        ->assertJsonPath('user_message.language_id', $language->id)
        ->assertJsonPath('user_message.transcript_confidence', 1)
        ->assertJsonPath('audio_path', null);

    expect(TrainingExample::query()->sole()->confirmation_type)->toBe(TrainingExampleConfirmationType::Accepted);
    expect(TrainingExample::query()->sole()->language_id)->toBe($language->id);

    Transcription::assertNothingGenerated();
});

it('auto-saves a new training example as accepted when transcript confidence is above the threshold', function () {
    config()->set('training.acceptance.auto_accept_threshold', 0.8);
    config()->set('training.interpretation.provider', 'openai');
    config()->set('training.interpretation.model', 'gpt-4.1-mini');
    config()->set('training.reply.provider', 'openai');
    config()->set('training.reply.model', 'gpt-4.1-mini');

    $this->mock(AudioTranscriptionService::class, function (MockInterface $mock): void {
        $mock->shouldReceive('typedFallback')
            ->once()
            ->with('lara con')
            ->andReturn([
                'text' => 'lara con',
                'audio_path' => null,
                'raw_response' => [
                    'provider' => 'typed_fallback',
                    'source' => 'typed_message',
                    'transcript_confidence' => 0.95,
                ],
            ]);
    });

    Embeddings::fake([[[0.11, 0.22, 0.33]]]);
    TrainingInterpretationAgent::fake(['Laracon']);
    TrainingAssistantReplyAgent::fake(['Are you talking about Laracon?']);

    $response = $this->postJson('/api/training/chat', [
        'typed_message' => 'lara con',
    ]);

    $trainingExample = TrainingExample::query()->sole();

    $response
        ->assertSuccessful()
        ->assertJsonPath('transcript_confidence', 0.95)
        ->assertJsonPath('user_message.confirmation_type', 'accepted')
        ->assertJsonPath('user_message.transcript_confidence', 0.95);

    expect($trainingExample->confirmation_type)->toBe(TrainingExampleConfirmationType::Accepted);
    expect($trainingExample->embedding_input)->not->toBeNull();
    expect($trainingExample->embedding)->toHaveCount(1536);
});

it('auto-saves a new training example as pending when transcript confidence is below the threshold', function () {
    config()->set('training.acceptance.auto_accept_threshold', 0.8);
    config()->set('training.interpretation.provider', 'openai');
    config()->set('training.interpretation.model', 'gpt-4.1-mini');
    config()->set('training.reply.provider', 'openai');
    config()->set('training.reply.model', 'gpt-4.1-mini');

    $this->mock(AudioTranscriptionService::class, function (MockInterface $mock): void {
        $mock->shouldReceive('typedFallback')
            ->once()
            ->with('lara con')
            ->andReturn([
                'text' => 'lara con',
                'audio_path' => null,
                'raw_response' => [
                    'provider' => 'typed_fallback',
                    'source' => 'typed_message',
                    'transcript_confidence' => 0.35,
                ],
            ]);
    });

    Embeddings::fake([[[0.11, 0.22, 0.33]]]);
    TrainingInterpretationAgent::fake(['Laracon']);
    TrainingAssistantReplyAgent::fake(['Are you talking about Laracon?']);

    $response = $this->postJson('/api/training/chat', [
        'typed_message' => 'lara con',
    ]);

    $trainingExample = TrainingExample::query()->sole();

    $response
        ->assertSuccessful()
        ->assertJsonPath('transcript_confidence', 0.35)
        ->assertJsonPath('user_message.confirmation_type', 'pending')
        ->assertJsonPath('user_message.transcript_confidence', 0.35);

    expect($trainingExample->confirmation_type)->toBe(TrainingExampleConfirmationType::Pending);
    expect($trainingExample->embedding_input)->not->toBeNull();
});

it('validates that audio or typed fallback is provided', function () {
    $response = $this->postJson('/api/training/chat', [
        'session_id' => 'invalid',
    ]);

    $response
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['audio', 'typed_message', 'session_id']);
});

it('validates uploaded audio input', function () {
    $response = $this->post('/api/training/chat', [
        'audio' => UploadedFile::fake()->create('turn.txt', 10, 'text/plain'),
    ], [
        'Accept' => 'application/json',
    ]);

    $response
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['audio']);
});

it('validates the typed fallback payload', function () {
    $response = $this->postJson('/api/training/chat', [
        'typed_message' => ['not-a-string'],
    ]);

    $response
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['typed_message']);
});

it('appends a new user and assistant message to an existing training session', function () {
    config()->set('training.interpretation.provider', 'openai');
    config()->set('training.interpretation.model', 'gpt-4.1-mini');
    config()->set('training.reply.provider', 'openai');
    config()->set('training.reply.model', 'gpt-4.1-mini');

    $session = Session::factory()->create([
        'mode' => SessionMode::Training,
        'subject' => 'Laravel conferences',
    ]);

    Message::factory()->for($session)->create([
        'role' => MessageRole::User,
        'content' => 'Laracon Europe',
        'raw_transcript' => 'lara con europe',
        'interpreted_text' => 'Laracon Europe',
    ]);
    Message::factory()->for($session)->assistant()->create([
        'content' => 'What do you like about it?',
    ]);

    Embeddings::fake([[[0.11, 0.22, 0.33]]]);
    TrainingInterpretationAgent::fake(['The hallway conversations']);
    TrainingAssistantReplyAgent::fake(['That makes sense. Meeting other Laravel developers can be the best part.']);

    $response = $this->postJson('/api/training/chat', [
        'session_id' => $session->id,
        'typed_message' => 'the hallway ones',
    ]);

    $response
        ->assertSuccessful()
        ->assertJsonPath('session_id', $session->id)
        ->assertJsonPath('user_message.content', 'The hallway conversations')
        ->assertJsonPath('assistant_message.content', 'That makes sense. Meeting other Laravel developers can be the best part.');

    expect($session->fresh()->messages)->toHaveCount(4);
});

it('falls back to the raw transcript when interpretation generation fails during chat', function () {
    config()->set('training.interpretation.provider', 'openai');
    config()->set('training.interpretation.model', 'gpt-4.1-mini');
    config()->set('training.reply.provider', 'openai');
    config()->set('training.reply.model', 'gpt-4.1-mini');

    Embeddings::fake([[[0.11, 0.22, 0.33]]]);
    TrainingInterpretationAgent::fake(fn () => throw new RuntimeException('Interpretation timeout'));
    TrainingAssistantReplyAgent::fake(['Could you tell me a bit more about that?']);

    $response = $this->postJson('/api/training/chat', [
        'typed_message' => 'lara con',
    ]);

    $response
        ->assertSuccessful()
        ->assertJsonPath('raw_transcript', 'lara con')
        ->assertJsonPath('interpreted_text', 'lara con')
        ->assertJsonPath('user_message.content', 'lara con')
        ->assertJsonPath('assistant_message.content', 'Could you tell me a bit more about that?')
        ->assertJsonPath('debug.interpretation.fallback', true)
        ->assertJsonPath('debug.interpretation.source', 'raw_transcript');
});

it('returns a safe fallback reply when openai reply generation fails during chat', function () {
    config()->set('training.interpretation.provider', 'openai');
    config()->set('training.interpretation.model', 'gpt-4.1-mini');
    config()->set('training.reply.provider', 'openai');
    config()->set('training.reply.model', 'gpt-4.1-mini');

    Embeddings::fake([[[0.11, 0.22, 0.33]]]);
    TrainingInterpretationAgent::fake(['Laracon']);
    TrainingAssistantReplyAgent::fake(fn () => throw new RuntimeException('Reply timeout'));

    $response = $this->postJson('/api/training/chat', [
        'typed_message' => 'lara con',
    ]);

    $response
        ->assertSuccessful()
        ->assertJsonPath('interpreted_text', 'Laracon')
        ->assertJsonPath('assistant_reply', 'I want to make sure I understood you correctly. Could you say that another way or add a bit more detail?')
        ->assertJsonPath('assistant_message.content', 'I want to make sure I understood you correctly. Could you say that another way or add a bit more detail?')
        ->assertJsonPath('debug.assistant.fallback', true)
        ->assertJsonPath('debug.assistant.input_source', 'interpreted_text');
});
