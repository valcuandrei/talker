<?php

namespace Database\Factories;

use App\Models\VoiceProfile;
use App\Models\VoiceSample;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VoiceSample>
 */
class VoiceSampleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'voice_profile_id' => VoiceProfile::factory(),
            'audio_path' => 'voice-enrollment/'.fake()->uuid().'.webm',
            'embedding' => array_replace(array_fill(0, 192, 0.0), [0 => 0.11, 1 => 0.22, 2 => 0.33]),
            'duration_ms' => fake()->numberBetween(800, 3500),
            'metadata' => [
                'source' => 'factory',
            ],
        ];
    }
}
