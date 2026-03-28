<?php

namespace Database\Factories;

use App\MessageRole;
use App\Models\Message;
use App\Models\Session;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Message>
 */
class MessageFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $rawTranscript = fake()->optional()->sentence();
        $interpretedText = fake()->optional()->sentence();

        return [
            'session_id' => Session::factory(),
            'reply_to_message_id' => null,
            'role' => MessageRole::User,
            'content' => $interpretedText ?? fake()->sentence(),
            'raw_transcript' => $rawTranscript,
            'interpreted_text' => $interpretedText,
            'audio_path' => null,
            'is_corrected' => false,
            'metadata' => [
                'source' => 'factory',
            ],
        ];
    }

    public function assistant(): static
    {
        return $this->state(fn (): array => [
            'role' => MessageRole::Assistant,
            'reply_to_message_id' => null,
            'raw_transcript' => null,
            'interpreted_text' => null,
        ]);
    }

    public function repliesTo(Message $message): static
    {
        return $this->state(fn (): array => [
            'reply_to_message_id' => $message->id,
        ]);
    }

    public function corrected(): static
    {
        return $this->state(fn (): array => [
            'is_corrected' => true,
        ]);
    }
}
