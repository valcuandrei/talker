<?php

use App\Ai\Agents\TrainingAssistantReplyAgent;
use App\MessageRole;
use App\Models\Message;
use App\Models\TrainingExample;
use Laravel\Ai\Embeddings;

it('creates only one curated training example per message', function () {
    $message = Message::factory()->create([
        'role' => MessageRole::User,
        'content' => 'Laracon',
        'interpreted_text' => 'Laracon',
    ]);
    $assistantMessage = Message::factory()->assistant()->for($message->session)->repliesTo($message)->create([
        'content' => 'Which Laracon do you mean?',
    ]);

    TrainingAssistantReplyAgent::fake([
        'Tell me more about Laracon EU.',
        'Tell me more about Laracon Europe.',
    ]);
    Embeddings::fake([
        [array_fill(0, 1536, 0.11)],
        [array_fill(0, 1536, 0.22)],
    ]);

    $this->postJson('/api/training/examples', [
        'message_id' => $message->id,
        'user_correction' => 'Laracon EU',
        'notes' => 'Use the corrected conference name',
    ])->assertCreated();

    $this->postJson('/api/training/examples', [
        'message_id' => $message->id,
        'user_correction' => 'Laracon Europe',
        'notes' => 'Most precise version',
    ])->assertSuccessful();

    expect(TrainingExample::query()->count())->toBe(1);
    expect($message->fresh()->content)->toBe('Laracon Europe');
    expect($message->fresh()->trainingExample?->notes)->toBe('Most precise version');
    expect($assistantMessage->fresh()?->content)->toBe('Tell me more about Laracon Europe.');
});
