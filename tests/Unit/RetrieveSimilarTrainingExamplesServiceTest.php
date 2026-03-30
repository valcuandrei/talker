<?php

use App\Contracts\Embeddings\GeneratesEmbeddings;
use App\Models\Message;
use App\Models\TrainingExample;
use App\Services\Training\RetrieveSimilarTrainingExamplesService;
use App\TrainingExampleConfirmationType;
use Illuminate\Database\Eloquent\Collection;

it('ranks trusted training examples by similarity without needing database vector search', function () {
    $service = new class(mock(GeneratesEmbeddings::class)) extends RetrieveSimilarTrainingExamplesService
    {
        /**
         * @param  Collection<int, TrainingExample>  $trainingExamples
         * @param  array<int, float>  $queryEmbedding
         * @return Collection<int, TrainingExample>
         */
        public function rank(Collection $trainingExamples, array $queryEmbedding, int $limit, float $minSimilarity): Collection
        {
            return $this->rankMatches($trainingExamples, $queryEmbedding, $limit, $minSimilarity);
        }
    };

    $closest = new TrainingExample([
        'confirmation_type' => TrainingExampleConfirmationType::Accepted,
        'embedding' => [1.0, 0.0, 0.0],
    ]);
    $closest->setRelation('message', new Message(['content' => 'pest-e2e', 'is_corrected' => true]));

    $secondary = new TrainingExample([
        'confirmation_type' => TrainingExampleConfirmationType::Corrected,
        'embedding' => [0.8, 0.2, 0.0],
    ]);
    $secondary->setRelation('message', new Message(['content' => 'laravel pint', 'is_corrected' => true]));

    $irrelevant = new TrainingExample([
        'confirmation_type' => TrainingExampleConfirmationType::Accepted,
        'embedding' => [0.0, 1.0, 0.0],
    ]);
    $irrelevant->setRelation('message', new Message(['content' => 'docker compose', 'is_corrected' => true]));

    $results = $service->rank(
        new Collection([$closest, $secondary, $irrelevant]),
        [1.0, 0.0, 0.0],
        2,
        0.5,
    );

    expect($results)->toHaveCount(2);
    expect($results->pluck('message.content')->all())->toBe(['pest-e2e', 'laravel pint']);
    expect($results->first()->distance)->toBe(0.0);
    expect($results->last()->distance)->toBeGreaterThan(0.0)->toBeLessThan(0.1);
    expect($results->first()->getAttribute('text_similarity'))->toBe(1.0);
    expect($results->last()->getAttribute('text_similarity'))->toBeFloat();
});
