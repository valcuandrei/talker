<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Training\StoreTrainingSessionRequest;
use App\Models\Session;
use App\Services\Language\ResolveLanguageService;
use App\SessionMode;
use Illuminate\Http\JsonResponse;

class TrainingSessionController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(StoreTrainingSessionRequest $request, ResolveLanguageService $resolveLanguageService): JsonResponse
    {
        $session = Session::query()->create([
            'user_id' => $request->user()?->getAuthIdentifier(),
            'language_id' => $resolveLanguageService->forUser(
                $request->user()?->getAuthIdentifier(),
                $request->integer('language_id') ?: null,
            ),
            'mode' => SessionMode::Training,
            'subject' => $request->validated('subject'),
        ]);

        return response()->json([
            'data' => [
                'id' => $session->id,
                'language_id' => $session->language_id,
                'mode' => $session->mode->value,
                'subject' => $session->subject,
            ],
        ], 201);
    }
}
