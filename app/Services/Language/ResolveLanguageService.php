<?php

namespace App\Services\Language;

use App\Models\Language;
use App\Models\User;

class ResolveLanguageService
{
    public function forUser(?int $userId, ?int $requestedLanguageId = null): ?int
    {
        if ($requestedLanguageId !== null) {
            return $requestedLanguageId;
        }

        if ($userId !== null) {
            $defaultLanguageId = User::query()
                ->whereKey($userId)
                ->value('default_language_id');

            if ($defaultLanguageId !== null) {
                return (int) $defaultLanguageId;
            }
        }

        $englishId = Language::query()
            ->where('code', 'en')
            ->value('id');

        return $englishId !== null ? (int) $englishId : null;
    }
}
