<?php

use App\Models\Language;
use App\Models\Message;
use App\Models\Session;
use App\Models\User;
use App\SessionMode;
use Inertia\Testing\AssertableInertia as Assert;

it('creates a new live session with a subject and language', function () {
    $language = Language::factory()->english()->create();
    $user = User::factory()->create([
        'default_language_id' => $language->id,
    ]);

    $response = $this->actingAs($user)->postJson('/api/live-sessions', [
        'subject' => 'Weekly standup',
        'language_id' => $language->id,
    ]);

    $response
        ->assertCreated()
        ->assertJsonPath('data.subject', 'Weekly standup')
        ->assertJsonPath('data.language_id', $language->id)
        ->assertJsonPath('data.turns_count', 0)
        ->assertJsonPath('data.turns', []);

    $session = Session::query()->sole();

    expect($session->mode)->toBe(SessionMode::Conversation);
    expect($session->subject)->toBe('Weekly standup');
    expect($session->language_id)->toBe($language->id);
});

it('shows live sessions for resume on the live session index page', function () {
    $language = Language::factory()->english()->create();
    $user = User::factory()->create([
        'default_language_id' => $language->id,
    ]);
    $user->languages()->sync([$language->id]);

    $session = Session::factory()->create([
        'user_id' => $user->id,
        'mode' => SessionMode::Conversation,
        'subject' => 'Doctor appointment',
        'language_id' => $language->id,
    ]);
    Message::factory()->for($session)->create([
        'content' => 'hello doctor',
        'raw_transcript' => 'hello doctor',
    ]);

    $this->actingAs($user)
        ->get(route('live-sessions.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('LiveSessions/Index')
            ->has('sessions', 1)
            ->where('sessions.0.id', $session->id)
            ->where('sessions.0.subject', 'Doctor appointment')
            ->where('sessions.0.turns_count', 1)
            ->where('sessions.0.language_id', $language->id)
            ->where('sessions.0.language.code', 'en'),
        );
});

it('loads an existing live session timeline for resume', function () {
    $language = Language::factory()->english()->create();
    $session = Session::factory()->create([
        'mode' => SessionMode::Conversation,
        'subject' => 'Family dinner',
        'language_id' => $language->id,
    ]);

    Message::factory()->for($session)->create([
        'content' => 'I am here',
        'raw_transcript' => 'i am here',
        'interpreted_text' => 'I am here',
    ]);
    Message::factory()->for($session)->create([
        'content' => 'How are you?',
        'raw_transcript' => 'how are you',
        'interpreted_text' => null,
    ]);

    $this->getJson("/api/live-sessions/{$session->id}")
        ->assertSuccessful()
        ->assertJsonPath('data.id', $session->id)
        ->assertJsonPath('data.subject', 'Family dinner')
        ->assertJsonPath('data.turns_count', 2)
        ->assertJsonPath('data.turns.0.content', 'I am here')
        ->assertJsonPath('data.turns.1.content', 'How are you?');
});

it('updates a live session subject and language', function () {
    $english = Language::factory()->english()->create();
    $romanian = Language::factory()->romanian()->create();
    $user = User::factory()->create([
        'default_language_id' => $english->id,
    ]);
    $user->languages()->sync([$english->id, $romanian->id]);

    $session = Session::factory()->for($user)->create([
        'mode' => SessionMode::Conversation,
        'subject' => 'Before update',
        'language_id' => $english->id,
    ]);

    $this->actingAs($user)
        ->patchJson("/api/live-sessions/{$session->id}", [
            'subject' => 'After update',
            'language_id' => $romanian->id,
        ])
        ->assertSuccessful()
        ->assertJsonPath('data.id', $session->id)
        ->assertJsonPath('data.subject', 'After update')
        ->assertJsonPath('data.language_id', $romanian->id)
        ->assertJsonPath('data.language.code', 'ro');
});

it('deletes a live session', function () {
    $user = User::factory()->create();
    $session = Session::factory()->for($user)->create([
        'mode' => SessionMode::Conversation,
    ]);

    $this->actingAs($user)
        ->deleteJson("/api/live-sessions/{$session->id}")
        ->assertSuccessful()
        ->assertJsonPath('data.deleted_session_id', $session->id);

    expect(Session::query()->find($session->id))->toBeNull();
});
