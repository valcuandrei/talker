<?php

namespace Database\Factories;

use App\Models\Message;
use App\Models\TrainingExample;
use App\TrainingExampleConfirmationType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TrainingExample>
 */
class TrainingExampleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'message_id' => Message::factory(),
            'language_id' => null,
            'notes' => fake()->optional()->sentence(),
            'metadata' => [
                'source' => 'factory',
            ],
            'confirmation_type' => TrainingExampleConfirmationType::Accepted,
            'embedding_input' => null,
            'embedding' => null,
        ];
    }
}
