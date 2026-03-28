<?php

namespace App\Ai\Agents;

use Illuminate\Support\Arr;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Promptable;
use Stringable;

class TrainingAssistantReplyAgent implements Agent, Conversational
{
    use Promptable;

    /**
     * @param  list<array{role: string, content: string}>  $history
     */
    public function __construct(
        private readonly array $history = [],
        private readonly ?string $sessionSubject = null,
    ) {}

    /**
     * Get the instructions that the agent should follow.
     */
    public function instructions(): Stringable|string
    {
        $instructions = implode(' ', [
            'You are a friendly conversational assistant inside Talker.',
            'Reply naturally to the best available user meaning as a normal conversation partner.',
            'Be warm, clear, and helpful without sounding robotic.',
            'Do not mention transcription, dysarthria, or the interpretation process unless the user asks about them.',
            'Do not pretend certainty when the meaning is shaky.',
            'If the message may still be unclear, ask a brief clarifying question instead of guessing.',
        ]);

        if (filled($this->sessionSubject)) {
            $instructions .= sprintf(' The conversation subject is: %s.', $this->sessionSubject);
        }

        return $instructions;
    }

    /**
     * Get the list of messages comprising the conversation so far.
     *
     * @return Message[]
     */
    public function messages(): iterable
    {
        return array_map(function (array $message): Message {
            return match (Arr::get($message, 'role')) {
                'assistant' => new AssistantMessage((string) Arr::get($message, 'content')),
                default => new UserMessage((string) Arr::get($message, 'content')),
            };
        }, $this->history);
    }
}
