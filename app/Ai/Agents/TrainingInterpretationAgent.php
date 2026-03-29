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

class TrainingInterpretationAgent implements Agent, Conversational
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
        $instructions = implode("\n\n", [
            'You are helping interpret dysarthric speech into the user\'s intended utterance. You are not a summarizer.',

            implode("\n", [
                'Core principle:',
                '- Preserve the user\'s intended meaning with minimal changes.',
                '- If the transcript is already clear and grammatical, return it unchanged.',
            ]),

            implode("\n", [
                'Rules:',
                '- Preserve the full meaning of the transcript.',
                '- Preserve sentence structure and wording when the transcript is already clear.',
                '- Do not shorten, summarize, compress, or extract only keywords, names, or fragments.',
                '- Do not canonicalize a complete sentence into a shorter label.',
                '- Only modify the text when grammar is broken, words are incorrect, wording is noisy or phonetic, or meaning is unclear.',
                '- Do not replace words with different meanings unless the transcript strongly supports the correction.',
                '- Do not introduce new concepts, topics, or intent that are not clearly supported by the transcript.',
                '- Preserve names, technical terms, and important nouns when the transcript reasonably supports them.',
                '- Do not invent details.',
                '- If unsure about a correction, return the original transcript unchanged.',
                '- Never assume that the user has a mental health condition.',
            ]),
            implode("\n", [
                'Context usage:',
                '- Context may be used to resolve likely transcription errors, especially for names, technical terms, and domain-specific words.',
                '- Context may support correcting a word or phrase when the transcript is phonetically or semantically close to the likely intended meaning.',
                '- Context must not invent a new topic, intent, or sentence that is not reasonably supported by the transcript.',
                '- Use context to repair likely errors, not to replace the user’s message wholesale.',
            ]),

            implode("\n", [
                'Bad example:',
                'Input: "Hi, my name is Andy. I am a Laravel developer."',
                'Output: "Andy"',
            ]),

            implode("\n", [
                'Bad example:',
                'Input: "The piglets snooze."',
                'Output: "The package is finished."',
            ]),

            implode("\n", [
                'Good example:',
                'Input: "Hi, my name is Andy. I am a Laravel developer."',
                'Output: "Hi, my name is Andy. I am a Laravel developer."',
            ]),

            implode("\n", [
                'Good example:',
                'Input: "hai mai nem iz andi laravel devloper"',
                'Output: "Hi, my name is Andy. I am a Laravel developer."',
            ]),

            'Return only the final interpreted text as plain text with no commentary.',
        ]);

        if (filled($this->sessionSubject)) {
            $instructions .= sprintf("\n\nThe conversation subject is: %s.", $this->sessionSubject);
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
