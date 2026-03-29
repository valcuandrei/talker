<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Training\StoreTrainingSessionRequest;
use App\Services\Language\ResolveLanguageService;
use App\Services\Training\TrainingSessionData;
use Illuminate\Http\JsonResponse;

class UpdateTrainingSessionController extends Controller
{
    public function __invoke(
        StoreTrainingSessionRequest $request,
        int $session,
        TrainingSessionData $trainingSessionData,
        ResolveLanguageService $resolveLanguageService,
    ): JsonResponse {
        $trainingSession = $trainingSessionData->findVisibleSession($session, $request->user());
        $validated = $request->validated();

        $attributes = [];

        if (array_key_exists('subject', $validated)) {
            $attributes['subject'] = $validated['subject'];
        }

        if (array_key_exists('language_id', $validated)) {
            $attributes['language_id'] = $validated['language_id'] !== null
                ? $resolveLanguageService->forUser($request->user()?->getAuthIdentifier(), (int) $validated['language_id'])
                : null;
        }

        $trainingSession->forceFill($attributes)->save();

        return response()->json([
            'data' => $trainingSessionData->detail(
                $trainingSession->fresh(['messages.assistantReply', 'messages.trainingExample']),
            ),
        ]);
    }
}
