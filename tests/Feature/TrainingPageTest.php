<?php

use App\Models\User;

test('training page requires authentication', function () {
    $response = $this->get('/training');

    $response->assertRedirect(route('login'));
});

test('authenticated users can view the training page', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get(route('training'));

    $response->assertOk();
});
