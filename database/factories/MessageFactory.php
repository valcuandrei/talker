<?php

namespace Database\Factories;

use App\MessageRole;
use App\Models\Message;
use App\Models\Session;
use App\SpeakerType;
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
            'language_id' => null,
            'reply_to_message_id' => null,
            'role' => MessageRole::User,
            'content' => $interpretedText ?? fake()->sentence(),
            'raw_transcript' => $rawTranscript,
            'interpreted_text' => $interpretedText,
            'audio_path' => null,
            'speaker_type' => SpeakerType::User,
            'speaker_confidence' => 1.0,
            'voice_profile_id' => null,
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
            'speaker_type' => null,
            'speaker_confidence' => null,
        ]);
    }

    public function repliesTo(Message $message): static
    {
        return $this->state(fn (): array => [
            'reply_to_message_id' => $message->id,
            'session_id' => $message->session_id,
            'language_id' => $message->language_id,
        ]);
    }

    public function corrected(): static
    {
        return $this->state(fn (): array => [
            'is_corrected' => true,
        ]);
    }
}
