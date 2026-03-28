<?php

use App\MessageRole;
use App\Models\Message;
use App\Models\Session;
use App\SessionMode;

it('casts enum and speech aware fields on messages and sessions', function () {
    $message = new Message([
        'role' => MessageRole::User,
        'content' => 'Laracon EU',
        'is_corrected' => 1,
        'metadata' => ['source' => 'test'],
    ]);
    $session = new Session([
        'mode' => SessionMode::Training,
    ]);

    expect($message->role)->toBe(MessageRole::User);
    expect($message->is_corrected)->toBeTrue();
    expect($message->metadata)->toBe(['source' => 'test']);
    expect($session->mode)->toBe(SessionMode::Training);
});
