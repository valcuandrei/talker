<?php

use App\Models\Session;
use App\SessionMode;

it('creates a training chat session with an optional subject', function () {
    $response = $this->postJson('/api/training/sessions', [
        'subject' => 'Laravel conferences',
    ]);

    $response
        ->assertCreated()
        ->assertJsonPath('data.subject', 'Laravel conferences')
        ->assertJsonPath('data.mode', 'training');

    $session = Session::query()->first();

    expect($session)->not->toBeNull();
    expect($session?->subject)->toBe('Laravel conferences');
    expect($session?->mode)->toBe(SessionMode::Training);
});

it('validates the training session payload', function () {
    $response = $this->postJson('/api/training/sessions', [
        'subject' => str_repeat('a', 256),
    ]);

    $response
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['subject']);
});
