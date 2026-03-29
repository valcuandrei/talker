<?php

namespace App\Http\Controllers\Training;

use App\Http\Controllers\Controller;
use App\Models\Language;
use App\Services\Training\TrainingSessionData;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ShowTrainingChatController extends Controller
{
    public function __invoke(Request $request, int $session, TrainingSessionData $trainingSessionData): Response
    {
        $user = $request->user();
        $visibleSession = $trainingSessionData->findVisibleSession($session, $user);

        return Inertia::render('Training/Chat', [
            'defaultLanguageId' => $user?->default_language_id,
            'languages' => $this->languagesFor($request),
            'session' => $trainingSessionData->detail($visibleSession),
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function languagesFor(Request $request): array
    {
        $user = $request->user();
        $supportedLanguages = $user?->languages()
            ->orderBy('name')
            ->get(['languages.id', 'code', 'name', 'native_name', 'flag_emoji']);

        $languages = $supportedLanguages && $supportedLanguages->isNotEmpty()
            ? $supportedLanguages
            : Language::query()->orderBy('name')->get(['id', 'code', 'name', 'native_name', 'flag_emoji']);

        return $languages->values()->all();
    }
}
