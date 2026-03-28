<?php

use App\Ai\Agents\TrainingAssistantReplyAgent;
use App\MessageRole;
use App\Models\Message;
use App\Models\TrainingExample;
use App\TrainingExampleConfirmationType;
use Laravel\Ai\Embeddings;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Prompts\EmbeddingsPrompt;

it('stores a correction against an existing user message', function () {
    $previousUserMessage = Message::factory()->create([
        'role' => MessageRole::User,
        'content' => 'Laravel conferences',
    ]);
    Message::factory()->assistant()->for($previousUserMessage->session)->repliesTo($previousUserMessage)->create([
        'content' => 'Which one are you thinking about?',
    ]);

    $message = Message::factory()->for($previousUserMessage->session)->create([
        'role' => MessageRole::User,
        'content' => 'Pest E two E',
        'raw_transcript' => 'pest e two e',
        'interpreted_text' => 'Pest E two E',
        'audio_path' => 'training-recordings/example.webm',
        'is_corrected' => false,
    ]);
    $assistantMessage = Message::factory()->assistant()->for($message->session)->repliesTo($message)->create([
        'content' => 'That package sounds familiar.',
    ]);
    $existingTrainingExample = TrainingExample::factory()->for($message, 'message')->create([
        'confirmation_type' => TrainingExampleConfirmationType::Pending,
        'metadata' => [
            'source' => 'auto-training',
            'transcript_confidence' => 0.41,
        ],
    ]);

    TrainingAssistantReplyAgent::fake(['That package sounds familiar. Are you using it for browser tests?']);
    Embeddings::fake(function (EmbeddingsPrompt $prompt): array {
        return array_map(
            fn (): array => array_replace(
                array_fill(0, $prompt->dimensions ?? 1536, 0.0),
                [0 => 0.11, 1 => 0.22, 2 => 0.33],
            ),
            $prompt->inputs,
        );
    });

    $response = $this->postJson('/api/training/examples', [
        'message_id' => $message->id,
        'user_correction' => 'pest-e2e',
        'notes' => 'Important package spelling',
        'metadata' => [
            'source' => 'manual-training',
        ],
    ]);

    $response
        ->assertCreated()
        ->assertJsonPath('data.message.id', $message->id)
        ->assertJsonPath('data.message.content', 'pest-e2e')
        ->assertJsonPath('data.message.interpreted_text', 'Pest E two E')
        ->assertJsonPath('data.message.is_corrected', true)
        ->assertJsonPath('data.training_example.message_id', $message->id)
        ->assertJsonPath('data.training_example.notes', 'Important package spelling')
        ->assertJsonPath('data.training_example.confirmation_type', 'corrected')
        ->assertJsonPath('data.assistant_message.id', $assistantMessage->id)
        ->assertJsonPath('data.assistant_message.content', 'That package sounds familiar. Are you using it for browser tests?')
        ->assertJsonPath('data.training_example.metadata.source', 'manual-training')
        ->assertJsonPath('data.training_example.metadata.transcript_confidence', 0.41);

    $trainingExample = TrainingExample::query()->first();
    $correctedMessage = $message->fresh();

    expect($trainingExample)->not->toBeNull();
    expect($correctedMessage)->not->toBeNull();

    $this->assertModelExists($trainingExample);
    $this->assertModelExists($correctedMessage);

    expect($correctedMessage?->content)->toBe('pest-e2e');
    expect($correctedMessage?->interpreted_text)->toBe('Pest E two E');
    expect($correctedMessage?->audio_path)->toBe('training-recordings/example.webm');
    expect($correctedMessage?->is_corrected)->toBeTrue();
    expect($assistantMessage->fresh()?->content)->toBe('That package sounds familiar. Are you using it for browser tests?');
    expect($trainingExample?->id)->toBe($existingTrainingExample->id);
    expect($trainingExample?->message_id)->toBe($message->id);
    expect($trainingExample?->confirmation_type)->toBe(TrainingExampleConfirmationType::Corrected);
    expect($trainingExample?->notes)->toBe('Important package spelling');
    expect($trainingExample?->embedding_input)->toContain('Raw Transcript:')
        ->toContain('pest e two e')
        ->toContain('Interpreted Text:')
        ->toContain('Pest E two E')
        ->toContain('Canonical Meaning:')
        ->toContain('User Correction:')
        ->toContain('pest-e2e');
    expect($trainingExample?->embedding)->toHaveCount(1536);
    expect($trainingExample?->embedding[0])->toBe(0.11);
    expect($trainingExample?->embedding[1])->toBe(0.22);
    expect($trainingExample?->embedding[2])->toBe(0.33);
    expect($trainingExample->metadata)->toBe([
        'source' => 'manual-training',
        'transcript_confidence' => 0.41,
    ]);

    TrainingAssistantReplyAgent::assertPrompted(function (AgentPrompt $prompt) {
        $messages = iterator_to_array($prompt->agent->messages());

        return $prompt->prompt === 'pest-e2e'
            && count($messages) === 2
            && $messages[0] instanceof UserMessage
            && $messages[0]->content === 'Laravel conferences'
            && $messages[1] instanceof AssistantMessage
            && $messages[1]->content === 'Which one are you thinking about?';
    });

    Embeddings::assertGenerated(fn ($prompt) => $prompt->contains('pest-e2e') && $prompt->dimensions === 1536);
});

it('validates the training example payload', function () {
    $response = $this->postJson('/api/training/examples', [
        'message_id' => null,
        'user_correction' => null,
        'notes' => ['invalid'],
        'metadata' => 'invalid',
    ]);

    $response
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'message_id',
            'user_correction',
            'notes',
            'metadata',
        ]);
});

it('marks a pending training example as accepted', function () {
    $message = Message::factory()->create([
        'role' => MessageRole::User,
        'content' => 'Laracon',
        'raw_transcript' => 'lara con',
        'interpreted_text' => 'Laracon',
    ]);

    $trainingExample = TrainingExample::factory()->for($message, 'message')->create([
        'confirmation_type' => TrainingExampleConfirmationType::Pending,
        'metadata' => [
            'transcript_confidence' => 0.42,
        ],
    ]);

    Embeddings::fake(function (EmbeddingsPrompt $prompt): array {
        return array_map(
            fn (): array => array_replace(
                array_fill(0, $prompt->dimensions ?? 1536, 0.0),
                [0 => 0.11, 1 => 0.22, 2 => 0.33],
            ),
            $prompt->inputs,
        );
    });

    $response = $this->patchJson("/api/training/messages/{$message->id}/accept");

    $response
        ->assertSuccessful()
        ->assertJsonPath('data.message_id', $message->id)
        ->assertJsonPath('data.training_example.confirmation_type', 'accepted');

    expect($trainingExample->fresh()?->confirmation_type)->toBe(TrainingExampleConfirmationType::Accepted);
    expect($trainingExample->fresh()?->metadata)->toBe([
        'transcript_confidence' => 0.42,
    ]);
});
