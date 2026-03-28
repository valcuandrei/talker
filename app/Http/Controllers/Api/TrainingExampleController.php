<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Training\StoreTrainingExampleRequest;
use App\Services\Training\SaveTrainingCorrectionService;
use Illuminate\Http\JsonResponse;

class TrainingExampleController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(StoreTrainingExampleRequest $request, SaveTrainingCorrectionService $saveTrainingCorrectionService): JsonResponse
    {
        $validated = $request->validated();

        $result = $saveTrainingCorrectionService->handle(
            messageId: (int) $validated['message_id'],
            userCorrection: (string) $validated['user_correction'],
            notes: $validated['notes'] ?? null,
            metadata: $validated['metadata'] ?? null,
        );

        return response()->json([
            'data' => $result,
        ], 201);
    }
}
