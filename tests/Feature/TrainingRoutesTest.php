<?php

use App\Models\Language;
use App\Models\Session;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('enrollment page requires authentication', function () {
    $this->get(route('enrollment'))->assertRedirect(route('login'));
});

test('authenticated users can view the enrollment page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('enrollment'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Enrollment/Index')
            ->has('voiceEnrollment')
            ->where('voiceEnrollment.active_profile', null)
            ->where('voiceEnrollment.draft_profile', null),
        );
});

test('authenticated users can view a training chat page for their session', function () {
    $english = Language::factory()->english()->create();
    $user = User::factory()->create([
        'default_language_id' => $english->id,
    ]);
    $user->languages()->sync([$english->id]);
    $session = Session::factory()->for($user)->create([
        'language_id' => $english->id,
        'subject' => 'Laravel chat',
    ]);

    $this->actingAs($user)
        ->get(route('training.chat', $session))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Training/Chat')
            ->where('defaultLanguageId', $english->id)
            ->where('session.id', $session->id)
            ->where('session.subject', 'Laravel chat')
            ->where('session.language_id', $english->id),
        );
});
