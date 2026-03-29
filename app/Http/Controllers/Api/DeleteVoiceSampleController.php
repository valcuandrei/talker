<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\VoiceSample;
use App\Services\Voice\VoiceEnrollmentService;
use Illuminate\Http\JsonResponse;
use RuntimeException;

class DeleteVoiceSampleController extends Controller
{
    public function __invoke(VoiceSample $voiceSample, VoiceEnrollmentService $voiceEnrollmentService): JsonResponse
    {
        try {
            $data = $voiceEnrollmentService->deleteSample($voiceSample, request()->user());
        } catch (RuntimeException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 404);
        }

        return response()->json([
            'data' => $data,
        ]);
    }
}
