<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\VoiceProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VoiceProfile>
 */
class VoiceProfileFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->optional()->words(2, true),
            'is_active' => false,
            'embedding_input' => null,
            'embedding' => array_replace(array_fill(0, 192, 0.0), [0 => 0.11, 1 => 0.22, 2 => 0.33]),
            'sample_count' => 1,
            'metadata' => [
                'source' => 'factory',
            ],
        ];
    }

    public function active(): static
    {
        return $this->state(fn (): array => [
            'is_active' => true,
        ]);
    }
}
