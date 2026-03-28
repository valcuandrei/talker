<?php

namespace App\Services\Training;

use App\Contracts\Embeddings\GeneratesEmbeddings;
use App\Models\TrainingExample;

class GenerateTrainingExampleEmbeddingService
{
    public function __construct(
        private readonly TrainingExampleEmbeddingInputBuilder $embeddingInputBuilder,
        private readonly GeneratesEmbeddings $embeddings,
    ) {}

    public function handle(TrainingExample $trainingExample): TrainingExample
    {
        $embeddingInput = $this->embeddingInputBuilder->build($trainingExample);
        $embedding = $embeddingInput === '' ? null : $this->embeddings->generate($embeddingInput);

        $trainingExample->forceFill([
            'embedding_input' => $embeddingInput !== '' ? $embeddingInput : null,
            'embedding' => $embedding,
        ])->saveQuietly();

        $trainingExample->refresh();
        $trainingExample->load('message.session');

        return $trainingExample;
    }
}
