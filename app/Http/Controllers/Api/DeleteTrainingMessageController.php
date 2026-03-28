<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Message;
use App\Services\Training\DeleteTrainingMessageService;
use Illuminate\Http\JsonResponse;

class DeleteTrainingMessageController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Message $message, DeleteTrainingMessageService $deleteTrainingMessageService): JsonResponse
    {
        return response()->json([
            'data' => $deleteTrainingMessageService->handle($message),
        ]);
    }
}
