<?php

use App\Models\Message;
use App\Models\TrainingExample;
use App\Services\Training\RetrieveSimilarTrainingExamplesService;
use App\SpeakerType;
use App\TrainingExampleConfirmationType;
use Laravel\Ai\Embeddings;
use Laravel\Ai\Prompts\EmbeddingsPrompt;

it('returns only accepted and corrected training examples for retrieval memory', function () {
    config()->set('training.embeddings.min_similarity', 0.5);

    $matchingEmbedding = array_replace(array_fill(0, 1536, 0.0), [0 => 1.0]);
    $secondaryEmbedding = array_replace(array_fill(0, 1536, 0.0), [0 => 0.8, 1 => 0.2]);

    $matchingMessage = Message::factory()->create([
        'content' => 'pest-e2e',
    ]);
    $matchingExample = TrainingExample::factory()->for($matchingMessage, 'message')->create([
        'confirmation_type' => TrainingExampleConfirmationType::Accepted,
        'embedding_input' => 'User Correction: pest-e2e',
        'embedding' => $matchingEmbedding,
    ]);

    $secondaryMessage = Message::factory()->corrected()->create([
        'content' => 'laravel pint',
    ]);
    $secondaryExample = TrainingExample::factory()->for($secondaryMessage, 'message')->create([
        'confirmation_type' => TrainingExampleConfirmationType::Corrected,
        'embedding_input' => 'User Correction: laravel pint',
        'embedding' => $secondaryEmbedding,
    ]);

    $pendingMessage = Message::factory()->create([
        'content' => 'pest two e two',
    ]);
    $pendingExample = TrainingExample::factory()->for($pendingMessage, 'message')->create([
        'confirmation_type' => TrainingExampleConfirmationType::Pending,
        'embedding_input' => 'User Correction: pest two e two',
        'embedding' => $matchingEmbedding,
    ]);

    $otherSpeakerMessage = Message::factory()->create([
        'content' => 'pest plugin',
        'speaker_type' => SpeakerType::Other,
    ]);
    $otherSpeakerExample = TrainingExample::factory()->for($otherSpeakerMessage, 'message')->create([
        'confirmation_type' => TrainingExampleConfirmationType::Accepted,
        'embedding_input' => 'User Correction: pest plugin',
        'embedding' => $matchingEmbedding,
    ]);

    Embeddings::fake(function (EmbeddingsPrompt $prompt): array {
        return array_map(
            fn (): array => array_replace(array_fill(0, $prompt->dimensions ?? 1536, 0.0), [0 => 1.0]),
            $prompt->inputs,
        );
    });

    $results = app(RetrieveSimilarTrainingExamplesService::class)->search('pest end-to-end package');

    expect($results)->toHaveCount(2);
    expect($results->modelKeys())->toBe([$matchingExample->id, $secondaryExample->id]);
    expect($results->first()->message->content)->toBe('pest-e2e');
    expect($results->pluck('confirmation_type')->all())->toBe([
        TrainingExampleConfirmationType::Accepted,
        TrainingExampleConfirmationType::Corrected,
    ]);
    expect($results->modelKeys())->not->toContain($pendingExample->id);
    expect($results->modelKeys())->not->toContain($otherSpeakerExample->id);

    Embeddings::assertGenerated(fn ($prompt) => $prompt->contains('pest end-to-end package') && $prompt->dimensions === 1536);
});
