<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Training\FinalizeVoiceEnrollmentRequest;
use App\Models\VoiceProfile;
use App\Services\Voice\VoiceEnrollmentService;
use Illuminate\Http\JsonResponse;
use RuntimeException;

class FinalizeVoiceEnrollmentController extends Controller
{
    public function __invoke(FinalizeVoiceEnrollmentRequest $request, VoiceEnrollmentService $voiceEnrollmentService): JsonResponse
    {
        $validated = $request->validated();
        $voiceProfile = VoiceProfile::query()->findOrFail($validated['voice_profile_id']);

        try {
            $data = $voiceEnrollmentService->finalize(
                voiceProfile: $voiceProfile,
                name: $validated['name'] ?? null,
                user: $request->user(),
            );
        } catch (RuntimeException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 422);
        }

        return response()->json([
            'data' => $data,
        ]);
    }
}
