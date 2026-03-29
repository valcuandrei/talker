<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Training\StoreVoiceEnrollmentSampleRequest;
use App\Services\Voice\VoiceEnrollmentService;
use Illuminate\Http\JsonResponse;

class StoreVoiceEnrollmentSampleController extends Controller
{
    public function __invoke(StoreVoiceEnrollmentSampleRequest $request, VoiceEnrollmentService $voiceEnrollmentService): JsonResponse
    {
        $payload = $request->enrollmentPayload();

        return response()->json([
            'data' => $voiceEnrollmentService->storeSample(
                audio: $payload['audio'],
                name: $payload['name'],
                user: $request->user(),
                voiceProfileId: $payload['voice_profile_id'],
            ),
        ], 201);
    }
}
