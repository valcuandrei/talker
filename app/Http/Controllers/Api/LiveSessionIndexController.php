<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\LiveSessionData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LiveSessionIndexController extends Controller
{
    public function __invoke(Request $request, LiveSessionData $liveSessionData): JsonResponse
    {
        $sessions = $liveSessionData->visibleSessionsQuery($request->user())
            ->with([
                'messages.trainingExample',
                'language',
            ])
            ->latest('updated_at')
            ->get();

        return response()->json([
            'data' => $liveSessionData->summaries($sessions),
        ]);
    }
}
