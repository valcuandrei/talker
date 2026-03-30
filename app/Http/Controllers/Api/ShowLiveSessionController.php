<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Session;
use App\Services\LiveSessionData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShowLiveSessionController extends Controller
{
    public function __invoke(Request $request, Session $liveSession, LiveSessionData $liveSessionData): JsonResponse
    {
        return response()->json([
            'data' => $liveSessionData->detail(
                $liveSessionData->ensureVisibleSession($liveSession, $request->user()),
            ),
        ]);
    }
}
