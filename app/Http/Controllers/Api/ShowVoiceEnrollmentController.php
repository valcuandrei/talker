<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Voice\VoiceEnrollmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShowVoiceEnrollmentController extends Controller
{
    public function __invoke(Request $request, VoiceEnrollmentService $voiceEnrollmentService): JsonResponse
    {
        return response()->json([
            'data' => $voiceEnrollmentService->status($request->user()),
        ]);
    }
}
