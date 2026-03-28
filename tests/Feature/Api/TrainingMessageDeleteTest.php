<?php

use App\MessageRole;
use App\Models\Message;
use App\Models\TrainingExample;

it('deletes a persisted training turn and its paired assistant message', function () {
    $userMessage = Message::factory()->create([
        'role' => MessageRole::User,
        'content' => 'Laracon EU',
    ]);
    $assistantMessage = Message::factory()->assistant()->for($userMessage->session)->repliesTo($userMessage)->create([
        'content' => 'What do you like about it?',
    ]);
    $trainingExample = TrainingExample::factory()->for($userMessage, 'message')->create();

    $response = $this->deleteJson("/api/training/messages/{$userMessage->id}");

    $response
        ->assertSuccessful()
        ->assertJsonPath('data.deleted_message_ids.0', $assistantMessage->id)
        ->assertJsonPath('data.deleted_message_ids.1', $userMessage->id);

    $this->assertModelMissing($userMessage);
    $this->assertModelMissing($assistantMessage);
    $this->assertModelMissing($trainingExample);
});
