<?php

use App\Ai\Agents\TrainingAssistantReplyAgent;
use App\Ai\Agents\TrainingInterpretationAgent;
use App\MessageRole;
use App\Models\Message;
use App\Models\Session;
use App\SessionMode;
use Laravel\Ai\Embeddings;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Prompts\AgentPrompt;

it('creates a training session on the first turn', function () {
    config()->set('training.interpretation.provider', 'openai');
    config()->set('training.interpretation.model', 'gpt-4.1-mini');
    config()->set('training.reply.provider', 'openai');
    config()->set('training.reply.model', 'gpt-4.1-mini');

    Embeddings::fake([[[0.11, 0.22, 0.33]]]);
    TrainingInterpretationAgent::fake(['Let us talk about Laravel']);
    TrainingAssistantReplyAgent::fake(['Sure. What Laravel topic do you want to discuss?']);

    $response = $this->postJson('/api/training/chat', [
        'typed_message' => 'lets talk laravel',
        'subject' => 'Laravel',
    ]);

    $session = Session::query()->first();

    $response
        ->assertSuccessful()
        ->assertJsonPath('session_id', $session?->id)
        ->assertJsonPath('user_message.content', 'Let us talk about Laravel')
        ->assertJsonPath('assistant_message.content', 'Sure. What Laravel topic do you want to discuss?');

    expect($session)->not->toBeNull();
    expect($session?->mode)->toBe(SessionMode::Training);
    expect($session?->subject)->toBe('Laravel');
});

it('uses canonical message content when building history for later turns', function () {
    config()->set('training.interpretation.provider', 'openai');
    config()->set('training.interpretation.model', 'gpt-4.1-mini');
    config()->set('training.reply.provider', 'openai');
    config()->set('training.reply.model', 'gpt-4.1-mini');

    $session = Session::factory()->create([
        'mode' => SessionMode::Training,
        'subject' => 'Laravel',
    ]);

    Message::factory()->for($session)->create([
        'role' => MessageRole::User,
        'content' => 'Laracon EU',
        'raw_transcript' => 'lara con you',
        'interpreted_text' => 'Laracon Europe',
        'is_corrected' => true,
    ]);
    Message::factory()->for($session)->assistant()->create([
        'content' => 'What did you enjoy most?',
    ]);

    Embeddings::fake([[[0.11, 0.22, 0.33]]]);
    TrainingInterpretationAgent::fake(['The hallway track']);
    TrainingAssistantReplyAgent::fake(['That part is often the best.']);

    $this->postJson('/api/training/chat', [
        'session_id' => $session->id,
        'typed_message' => 'the hallway one',
    ])->assertSuccessful();

    TrainingInterpretationAgent::assertPrompted(function (AgentPrompt $prompt) {
        $messages = iterator_to_array($prompt->agent->messages());

        return count($messages) === 2
            && $messages[0] instanceof UserMessage
            && $messages[0]->content === 'Laracon EU'
            && $messages[1] instanceof AssistantMessage
            && $messages[1]->content === 'What did you enjoy most?';
    });

    TrainingAssistantReplyAgent::assertPrompted(function (AgentPrompt $prompt) {
        $messages = iterator_to_array($prompt->agent->messages());

        return count($messages) === 2
            && $messages[0] instanceof UserMessage
            && $messages[0]->content === 'Laracon EU'
            && $messages[1] instanceof AssistantMessage
            && $messages[1]->content === 'What did you enjoy most?';
    });
});
