<?php

use App\Models\TrainingExample;
use App\TrainingExampleConfirmationType;

it('casts confirmation_type to the training example confirmation enum', function () {
    $trainingExample = new TrainingExample([
        'confirmation_type' => TrainingExampleConfirmationType::Accepted->value,
    ]);

    expect($trainingExample->confirmation_type)->toBe(TrainingExampleConfirmationType::Accepted);
});
