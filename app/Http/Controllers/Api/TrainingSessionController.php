<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Training\StoreTrainingSessionRequest;
use App\Models\Session;
use App\SessionMode;
use Illuminate\Http\JsonResponse;

class TrainingSessionController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(StoreTrainingSessionRequest $request): JsonResponse
    {
        $session = Session::query()->create([
            'user_id' => $request->user()?->getAuthIdentifier(),
            'mode' => SessionMode::Training,
            'subject' => $request->validated('subject'),
        ]);

        return response()->json([
            'data' => [
                'id' => $session->id,
                'mode' => $session->mode->value,
                'subject' => $session->subject,
            ],
        ], 201);
    }
}
