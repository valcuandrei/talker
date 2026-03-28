<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Training\TrainingSessionData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeleteTrainingSessionController extends Controller
{
    public function __invoke(Request $request, int $session, TrainingSessionData $trainingSessionData): JsonResponse
    {
        $trainingSession = $trainingSessionData->findVisibleSession($session, $request->user());
        $deletedSessionId = $trainingSession->id;

        $trainingSession->delete();

        return response()->json([
            'data' => [
                'deleted_session_id' => $deletedSessionId,
            ],
        ]);
    }
}
