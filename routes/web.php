<?php

use App\Models\Language;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Laravel\Fortify\Features;

Route::inertia('/', 'Welcome', [
    'canRegister' => Features::enabled(Features::registration()),
])->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
    Route::get('training', function (Request $request) {
        $user = $request->user();
        $supportedLanguages = $user?->languages()->orderBy('name')->get(['languages.id', 'code', 'name', 'native_name', 'flag_emoji']);
        $languages = $supportedLanguages && $supportedLanguages->isNotEmpty()
            ? $supportedLanguages
            : Language::query()->orderBy('name')->get(['id', 'code', 'name', 'native_name', 'flag_emoji']);

        return Inertia::render('Training', [
            'languages' => $languages->values()->all(),
            'defaultLanguageId' => $user?->default_language_id,
        ]);
    })->name('training');
});

require __DIR__.'/settings.php';
