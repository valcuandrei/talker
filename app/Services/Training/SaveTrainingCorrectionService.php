<?php

namespace App\Services\Training;

use App\MessageRole;
use App\Models\Message;
use App\Models\TrainingExample;
use App\SpeakerType;
use App\TrainingExampleConfirmationType;
use Illuminate\Validation\ValidationException;

class SaveTrainingCorrectionService
{
    public function __construct(
        private readonly TrainingAssistantReplyService $trainingAssistantReplyService,
        private readonly UpsertTrainingExampleService $upsertTrainingExampleService,
    ) {}

    /**
     * @return array{message: Message, training_example: TrainingExample, assistant_message: Message|null}
     */
    public function handle(int $messageId, string $userCorrection, ?string $notes = null, ?array $metadata = null): array
    {
        /** @var Message $message */
        $message = Message::query()
            ->with(['trainingExample', 'session'])
            ->findOrFail($messageId);

        if ($message->role !== MessageRole::User) {
            throw ValidationException::withMessages([
                'message_id' => ['Corrections can only be attached to user messages.'],
            ]);
        }

        if ($message->speaker_type !== SpeakerType::User) {
            throw ValidationException::withMessages([
                'message_id' => ['Only enrolled-user turns can be corrected into training examples.'],
            ]);
        }

        $canonicalContent = trim($userCorrection);

        if ($canonicalContent === '') {
            throw ValidationException::withMessages([
                'user_correction' => ['The corrected message must not be empty.'],
            ]);
        }

        $message->forceFill([
            'content' => $canonicalContent,
            'is_corrected' => true,
        ])->save();

        $transcriptConfidence = is_array($message->trainingExample?->metadata)
            ? ($message->trainingExample->metadata['transcript_confidence'] ?? null)
            : null;

        $trainingExample = $this->upsertTrainingExampleService->handle(
            message: $message,
            confirmationType: TrainingExampleConfirmationType::Corrected,
            transcriptConfidence: is_numeric($transcriptConfidence) ? (float) $transcriptConfidence : null,
            notes: $notes,
            metadata: $metadata,
        );

        $assistantMessage = $message->assistantReply()->first();

        if ($assistantMessage) {
            $assistantReply = $this->trainingAssistantReplyService->reply(
                rawTranscript: $message->raw_transcript,
                interpretedText: $message->interpreted_text,
                userCorrection: $message->content,
                history: $this->canonicalHistoryBefore($message),
                sessionSubject: $message->session?->subject,
            );

            $assistantMessage->forceFill([
                'content' => $assistantReply['assistant_reply'],
            ])->save();
        }

        return [
            'message' => $message->fresh(),
            'training_example' => $trainingExample->fresh(),
            'assistant_message' => $assistantMessage?->fresh(),
        ];
    }

    /**
     * @return list<array{role: string, content: string}>
     */
    private function canonicalHistoryBefore(Message $message): array
    {
        return $message->session->messages()
            ->where('id', '<', $message->id)
            ->get()
            ->map(fn (Message $historyMessage): array => [
                'role' => $historyMessage->role->value,
                'content' => match ($historyMessage->speaker_type) {
                    SpeakerType::Other => 'Other speaker: '.$historyMessage->content,
                    SpeakerType::Unknown => 'Unknown speaker: '.$historyMessage->content,
                    default => $historyMessage->content,
                },
            ])
            ->values()
            ->all();
    }
}
