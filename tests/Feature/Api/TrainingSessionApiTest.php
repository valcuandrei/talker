<?php

use App\Models\Language;
use App\Models\Session;
use App\Models\User;
use App\SessionMode;

it('creates a training chat session with an optional subject and the user default language', function () {
    $language = Language::factory()->english()->create();
    $user = User::factory()->create([
        'default_language_id' => $language->id,
    ]);
    $user->languages()->attach($language);

    $this->actingAs($user);

    $response = $this->postJson('/api/training/sessions', [
        'subject' => 'Laravel conferences',
    ]);

    $response
        ->assertCreated()
        ->assertJsonPath('data.subject', 'Laravel conferences')
        ->assertJsonPath('data.language_id', $language->id)
        ->assertJsonPath('data.mode', 'training');

    $session = Session::query()->first();

    expect($session)->not->toBeNull();
    expect($session?->subject)->toBe('Laravel conferences');
    expect($session?->language_id)->toBe($language->id);
    expect($session?->mode)->toBe(SessionMode::Training);
});

it('validates the training session payload', function () {
    Language::factory()->english()->create();

    $response = $this->postJson('/api/training/sessions', [
        'subject' => str_repeat('a', 256),
        'language_id' => 999999,
    ]);

    $response
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['subject', 'language_id']);
});
