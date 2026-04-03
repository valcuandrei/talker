<?php

namespace Database\Seeders;

use App\Models\Language;
use App\Models\User;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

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

        User::query()->updateOrCreate([
            'email' => 'andreivalcu@gmail.com',
        ], [
            'name' => 'Andy',
            'email' => 'andreivalcu@gmail.com',
            'password' => Hash::make('alexandra'),
            'default_language_id' => $defaultLanguageId,
        ]);
    }
}
