<?php

namespace Database\Seeders;

use App\Models\Language;
use App\Models\User;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            LanguageSeeder::class,
        ]);

        $defaultLanguageId = Language::query()
            ->where('code', 'en')
            ->value('id');

        User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'default_language_id' => $defaultLanguageId,
        ]);
    }
}
