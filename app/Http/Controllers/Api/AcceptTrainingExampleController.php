<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\MessageRole;
use App\Models\Message;
use App\Services\Training\UpsertTrainingExampleService;
use App\SpeakerType;
use App\TrainingExampleConfirmationType;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class AcceptTrainingExampleController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Message $message, UpsertTrainingExampleService $upsertTrainingExampleService): JsonResponse
    {
        if ($message->role !== MessageRole::User) {
            throw ValidationException::withMessages([
                'message' => ['Only user messages can be accepted as training examples.'],
            ]);
        }

        if ($message->speaker_type !== SpeakerType::User) {
            throw ValidationException::withMessages([
                'message' => ['Only enrolled-user turns can be accepted as training examples.'],
            ]);
        }

        $message->loadMissing('trainingExample');

        $transcriptConfidence = is_array($message->trainingExample?->metadata)
            ? ($message->trainingExample->metadata['transcript_confidence'] ?? null)
            : null;

        $trainingExample = $upsertTrainingExampleService->handle(
            message: $message,
            confirmationType: $message->trainingExample?->confirmation_type === TrainingExampleConfirmationType::Corrected
                ? TrainingExampleConfirmationType::Corrected
                : TrainingExampleConfirmationType::Accepted,
            transcriptConfidence: is_numeric($transcriptConfidence) ? (float) $transcriptConfidence : null,
        );

        return response()->json([
            'data' => [
                'message_id' => $message->id,
                'training_example' => $trainingExample->fresh(),
            ],
        ]);
    }
}
