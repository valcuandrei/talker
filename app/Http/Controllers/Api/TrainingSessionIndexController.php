<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Training\TrainingSessionData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TrainingSessionIndexController extends Controller
{
    public function __invoke(Request $request, TrainingSessionData $trainingSessionData): JsonResponse
    {
        $sessions = $trainingSessionData->visibleSessionsQuery($request->user())
            ->with([
                'messages.trainingExample',
            ])
            ->latest('updated_at')
            ->get();

        return response()->json([
            'data' => $trainingSessionData->summaries($sessions),
        ]);
    }
}
