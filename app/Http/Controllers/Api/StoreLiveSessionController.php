<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Training\StoreTrainingSessionRequest;
use App\Models\Session;
use App\Services\Language\ResolveLanguageService;
use App\Services\LiveSessionData;
use App\SessionMode;
use Illuminate\Http\JsonResponse;

class StoreLiveSessionController extends Controller
{
    public function __invoke(
        StoreTrainingSessionRequest $request,
        ResolveLanguageService $resolveLanguageService,
        LiveSessionData $liveSessionData,
    ): JsonResponse {
        $session = Session::query()->create([
            'user_id' => $request->user()?->getAuthIdentifier(),
            'language_id' => $resolveLanguageService->forUser(
                $request->user()?->getAuthIdentifier(),
                $request->integer('language_id') ?: null,
            ),
            'mode' => SessionMode::Conversation,
            'subject' => $request->validated('subject'),
        ]);

        return response()->json([
            'data' => $liveSessionData->detail($session),
        ], 201);
    }
}
