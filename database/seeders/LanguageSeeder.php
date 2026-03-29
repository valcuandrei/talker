<?php

namespace Database\Seeders;

use App\Models\Language;
use Illuminate\Database\Seeder;

class LanguageSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        collect([
            [
                'code' => 'en',
                'name' => 'English',
                'native_name' => 'English',
                'flag_emoji' => '🇬🇧',
            ],
            [
                'code' => 'ro',
                'name' => 'Romanian',
                'native_name' => 'Romana',
                'flag_emoji' => '🇷🇴',
            ],
        ])->each(function (array $language): void {
            Language::query()->updateOrCreate(
                ['code' => $language['code']],
                $language,
            );
        });
    }
}
