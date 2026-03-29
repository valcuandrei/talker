<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Training\TrainingChatRequest;
use App\Services\Training\TrainingConversationService;
use Illuminate\Http\JsonResponse;
use RuntimeException;

class TrainingChatController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(TrainingChatRequest $request, TrainingConversationService $trainingConversationService): JsonResponse
    {
        $payload = $request->conversationPayload();

        try {
            $response = $trainingConversationService->handle(
                audio: $payload['audio'],
                typedMessage: $payload['typed_message'],
                sessionId: $payload['session_id'],
                subject: $payload['subject'],
                languageId: $payload['language_id'],
                contextProfileId: $payload['context_profile_id'],
                userId: $request->user()?->getAuthIdentifier(),
            );
        } catch (RuntimeException $exception) {
            report($exception);

            return response()->json([
                'message' => $exception->getMessage(),
            ], 502);
        }

        return response()->json($response);
    }
}
