<?php

use App\Services\Training\AudioTranscriptionService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Files\LocalAudio;
use Laravel\Ai\Prompts\TranscriptionPrompt;
use Laravel\Ai\Transcription;

it('transcribes audio with the laravel ai sdk and stores the normalized wav file', function () {
    config()->set('ai.providers.openai.key', 'test-key');
    config()->set('training.transcription.provider', 'openai');
    config()->set('training.transcription.model', 'gpt-4o-transcribe');
    config()->set('training.transcription.language', 'en');
    config()->set('training.audio.disk', 'local');
    config()->set('training.audio.directory', 'training-recordings');

    Storage::fake('local');
    Process::fake();

    Transcription::fake(['laravel']);

    $result = app(AudioTranscriptionService::class)->transcribe(
        UploadedFile::fake()->create('sample.webm', 64, 'audio/webm'),
    );

    expect($result['text'])->toBe('laravel');
    expect($result['audio_path'])->toStartWith('training-recordings/');
    expect($result['audio_path'])->toEndWith('.wav');
    expect($result['raw_response'])->toMatchArray([
        'provider' => 'openai',
        'model' => 'gpt-4o-transcribe',
    ]);

    Storage::disk('local')->assertExists($result['audio_path']);

    Transcription::assertGenerated(function (TranscriptionPrompt $prompt) {
        return $prompt->language === 'en'
            && $prompt->model === 'gpt-4o-transcribe';
    });

    Transcription::assertGenerated(function (TranscriptionPrompt $prompt) {
        return $prompt->audio instanceof LocalAudio
            && str_ends_with($prompt->audio->path, '.wav');
    });
});

it('uses an explicit transcription language when provided', function () {
    config()->set('ai.providers.openai.key', 'test-key');
    config()->set('training.transcription.provider', 'openai');
    config()->set('training.transcription.model', 'gpt-4o-transcribe');
    config()->set('training.transcription.language', 'en');
    config()->set('training.audio.disk', 'local');
    config()->set('training.audio.directory', 'training-recordings');

    Storage::fake('local');
    Process::fake();

    Transcription::fake(['buna']);

    $result = app(AudioTranscriptionService::class)->transcribe(
        UploadedFile::fake()->create('sample.webm', 64, 'audio/webm'),
        'ro',
    );

    expect($result['text'])->toBe('buna');
    expect($result['raw_response']['requested_language'])->toBe('ro');
    expect($result['raw_response']['resolved_language'])->toBe('ro');

    Transcription::assertGenerated(function (TranscriptionPrompt $prompt) {
        return $prompt->language === 'ro'
            && $prompt->model === 'gpt-4o-transcribe';
    });
});

it('retries transcription once before succeeding', function () {
    config()->set('ai.providers.openai.key', 'test-key');
    config()->set('training.transcription.provider', 'openai');
    config()->set('training.transcription.model', 'gpt-4o-transcribe');
    config()->set('training.pipeline.transcription_retry_attempts', 2);
    config()->set('training.audio.disk', 'local');
    config()->set('training.audio.directory', 'training-recordings');

    Storage::fake('local');
    Process::fake();

    $attempts = 0;

    Transcription::fake(function () use (&$attempts) {
        $attempts++;

        if ($attempts === 1) {
            throw new RuntimeException('Temporary upstream issue.');
        }

        return 'laravel';
    });

    $result = app(AudioTranscriptionService::class)->transcribe(
        UploadedFile::fake()->create('sample.webm', 64, 'audio/webm'),
    );

    expect($result['text'])->toBe('laravel');
    expect($attempts)->toBe(2);
});

it('returns a clean error when sdk transcription fails', function () {
    config()->set('ai.providers.openai.key', 'test-key');
    config()->set('training.transcription.provider', 'openai');
    config()->set('training.transcription.model', 'gpt-4o-transcribe');
    config()->set('training.audio.disk', 'local');
    config()->set('training.audio.directory', 'training-recordings');

    Storage::fake('local');
    Process::fake();

    Transcription::fake(fn () => throw new RuntimeException('Audio could not be transcribed.'));

    expect(fn () => app(AudioTranscriptionService::class)->transcribe(
        UploadedFile::fake()->create('sample.wav', 64, 'audio/wav'),
    ))->toThrow(RuntimeException::class, 'Transcription failed: Audio could not be transcribed.');
});

it('returns a clean error when audio normalization fails', function () {
    config()->set('ai.providers.openai.key', 'test-key');
    config()->set('training.transcription.provider', 'openai');
    config()->set('training.audio.disk', 'local');
    config()->set('training.audio.directory', 'training-recordings');

    Storage::fake('local');
    Process::fake([
        '*' => Process::result(errorOutput: 'unsupported container', exitCode: 1),
    ]);

    expect(fn () => app(AudioTranscriptionService::class)->transcribe(
        UploadedFile::fake()->create('sample.webm', 64, 'audio/webm'),
    ))->toThrow(RuntimeException::class, 'Audio normalization failed: unsupported container');

    Transcription::assertNothingGenerated();
});
