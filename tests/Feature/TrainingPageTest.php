<?php

use App\Models\Language;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('training page requires authentication', function () {
    $response = $this->get('/training');

    $response->assertRedirect(route('login'));
});

test('authenticated users can view the training page', function () {
    $english = Language::factory()->english()->create();
    $user = User::factory()->create();
    $user->languages()->sync([$english->id]);

    $response = $this->actingAs($user)->get(route('training'));

    $response
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Training/Index')
            ->has('languages', 1)
            ->has('sessions')
            ->where('defaultLanguageId', $user->default_language_id),
        );
});
