<?php

namespace App\Services\Training;

use App\Models\Message;
use App\Models\TrainingExample;
use App\SpeakerType;
use App\TrainingExampleConfirmationType;
use InvalidArgumentException;

class UpsertTrainingExampleService
{
    public function __construct(
        private readonly GenerateTrainingExampleEmbeddingService $generateTrainingExampleEmbeddingService,
    ) {}

    public function handle(
        Message $message,
        TrainingExampleConfirmationType $confirmationType,
        ?float $transcriptConfidence = null,
        ?string $notes = null,
        ?array $metadata = null,
    ): TrainingExample {
        if ($message->speaker_type !== SpeakerType::User) {
            throw new InvalidArgumentException('Only user-speaker turns can be saved as training examples.');
        }

        $existingTrainingExample = $message->trainingExample()->first();
        $existingMetadata = is_array($existingTrainingExample?->metadata) ? $existingTrainingExample->metadata : [];
        $mergedMetadata = [
            ...$existingMetadata,
            ...($metadata ?? []),
        ];

        if ($transcriptConfidence !== null || array_key_exists('transcript_confidence', $mergedMetadata)) {
            $mergedMetadata['transcript_confidence'] = $transcriptConfidence ?? $mergedMetadata['transcript_confidence'];
        }

        $trainingExample = $message->trainingExample()->updateOrCreate(
            [],
            [
                'language_id' => $message->language_id,
                'notes' => $notes ?? $existingTrainingExample?->notes,
                'metadata' => $this->normalizeMetadata($mergedMetadata),
                'confirmation_type' => $confirmationType,
            ],
        );

        $trainingExample = $this->generateTrainingExampleEmbeddingService->handle($trainingExample);

        $message->setRelation('trainingExample', $trainingExample);

        return $trainingExample;
    }

    private function normalizeMetadata(array $metadata): ?array
    {
        $normalizedMetadata = collect($metadata)
            ->reject(function (mixed $value): bool {
                return $value === null || $value === '';
            })
            ->all();

        return $normalizedMetadata !== [] ? $normalizedMetadata : null;
    }
}
