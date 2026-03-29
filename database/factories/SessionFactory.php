<?php

namespace Database\Factories;

use App\Models\Session;
use App\Models\User;
use App\SessionMode;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Session>
 */
class SessionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'language_id' => null,
            'mode' => SessionMode::Training,
            'subject' => fake()->optional()->sentence(3),
        ];
    }
}
