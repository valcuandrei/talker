<?php

use App\Models\Language;
use App\Models\Message;
use App\Models\Session;
use App\Models\User;
use App\SessionMode;
use Inertia\Testing\AssertableInertia as Assert;

test('legacy live session route redirects to live sessions index', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('live-session'))
        ->assertRedirect(route('live-sessions.index'));
});

test('authenticated users can view a live session chat page for their session', function () {
    $english = Language::factory()->english()->create();
    $user = User::factory()->create([
        'default_language_id' => $english->id,
    ]);
    $user->languages()->sync([$english->id]);

    $session = Session::factory()->for($user)->create([
        'mode' => SessionMode::Conversation,
        'language_id' => $english->id,
        'subject' => 'Doctor appointment',
    ]);
    $secondSession = Session::factory()->for($user)->create([
        'mode' => SessionMode::Conversation,
        'language_id' => $english->id,
        'subject' => 'Family dinner',
    ]);

    Message::factory()->for($session)->create([
        'content' => 'Buna',
        'raw_transcript' => 'buna',
        'interpreted_text' => 'Buna',
    ]);

    $this->actingAs($user)
        ->get(route('live-sessions.chat', $session))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('LiveSessions/Chat')
            ->where('defaultLanguageId', $english->id)
            ->where('session.id', $session->id)
            ->where('session.subject', 'Doctor appointment')
            ->has('session.turns', 1)
            ->has('sessions', 2)
            ->where('sessions.0.id', $secondSession->id),
        );
});

test('live session chat page loads for direct navigation and refresh', function () {
    $user = User::factory()->create();
    $session = Session::factory()->for($user)->create([
        'mode' => SessionMode::Conversation,
        'subject' => 'Refresh test',
    ]);

    $this->actingAs($user)
        ->get(route('live-sessions.chat', $session))
        ->assertOk();

    $this->actingAs($user)
        ->get(route('live-sessions.chat', $session))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('LiveSessions/Chat')
            ->where('session.id', $session->id),
        );
});
