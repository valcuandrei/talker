<?php

use App\Services\Training\AudioTranscriptionService;

it('returns a typed fallback transcript when no audio is provided', function () {
    $result = app(AudioTranscriptionService::class)->typedFallback('  laracon  ');

    expect($result['text'])->toBe('laracon');
    expect($result['audio_path'])->toBeNull();
    expect($result['raw_response'])->toMatchArray([
        'provider' => 'typed_fallback',
        'source' => 'typed_message',
        'transcript_confidence' => 1.0,
    ]);
});
