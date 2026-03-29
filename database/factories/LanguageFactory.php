<?php

namespace Database\Factories;

use App\Models\Language;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Language>
 */
class LanguageFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->languageCode(),
            'name' => strtoupper(fake()->lexify('??')),
            'native_name' => strtoupper(fake()->lexify('??')),
            'flag_emoji' => fake()->randomElement(['🇬🇧', '🇷🇴', '🇪🇸', '🇫🇷']),
        ];
    }

    public function english(): static
    {
        return $this->state(fn (): array => [
            'code' => 'en',
            'name' => 'English',
            'native_name' => 'English',
            'flag_emoji' => '🇬🇧',
        ]);
    }

    public function romanian(): static
    {
        return $this->state(fn (): array => [
            'code' => 'ro',
            'name' => 'Romanian',
            'native_name' => 'Romana',
            'flag_emoji' => '🇷🇴',
        ]);
    }
}
