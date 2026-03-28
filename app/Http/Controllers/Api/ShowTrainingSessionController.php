<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Training\TrainingSessionData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShowTrainingSessionController extends Controller
{
    public function __invoke(Request $request, int $session, TrainingSessionData $trainingSessionData): JsonResponse
    {
        return response()->json([
            'data' => $trainingSessionData->detail(
                $trainingSessionData->findVisibleSession($session, $request->user()),
            ),
        ]);
    }
}
