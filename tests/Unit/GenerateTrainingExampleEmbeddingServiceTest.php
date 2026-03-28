<?php

use App\Contracts\Embeddings\GeneratesEmbeddings;
use App\Models\TrainingExample;
use App\Services\Training\GenerateTrainingExampleEmbeddingService;
use App\Services\Training\TrainingExampleEmbeddingInputBuilder;
use Mockery\MockInterface;

it('stores embedding input and embedding values on the training example', function () {
    $trainingExample = mock(TrainingExample::class, function (MockInterface $mock): void {
        $mock->shouldReceive('forceFill')
            ->once()
            ->with([
                'embedding_input' => "User Correction:\npest-e2e",
                'embedding' => [0.11, 0.22, 0.33],
            ])
            ->andReturnSelf();
        $mock->shouldReceive('saveQuietly')->once()->andReturnTrue();
        $mock->shouldReceive('refresh')->once();
        $mock->shouldReceive('load')->once()->with('message.session');
    });

    $builder = mock(TrainingExampleEmbeddingInputBuilder::class, function (MockInterface $mock) use ($trainingExample): void {
        $mock->shouldReceive('build')
            ->once()
            ->with($trainingExample)
            ->andReturn("User Correction:\npest-e2e");
    });

    $embeddings = mock(GeneratesEmbeddings::class, function (MockInterface $mock): void {
        $mock->shouldReceive('generate')
            ->once()
            ->with("User Correction:\npest-e2e")
            ->andReturn([0.11, 0.22, 0.33]);
    });

    $service = new GenerateTrainingExampleEmbeddingService($builder, $embeddings);

    expect($service->handle($trainingExample))->toBe($trainingExample);
});
