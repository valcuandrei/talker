<?php

use App\Models\Language;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('casts and relates a user default language and supported languages', function () {
    $language = Language::factory()->english()->create();
    $secondaryLanguage = Language::factory()->romanian()->create();
    $user = User::factory()->create([
        'default_language_id' => $language->id,
    ]);

    $user->languages()->sync([$language->id, $secondaryLanguage->id]);

    expect($user->fresh()?->defaultLanguage?->is($language))->toBeTrue();
    expect($user->fresh()?->languages->pluck('code')->sort()->values()->all())->toBe(['en', 'ro']);
});
