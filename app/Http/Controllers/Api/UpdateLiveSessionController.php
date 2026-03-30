<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Training\StoreTrainingSessionRequest;
use App\Models\Session;
use App\Services\Language\ResolveLanguageService;
use App\Services\LiveSessionData;
use Illuminate\Http\JsonResponse;

class UpdateLiveSessionController extends Controller
{
    public function __invoke(
        StoreTrainingSessionRequest $request,
        Session $liveSession,
        LiveSessionData $liveSessionData,
        ResolveLanguageService $resolveLanguageService,
    ): JsonResponse {
        $visibleSession = $liveSessionData->ensureVisibleSession($liveSession, $request->user());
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

        $visibleSession->forceFill($attributes)->save();

        return response()->json([
            'data' => $liveSessionData->detail($visibleSession->fresh([
                'messages.trainingExample',
                'messages.language',
                'language',
            ])),
        ]);
    }
}
