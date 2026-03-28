<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Training\StoreTrainingSessionRequest;
use App\Services\Training\TrainingSessionData;
use Illuminate\Http\JsonResponse;

class UpdateTrainingSessionController extends Controller
{
    public function __invoke(StoreTrainingSessionRequest $request, int $session, TrainingSessionData $trainingSessionData): JsonResponse
    {
        $trainingSession = $trainingSessionData->findVisibleSession($session, $request->user());

        $trainingSession->forceFill([
            'subject' => $request->validated('subject'),
        ])->save();

        return response()->json([
            'data' => $trainingSessionData->detail(
                $trainingSession->fresh(['messages.assistantReply', 'messages.trainingExample']),
            ),
        ]);
    }
}
