<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Models\Language;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('settings/Profile', [
            'defaultLanguageId' => $user->default_language_id,
            'languages' => Language::query()
                ->orderBy('name')
                ->get(['id', 'code', 'name', 'native_name', 'flag_emoji'])
                ->all(),
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'spokenLanguageIds' => $user->languages()
                ->orderBy('name')
                ->pluck('languages.id')
                ->all(),
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $spokenLanguageIds = collect($validated['spoken_language_ids'] ?? [])
            ->map(fn (mixed $languageId): int => (int) $languageId)
            ->unique()
            ->values();
        $defaultLanguageId = $validated['default_language_id'] ?? null;

        if ($defaultLanguageId !== null && ! $spokenLanguageIds->contains((int) $defaultLanguageId)) {
            $spokenLanguageIds->push((int) $defaultLanguageId);
        }

        $request->user()->fill(Arr::only($validated, [
            'name',
            'email',
            'default_language_id',
        ]));

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();
        $request->user()->languages()->sync($spokenLanguageIds->all());

        return to_route('profile.edit');
    }

    /**
     * Delete the user's profile.
     */
    public function destroy(ProfileDeleteRequest $request): RedirectResponse
    {
        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
