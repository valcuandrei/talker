<?php

use App\Models\Language;
use App\Models\Message;
use App\Models\TrainingExample;
use App\Services\Training\RetrieveSimilarTrainingExamplesService;
use App\SpeakerType;
use App\TrainingExampleConfirmationType;
use Laravel\Ai\Embeddings;
use Laravel\Ai\Prompts\EmbeddingsPrompt;

it('returns only accepted and corrected training examples for retrieval memory', function () {
    config()->set('training.embeddings.min_similarity', 0.5);
    $english = Language::factory()->english()->create();
    $romanian = Language::factory()->romanian()->create();

    $matchingEmbedding = array_replace(array_fill(0, 1536, 0.0), [0 => 1.0]);
    $secondaryEmbedding = array_replace(array_fill(0, 1536, 0.0), [0 => 0.8, 1 => 0.2]);

    $matchingMessage = Message::factory()->create([
        'content' => 'pest-e2e',
        'language_id' => $english->id,
    ]);
    $matchingExample = TrainingExample::factory()->for($matchingMessage, 'message')->create([
        'language_id' => $english->id,
        'confirmation_type' => TrainingExampleConfirmationType::Accepted,
        'embedding_input' => 'User Correction: pest-e2e',
        'embedding' => $matchingEmbedding,
    ]);

    $secondaryMessage = Message::factory()->corrected()->create([
        'content' => 'laravel pint',
        'language_id' => $english->id,
    ]);
    $secondaryExample = TrainingExample::factory()->for($secondaryMessage, 'message')->create([
        'language_id' => $english->id,
        'confirmation_type' => TrainingExampleConfirmationType::Corrected,
        'embedding_input' => 'User Correction: laravel pint',
        'embedding' => $secondaryEmbedding,
    ]);

    $pendingMessage = Message::factory()->create([
        'content' => 'pest two e two',
        'language_id' => $english->id,
    ]);
    $pendingExample = TrainingExample::factory()->for($pendingMessage, 'message')->create([
        'language_id' => $english->id,
        'confirmation_type' => TrainingExampleConfirmationType::Pending,
        'embedding_input' => 'User Correction: pest two e two',
        'embedding' => $matchingEmbedding,
    ]);

    $otherSpeakerMessage = Message::factory()->create([
        'content' => 'pest plugin',
        'language_id' => $english->id,
        'speaker_type' => SpeakerType::Other,
    ]);
    $otherSpeakerExample = TrainingExample::factory()->for($otherSpeakerMessage, 'message')->create([
        'language_id' => $english->id,
        'confirmation_type' => TrainingExampleConfirmationType::Accepted,
        'embedding_input' => 'User Correction: pest plugin',
        'embedding' => $matchingEmbedding,
    ]);

    $romanianMessage = Message::factory()->create([
        'content' => 'pachet pest',
        'language_id' => $romanian->id,
    ]);
    $romanianExample = TrainingExample::factory()->for($romanianMessage, 'message')->create([
        'language_id' => $romanian->id,
        'confirmation_type' => TrainingExampleConfirmationType::Accepted,
        'embedding_input' => 'User Correction: pachet pest',
        'embedding' => $matchingEmbedding,
    ]);

    Embeddings::fake(function (EmbeddingsPrompt $prompt): array {
        return array_map(
            fn (): array => array_replace(array_fill(0, $prompt->dimensions ?? 1536, 0.0), [0 => 1.0]),
            $prompt->inputs,
        );
    });

    $results = app(RetrieveSimilarTrainingExamplesService::class)->search('pest end-to-end package', languageId: $english->id);

    expect($results)->toHaveCount(2);
    expect($results->modelKeys())->toBe([$matchingExample->id, $secondaryExample->id]);
    expect($results->first()->message->content)->toBe('pest-e2e');
    expect($results->pluck('confirmation_type')->all())->toBe([
        TrainingExampleConfirmationType::Accepted,
        TrainingExampleConfirmationType::Corrected,
    ]);
    expect($results->modelKeys())->not->toContain($pendingExample->id);
    expect($results->modelKeys())->not->toContain($otherSpeakerExample->id);
    expect($results->modelKeys())->not->toContain($romanianExample->id);

    Embeddings::assertGenerated(fn ($prompt) => $prompt->contains('pest end-to-end package') && $prompt->dimensions === 1536);
});
