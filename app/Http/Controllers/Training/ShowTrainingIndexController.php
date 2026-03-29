<?php

namespace App\Http\Controllers\Training;

use App\Http\Controllers\Controller;
use App\Models\Language;
use App\Services\Training\TrainingSessionData;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ShowTrainingIndexController extends Controller
{
    public function __invoke(Request $request, TrainingSessionData $trainingSessionData): Response
    {
        $user = $request->user();

        return Inertia::render('Training/Index', [
            'defaultLanguageId' => $user?->default_language_id,
            'languages' => $this->languagesFor($request),
            'sessions' => $trainingSessionData->summaries(
                $trainingSessionData->visibleSessionsQuery($user)
                    ->with([
                        'messages.trainingExample',
                        'language',
                    ])
                    ->orderByDesc('updated_at')
                    ->orderByDesc('id')
                    ->get(),
            ),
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
