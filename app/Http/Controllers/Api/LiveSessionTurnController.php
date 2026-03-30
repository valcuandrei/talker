<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LiveSession\StoreLiveSessionTurnRequest;
use App\Services\LiveSessionConversationService;
use Illuminate\Http\JsonResponse;
use RuntimeException;

class LiveSessionTurnController extends Controller
{
    public function __invoke(StoreLiveSessionTurnRequest $request, LiveSessionConversationService $liveSessionConversationService): JsonResponse
    {
        $payload = $request->conversationPayload();

        try {
            $response = $liveSessionConversationService->handle(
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
