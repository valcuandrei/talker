<?php

namespace App\Services\Training;

use App\Ai\Agents\TrainingAssistantReplyAgent;
use RuntimeException;
use Throwable;

class TrainingAssistantReplyService
{
    /**
     * @param  list<array{role: string, content: string}>  $history
     * @return array{assistant_reply: string, raw_response: array<string, mixed>}
     */
    public function reply(
        ?string $rawTranscript = null,
        ?string $interpretedText = null,
        ?string $userCorrection = null,
        array $history = [],
        ?string $sessionSubject = null,
    ): array {
        $input = $this->selectReplyInput($rawTranscript, $interpretedText, $userCorrection);
        $provider = (string) config('training.reply.provider');
        $model = (string) config('training.reply.model');
        $timeout = (int) config('training.reply.timeout');

        try {
            $response = TrainingAssistantReplyAgent::make(
                history: $history,
                sessionSubject: $sessionSubject,
            )->prompt(
                $this->buildReplyPrompt($input['text'], $input['source']),
                provider: $provider,
                model: $model,
                timeout: $timeout,
            );
        } catch (Throwable $exception) {
            return $this->fallbackReply($input['source'], $provider, $model, $exception);
        }

        $assistantReply = trim((string) $response);

        if ($assistantReply === '') {
            return $this->fallbackReply($input['source'], $provider, $model);
        }

        return [
            'assistant_reply' => $assistantReply,
            'raw_response' => [
                ...$response->meta->toArray(),
                'usage' => $response->usage->toArray(),
                'input_source' => $input['source'],
                'text' => $assistantReply,
            ],
        ];
    }

    /**
     * @return array{source: 'user_correction'|'interpreted_text'|'raw_transcript', text: string}
     */
    private function selectReplyInput(?string $rawTranscript, ?string $interpretedText, ?string $userCorrection): array
    {
        if (filled($userCorrection)) {
            return [
                'source' => 'user_correction',
                'text' => trim($userCorrection),
            ];
        }

        if (filled($interpretedText)) {
            return [
                'source' => 'interpreted_text',
                'text' => trim($interpretedText),
            ];
        }

        if (filled($rawTranscript)) {
            return [
                'source' => 'raw_transcript',
                'text' => trim($rawTranscript),
            ];
        }

        throw new RuntimeException('A user message is required to generate a training reply.');
    }

    private function buildReplyPrompt(string $text, string $source): string
    {
        if ($source !== 'raw_transcript') {
            return $text;
        }

        return implode("\n\n", [
            'The only available user input is the raw transcript. Some meaning may still be uncertain. Stay conservative, avoid overclaiming confidence, and ask a clarifying question if needed.',
            "User message:\n{$text}",
        ]);
    }

    /**
     * @return array{assistant_reply: string, raw_response: array<string, mixed>}
     */
    private function fallbackReply(string $source, string $provider, string $model, ?Throwable $exception = null): array
    {
        $assistantReply = 'I want to make sure I understood you correctly. Could you say that another way or add a bit more detail?';

        return [
            'assistant_reply' => $assistantReply,
            'raw_response' => array_filter([
                'provider' => $provider,
                'model' => $model,
                'input_source' => $source,
                'fallback' => true,
                'text' => $assistantReply,
                'error' => filled(trim((string) $exception?->getMessage())) ? trim((string) $exception?->getMessage()) : null,
            ], fn (mixed $value): bool => $value !== null),
        ];
    }
}
