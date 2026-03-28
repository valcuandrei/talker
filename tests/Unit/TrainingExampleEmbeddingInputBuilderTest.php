<?php

use App\Models\Message;
use App\Models\Session;
use App\Models\TrainingExample;
use App\Services\Training\TrainingExampleEmbeddingInputBuilder;

it('builds deterministic embedding input from the corrected training example context', function () {
    $session = new Session([
        'subject' => 'Laravel conferences',
    ]);

    $message = new Message([
        'raw_transcript' => 'lara con europe',
        'interpreted_text' => 'Laracon Europe',
        'content' => 'Laracon EU',
        'is_corrected' => true,
        'metadata' => [
            'context_profile_id' => 7,
            'context_profile_terms' => ['conference', 'europe'],
        ],
    ]);
    $message->setRelation('session', $session);

    $trainingExample = new TrainingExample([
        'notes' => 'Use the accepted short form.',
        'metadata' => [
            'source' => 'manual-training',
        ],
    ]);
    $trainingExample->setRelation('message', $message);

    $embeddingInput = app(TrainingExampleEmbeddingInputBuilder::class)->build($trainingExample);

    expect($embeddingInput)->toBe(implode("\n\n", [
        "Raw Transcript:\nlara con europe",
        "Interpreted Text:\nLaracon Europe",
        "Canonical Meaning:\nLaracon EU",
        "User Correction:\nLaracon EU",
        "Session Subject:\nLaravel conferences",
        "Context Profile Terms:\nconference, europe",
        "Context Profile ID:\n7",
        "Training Notes:\nUse the accepted short form.",
    ]));
});
