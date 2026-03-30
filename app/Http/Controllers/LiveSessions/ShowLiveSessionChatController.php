<?php

namespace App\Http\Controllers\LiveSessions;

use App\Http\Controllers\Controller;
use App\Models\Language;
use App\Models\Session;
use App\Services\LiveSessionData;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ShowLiveSessionChatController extends Controller
{
    public function __invoke(Request $request, Session $liveSession, LiveSessionData $liveSessionData): Response
    {
        $user = $request->user();
        $visibleSession = $liveSessionData->ensureVisibleSession($liveSession, $user);

        return Inertia::render('LiveSessions/Chat', [
            'defaultLanguageId' => $user?->default_language_id,
            'languages' => $this->languagesFor($request),
            'session' => $liveSessionData->detail($visibleSession),
            'sessions' => $liveSessionData->summaries(
                $liveSessionData->visibleSessionsQuery($user)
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
