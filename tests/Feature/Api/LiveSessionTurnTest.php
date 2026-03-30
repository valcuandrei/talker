<?php

use App\Ai\Agents\TrainingInterpretationAgent;
use App\MessageRole;
use App\Models\Language;
use App\Models\Message;
use App\Models\Session;
use App\Models\TrainingExample;
use App\Models\User;
use App\Models\VoiceProfile;
use App\Services\Training\AudioTranscriptionService;
use App\SessionMode;
use App\TrainingExampleConfirmationType;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Embeddings;
use Laravel\Ai\Prompts\EmbeddingsPrompt;
use Laravel\Ai\Prompts\TranscriptionPrompt;
use Laravel\Ai\Transcription;
use Mockery\MockInterface;

beforeEach(function () {
    config()->set('ai.providers.openai.key', 'test-key');
    config()->set('training.transcription.provider', 'openai');
    config()->set('training.transcription.model', 'gpt-4o-transcribe');
    config()->set('training.interpretation.provider', 'openai');
    config()->set('training.interpretation.model', 'gpt-4.1-mini');
    config()->set('training.audio.disk', 'local');
    config()->set('training.audio.directory', 'training-recordings');
    config()->set('speaker_verification.service_url', 'http://voice.test');
    config()->set('speaker_verification.audio.disk', 'local');

    Storage::fake('local');
    Process::fake();
});

it('returns interpreted user turns without generating an assistant reply in live mode', function () {
    $language = Language::factory()->english()->create();
    $session = Session::factory()->create([
        'mode' => SessionMode::Conversation,
        'subject' => 'Call with client',
        'language_id' => $language->id,
    ]);
    $profileEmbedding = array_replace(array_fill(0, 192, 0.0), [0 => 0.3, 1 => 0.4, 2 => 0.5]);
    $speakerUtteranceEmbedding = array_replace(array_fill(0, 192, 0.0), [0 => 0.31, 1 => 0.4, 2 => 0.49]);
    $audioContentEmbedding = array_replace(array_fill(0, 768, 0.0), [0 => 0.17, 1 => 0.23, 2 => 0.91]);

    VoiceProfile::factory()->active()->create([
        'user_id' => null,
        'embedding' => $profileEmbedding,
    ]);

    Http::fake([
        'http://voice.test/verify' => Http::response([
            'similarity' => 0.91,
            'utterance_embedding' => $speakerUtteranceEmbedding,
        ]),
        'http://voice.test/embed-utterance' => Http::response([
            'embedding' => $audioContentEmbedding,
            'duration_ms' => 1240,
            'dimensions' => 768,
            'provider' => 'torchaudio',
            'model' => 'hubert-base-ls960',
        ]),
    ]);

    Transcription::fake(['lara con']);
    Embeddings::fake([[[0.11, 0.22, 0.33]]]);
    TrainingInterpretationAgent::fake(['Laracon']);

    $response = $this->post('/api/live-session/turns', [
        'audio' => UploadedFile::fake()->createWithContent('turn.wav', 'live-user-audio'),
        'session_id' => $session->id,
        'language_id' => $language->id,
    ], [
        'Accept' => 'application/json',
    ]);

    $response
        ->assertSuccessful()
        ->assertJsonPath('session_id', $session->id)
        ->assertJsonPath('raw_transcript', 'lara con')
        ->assertJsonPath('interpreted_text', 'Laracon')
        ->assertJsonPath('speaker_type', 'user')
        ->assertJsonPath('speaker_confidence', 0.91)
        ->assertJsonPath('user_message.content', 'Laracon')
        ->assertJsonPath('user_message.created_at', fn (mixed $value): bool => is_string($value) && $value !== '')
        ->assertJsonPath('user_message.speaker_type', 'user')
        ->assertJsonPath('user_message.speaker_confidence', 0.91)
        ->assertJsonPath('user_message.speaker_decision_score', 0.91)
        ->assertJsonPath('user_message.speaker_user_threshold', (float) config('speaker_verification.user_threshold'))
        ->assertJsonPath('user_message.speaker_unknown_threshold', (float) config('speaker_verification.unknown_threshold'))
        ->assertJsonPath('user_message.retrieval_examples_used', 0)
        ->assertJsonPath('user_message.retrieval_source', null)
        ->assertJsonMissingPath('assistant_reply')
        ->assertJsonMissingPath('assistant_message');

    expect($response->json('transcript_confidence'))->not->toBeNull();

    expect($session->fresh()?->mode)->toBe(SessionMode::Conversation);
    expect($session->fresh()?->messages)->toHaveCount(1);
    expect($session->fresh()?->messages->sole()->role)->toBe(MessageRole::User);
    expect(TrainingExample::query()->count())->toBe(1);
});

it('rejects blank typed live turns so no empty turn is created', function () {
    $session = Session::factory()->create([
        'mode' => SessionMode::Conversation,
    ]);

    $response = $this->postJson('/api/live-session/turns', [
        'session_id' => $session->id,
        'typed_message' => '   ',
    ]);

    $response
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['typed_message']);

    expect($session->fresh()?->messages)->toHaveCount(0);
});

it('uses the explicit live capture language for Romanian transcription', function () {
    $romanian = Language::factory()->romanian()->create();
    $english = Language::factory()->english()->create();
    $session = Session::factory()->create([
        'mode' => SessionMode::Conversation,
        'subject' => 'Romanian call',
        'language_id' => $english->id,
    ]);

    VoiceProfile::factory()->active()->create([
        'user_id' => null,
        'embedding' => array_replace(array_fill(0, 192, 0.0), [0 => 0.3, 1 => 0.4, 2 => 0.5]),
    ]);

    Embeddings::fake([
        [array_fill(0, 1536, 0.11)],
    ]);

    Http::fake([
        'http://voice.test/verify' => Http::response([
            'similarity' => 0.91,
            'utterance_embedding' => array_replace(array_fill(0, 192, 0.0), [0 => 0.31, 1 => 0.4, 2 => 0.49]),
        ]),
        'http://voice.test/embed-utterance' => Http::response([
            'embedding' => array_replace(array_fill(0, 768, 0.0), [0 => 0.17, 1 => 0.23, 2 => 0.91]),
            'duration_ms' => 1240,
            'dimensions' => 768,
            'provider' => 'torchaudio',
            'model' => 'hubert-base-ls960',
        ]),
    ]);

    Transcription::fake(['buna eu sunt andy']);
    Embeddings::fake([[[0.11, 0.22, 0.33]]]);
    TrainingInterpretationAgent::fake(['Buna, eu sunt Andy.']);

    $response = $this->post('/api/live-session/turns', [
        'audio' => UploadedFile::fake()->createWithContent('turn.wav', 'romanian-audio'),
        'session_id' => $session->id,
        'language_id' => $romanian->id,
    ], [
        'Accept' => 'application/json',
    ]);

    $response
        ->assertSuccessful()
        ->assertJsonPath('session_language_id', $romanian->id)
        ->assertJsonPath('debug.language_resolution.requested_language_id', $romanian->id)
        ->assertJsonPath('debug.language_resolution.active_session_language_id', $romanian->id)
        ->assertJsonPath('debug.language_resolution.resolved_language_id', $romanian->id)
        ->assertJsonPath('debug.language_resolution.resolved_language_code', 'ro')
        ->assertJsonPath('debug.transcription.requested_language', 'ro')
        ->assertJsonPath('debug.transcription.resolved_language', 'ro');

    Transcription::assertGenerated(fn (TranscriptionPrompt $prompt) => $prompt->language === 'ro');
});

it('uses the active session language for English transcription when no explicit live capture language is provided', function () {
    $english = Language::factory()->english()->create();
    $session = Session::factory()->create([
        'mode' => SessionMode::Conversation,
        'subject' => 'English call',
        'language_id' => $english->id,
    ]);

    VoiceProfile::factory()->active()->create([
        'user_id' => null,
        'embedding' => array_replace(array_fill(0, 192, 0.0), [0 => 0.3, 1 => 0.4, 2 => 0.5]),
    ]);

    Embeddings::fake([
        [array_fill(0, 1536, 0.11)],
    ]);

    Http::fake([
        'http://voice.test/verify' => Http::response([
            'similarity' => 0.91,
            'utterance_embedding' => array_replace(array_fill(0, 192, 0.0), [0 => 0.31, 1 => 0.4, 2 => 0.49]),
        ]),
        'http://voice.test/embed-utterance' => Http::response([
            'embedding' => array_replace(array_fill(0, 768, 0.0), [0 => 0.17, 1 => 0.23, 2 => 0.91]),
            'duration_ms' => 1240,
            'dimensions' => 768,
            'provider' => 'torchaudio',
            'model' => 'hubert-base-ls960',
        ]),
    ]);

    Transcription::fake(['hello i am andy']);
    Embeddings::fake([[[0.11, 0.22, 0.33]]]);
    TrainingInterpretationAgent::fake(['Hello, I am Andy.']);

    $response = $this->post('/api/live-session/turns', [
        'audio' => UploadedFile::fake()->createWithContent('turn.wav', 'english-audio'),
        'session_id' => $session->id,
    ], [
        'Accept' => 'application/json',
    ]);

    $response
        ->assertSuccessful()
        ->assertJsonPath('session_language_id', $english->id)
        ->assertJsonPath('debug.language_resolution.requested_language_id', null)
        ->assertJsonPath('debug.language_resolution.active_session_language_id', $english->id)
        ->assertJsonPath('debug.language_resolution.resolved_language_id', $english->id)
        ->assertJsonPath('debug.language_resolution.resolved_language_code', 'en')
        ->assertJsonPath('debug.transcription.resolved_language', 'en');

    Transcription::assertGenerated(fn (TranscriptionPrompt $prompt) => $prompt->language === 'en');
});

it('falls back to the user default language when the live session has no language and no explicit language is selected', function () {
    $romanian = Language::factory()->romanian()->create();
    $user = User::factory()->create([
        'default_language_id' => $romanian->id,
    ]);
    $session = Session::factory()->create([
        'user_id' => $user->id,
        'mode' => SessionMode::Conversation,
        'subject' => 'Unset language session',
        'language_id' => null,
    ]);

    VoiceProfile::factory()->active()->create([
        'user_id' => $user->id,
        'embedding' => array_replace(array_fill(0, 192, 0.0), [0 => 0.3, 1 => 0.4, 2 => 0.5]),
    ]);

    Http::fake([
        'http://voice.test/verify' => Http::response([
            'similarity' => 0.91,
            'utterance_embedding' => array_replace(array_fill(0, 192, 0.0), [0 => 0.31, 1 => 0.4, 2 => 0.49]),
        ]),
        'http://voice.test/embed-utterance' => Http::response([
            'embedding' => array_replace(array_fill(0, 768, 0.0), [0 => 0.17, 1 => 0.23, 2 => 0.91]),
            'duration_ms' => 1240,
            'dimensions' => 768,
            'provider' => 'torchaudio',
            'model' => 'hubert-base-ls960',
        ]),
    ]);

    Transcription::fake(['buna eu sunt andy']);
    Embeddings::fake([[[0.11, 0.22, 0.33]]]);
    TrainingInterpretationAgent::fake(['Buna, eu sunt Andy.']);

    $response = $this->actingAs($user)->post('/api/live-session/turns', [
        'audio' => UploadedFile::fake()->createWithContent('turn.wav', 'fallback-audio'),
        'session_id' => $session->id,
    ], [
        'Accept' => 'application/json',
    ]);

    $response
        ->assertSuccessful()
        ->assertJsonPath('session_language_id', $romanian->id)
        ->assertJsonPath('debug.language_resolution.requested_language_id', null)
        ->assertJsonPath('debug.language_resolution.active_session_language_id', $romanian->id)
        ->assertJsonPath('debug.language_resolution.resolved_language_id', $romanian->id)
        ->assertJsonPath('debug.language_resolution.resolved_language_code', 'ro');

    Transcription::assertGenerated(fn (TranscriptionPrompt $prompt) => $prompt->language === 'ro');
});

it('returns transcript-only non-user turns without creating training examples in live mode', function () {
    $session = Session::factory()->create([
        'mode' => SessionMode::Conversation,
        'subject' => 'Lobby chat',
    ]);
    $profileEmbedding = array_replace(array_fill(0, 192, 0.0), [0 => 0.3, 1 => 0.4, 2 => 0.5]);
    $speakerUtteranceEmbedding = array_replace(array_fill(0, 192, 0.0), [0 => 0.01, 1 => 0.02, 2 => 0.03]);

    VoiceProfile::factory()->active()->create([
        'user_id' => null,
        'embedding' => $profileEmbedding,
    ]);

    Http::fake([
        'http://voice.test/verify' => Http::response([
            'similarity' => 0.32,
            'utterance_embedding' => $speakerUtteranceEmbedding,
        ]),
    ]);

    Transcription::fake(['hello there']);
    TrainingInterpretationAgent::fake(['should not run']);

    $response = $this->post('/api/live-session/turns', [
        'audio' => UploadedFile::fake()->createWithContent('turn.wav', 'live-other-audio'),
        'session_id' => $session->id,
    ], [
        'Accept' => 'application/json',
    ]);

    $response
        ->assertSuccessful()
        ->assertJsonPath('speaker_type', 'other')
        ->assertJsonPath('raw_transcript', 'hello there')
        ->assertJsonPath('interpreted_text', null)
        ->assertJsonPath('speaker_confidence', 0.32)
        ->assertJsonPath('user_message.speaker_type', 'other')
        ->assertJsonPath('user_message.speaker_confidence', 0.32)
        ->assertJsonMissingPath('assistant_reply')
        ->assertJsonMissingPath('assistant_message');

    expect($response->json('transcript_confidence'))->not->toBeNull();

    expect(Message::query()->sole()->speaker_type?->value)->toBe('other');
    expect(TrainingExample::query()->count())->toBe(0);
});

it('skips interpretation for very short low-confidence live user turns and keeps the raw transcript', function () {
    $language = Language::factory()->english()->create();
    $session = Session::factory()->create([
        'mode' => SessionMode::Conversation,
        'language_id' => $language->id,
    ]);

    $this->mock(AudioTranscriptionService::class, function (MockInterface $mock): void {
        $mock->shouldReceive('transcribe')
            ->once()
            ->andReturn([
                'text' => 'uh',
                'audio_path' => 'training-recordings/live-short.wav',
                'raw_response' => [
                    'provider' => 'openai',
                    'source' => 'audio',
                    'transcript_confidence' => 0.2,
                ],
            ]);
    });

    Storage::disk('local')->put('training-recordings/live-short.wav', 'live-short-audio');

    VoiceProfile::factory()->active()->create([
        'user_id' => null,
        'embedding' => array_replace(array_fill(0, 192, 0.0), [0 => 0.3, 1 => 0.4, 2 => 0.5]),
    ]);

    Embeddings::fake([
        [array_fill(0, 1536, 0.11)],
    ]);

    Http::fake([
        'http://voice.test/verify' => Http::response([
            'similarity' => 0.92,
            'utterance_embedding' => array_replace(array_fill(0, 192, 0.0), [0 => 0.31, 1 => 0.4, 2 => 0.49]),
        ]),
    ]);

    $response = $this->post('/api/live-session/turns', [
        'audio' => UploadedFile::fake()->createWithContent('turn.wav', 'short-live-audio'),
        'session_id' => $session->id,
        'language_id' => $language->id,
    ], [
        'Accept' => 'application/json',
    ]);

    $response
        ->assertSuccessful()
        ->assertJsonPath('speaker_type', 'user')
        ->assertJsonPath('raw_transcript', 'uh')
        ->assertJsonPath('interpreted_text', null)
        ->assertJsonPath('user_message.content', 'uh')
        ->assertJsonPath('user_message.confirmation_type', 'pending')
        ->assertJsonPath('debug.interpretation.reason', 'very_short_transcript')
        ->assertJsonPath('debug.utterance_embedding.reason', 'very_short_transcript');

    TrainingInterpretationAgent::assertNeverPrompted();
});

it('appends live session turns in order without creating assistant messages', function () {
    config()->set('training.interpretation.provider', 'openai');
    config()->set('training.interpretation.model', 'gpt-4.1-mini');

    $session = Session::factory()->create([
        'mode' => SessionMode::Conversation,
        'subject' => 'Live session',
    ]);

    Embeddings::fake([
        [array_replace(array_fill(0, 1536, 0.0), [0 => 0.11, 1 => 0.22, 2 => 0.33])],
        [array_replace(array_fill(0, 1536, 0.0), [0 => 0.11, 1 => 0.22, 2 => 0.33])],
    ]);
    TrainingInterpretationAgent::fake([
        'First interpreted turn',
        'Second interpreted turn',
    ]);

    $this->postJson('/api/live-session/turns', [
        'session_id' => $session->id,
        'typed_message' => 'first turn',
    ])->assertSuccessful();

    $secondResponse = $this->postJson('/api/live-session/turns', [
        'session_id' => $session->id,
        'typed_message' => 'second turn',
    ]);

    $secondResponse
        ->assertSuccessful()
        ->assertJsonPath('session_id', $session->id)
        ->assertJsonPath('user_message.content', 'Second interpreted turn')
        ->assertJsonMissingPath('assistant_reply');

    expect($session->fresh()->messages)->toHaveCount(2);
    expect($session->fresh()->messages->pluck('content')->all())->toBe([
        'First interpreted turn',
        'Second interpreted turn',
    ]);
    expect($session->fresh()->messages->pluck('role')->all())->toBe([
        MessageRole::User,
        MessageRole::User,
    ]);
});

it('requires an active live session before accepting a turn', function () {
    $this->postJson('/api/live-session/turns', [
        'typed_message' => 'hello there',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['session_id']);
});

it('allows correcting a live user turn through the shared correction flow', function () {
    $language = Language::factory()->english()->create();
    $session = Session::factory()->create([
        'mode' => SessionMode::Conversation,
        'subject' => 'Conference hall',
        'language_id' => $language->id,
    ]);
    $profileEmbedding = array_replace(array_fill(0, 192, 0.0), [0 => 0.3, 1 => 0.4, 2 => 0.5]);
    $speakerUtteranceEmbedding = array_replace(array_fill(0, 192, 0.0), [0 => 0.31, 1 => 0.4, 2 => 0.49]);
    $audioContentEmbedding = array_replace(array_fill(0, 768, 0.0), [0 => 0.17, 1 => 0.23, 2 => 0.91]);

    VoiceProfile::factory()->active()->create([
        'user_id' => null,
        'embedding' => $profileEmbedding,
    ]);

    Http::fake([
        'http://voice.test/verify' => Http::response([
            'similarity' => 0.91,
            'utterance_embedding' => $speakerUtteranceEmbedding,
        ]),
        'http://voice.test/embed-utterance' => Http::response([
            'embedding' => $audioContentEmbedding,
            'duration_ms' => 1240,
            'dimensions' => 768,
            'provider' => 'torchaudio',
            'model' => 'hubert-base-ls960',
        ]),
    ]);

    Transcription::fake(['lara con']);
    TrainingInterpretationAgent::fake(['Laracon']);
    Embeddings::fake(function (EmbeddingsPrompt $prompt): array {
        return array_map(
            fn (): array => array_replace(
                array_fill(0, $prompt->dimensions ?? 1536, 0.0),
                [0 => 0.11, 1 => 0.22, 2 => 0.33],
            ),
            $prompt->inputs,
        );
    });

    $liveTurnResponse = $this->post('/api/live-session/turns', [
        'audio' => UploadedFile::fake()->createWithContent('turn.wav', 'live-user-audio'),
        'session_id' => $session->id,
        'language_id' => $language->id,
    ], [
        'Accept' => 'application/json',
    ])->assertSuccessful();

    $messageId = $liveTurnResponse->json('user_message.id');

    $correctionResponse = $this->postJson('/api/training/examples', [
        'message_id' => $messageId,
        'user_correction' => 'Laracon EU',
        'metadata' => [
            'source' => 'live-session-ui',
        ],
    ]);

    $correctionResponse
        ->assertCreated()
        ->assertJsonPath('data.message.id', $messageId)
        ->assertJsonPath('data.message.content', 'Laracon EU')
        ->assertJsonPath('data.message.interpreted_text', 'Laracon')
        ->assertJsonPath('data.message.is_corrected', true)
        ->assertJsonPath('data.training_example.message_id', $messageId)
        ->assertJsonPath('data.training_example.confirmation_type', 'corrected')
        ->assertJsonPath('data.assistant_message', null);

    $message = Message::query()->findOrFail($messageId);
    $trainingExample = TrainingExample::query()->sole();

    expect($message->content)->toBe('Laracon EU');
    expect($message->session_id)->toBe($session->id);
    expect($message->raw_transcript)->toBe('lara con');
    expect($message->interpreted_text)->toBe('Laracon');
    expect($message->is_corrected)->toBeTrue();
    expect($trainingExample->confirmation_type)->toBe(TrainingExampleConfirmationType::Corrected);
    expect($trainingExample->message_id)->toBe($messageId);
    expect($trainingExample->embedding_input)->toContain('User Correction:')
        ->toContain('Laracon EU');
});

it('rejects correcting non-user live turns', function () {
    $profileEmbedding = array_replace(array_fill(0, 192, 0.0), [0 => 0.3, 1 => 0.4, 2 => 0.5]);
    $speakerUtteranceEmbedding = array_replace(array_fill(0, 192, 0.0), [0 => 0.01, 1 => 0.02, 2 => 0.03]);

    VoiceProfile::factory()->active()->create([
        'user_id' => null,
        'embedding' => $profileEmbedding,
    ]);

    Http::fake([
        'http://voice.test/verify' => Http::response([
            'similarity' => 0.32,
            'utterance_embedding' => $speakerUtteranceEmbedding,
        ]),
    ]);

    Transcription::fake(['hello there']);

    $liveTurnResponse = $this->post('/api/live-session/turns', [
        'audio' => UploadedFile::fake()->createWithContent('turn.wav', 'live-other-audio'),
        'session_id' => Session::factory()->create([
            'mode' => SessionMode::Conversation,
            'subject' => 'Crowded room',
        ])->id,
    ], [
        'Accept' => 'application/json',
    ])->assertSuccessful();

    $messageId = $liveTurnResponse->json('user_message.id');

    $this->postJson('/api/training/examples', [
        'message_id' => $messageId,
        'user_correction' => 'Hello there, everyone.',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['message_id']);

    expect(TrainingExample::query()->count())->toBe(0);
});

it('deletes a live session turn without deleting the session', function () {
    $session = Session::factory()->create([
        'mode' => SessionMode::Conversation,
        'subject' => 'Live delete test',
    ]);

    $message = Message::factory()->for($session)->create([
        'role' => MessageRole::User,
        'content' => 'Hello there',
        'raw_transcript' => 'hello there',
        'interpreted_text' => 'Hello there',
    ]);

    $this->deleteJson("/api/training/messages/{$message->id}")
        ->assertSuccessful()
        ->assertJsonPath('data.deleted_message_ids', [$message->id]);

    expect($session->fresh())->not->toBeNull();
    expect($session->fresh()->messages)->toHaveCount(0);
});
