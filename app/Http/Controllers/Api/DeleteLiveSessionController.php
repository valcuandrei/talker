<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Session;
use App\Services\LiveSessionData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeleteLiveSessionController extends Controller
{
    public function __invoke(Request $request, Session $liveSession, LiveSessionData $liveSessionData): JsonResponse
    {
        $visibleSession = $liveSessionData->ensureVisibleSession($liveSession, $request->user());
        $deletedSessionId = $visibleSession->id;

        $visibleSession->delete();

        return response()->json([
            'data' => [
                'deleted_session_id' => $deletedSessionId,
            ],
        ]);
    }
}
