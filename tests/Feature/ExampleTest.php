<?php

use App\Models\Language;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('home redirects guests to the login page', function () {
    $this->get(route('home'))->assertRedirect(route('login'));
});

test('home redirects authenticated users to the live session page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('home'))
        ->assertRedirect(route('live-sessions.index'));
});

test('authenticated users can view the live session index page', function () {
    $english = Language::factory()->english()->create();
    $user = User::factory()->create([
        'default_language_id' => $english->id,
    ]);
    $user->languages()->sync([$english->id]);

    $this->actingAs($user)
        ->get(route('live-sessions.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('LiveSessions/Index')
            ->where('defaultLanguageId', $english->id)
            ->has('languages', 1)
            ->has('sessions', 0)
            ->where('languages.0.id', $english->id)
            ->where('languages.0.code', 'en'),
        );
});
