<?php

namespace App\Services\Training;

use App\MessageRole;
use App\Models\Message;
use App\Models\Session;
use App\SessionMode;
use App\TrainingExampleConfirmationType;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use RuntimeException;

class TrainingConversationService
{
    public function __construct(
        private readonly AudioTranscriptionService $audioTranscriptionService,
        private readonly TrainingInterpretationService $trainingInterpretationService,
        private readonly TrainingAssistantReplyService $trainingAssistantReplyService,
        private readonly TranscriptConfidenceEstimator $transcriptConfidenceEstimator,
        private readonly UpsertTrainingExampleService $upsertTrainingExampleService,
    ) {}

    /**
     * @return array{
     *     session_id: int,
     *     raw_transcript: string,
     *     transcript_confidence: float|null,
     *     interpreted_text: string,
     *     assistant_reply: string,
     *     audio_path: string|null,
     *     user_message: array<string, mixed>,
     *     assistant_message: array<string, mixed>,
     *     debug?: array<string, array<string, mixed>>
     * }
     */
    public function handle(
        ?UploadedFile $audio,
        ?string $typedMessage,
        ?int $sessionId = null,
        ?string $subject = null,
        ?int $contextProfileId = null,
        ?int $userId = null,
    ): array {
        $session = $this->resolveSession(
            sessionId: $sessionId,
            userId: $userId,
            subject: $subject,
        );

        $canonicalHistory = $this->canonicalHistory($session);

        $transcription = $audio
            ? $this->audioTranscriptionService->transcribe($audio)
            : $this->audioTranscriptionService->typedFallback((string) $typedMessage);

        $interpretation = $this->trainingInterpretationService->interpret(
            $transcription['text'],
            $canonicalHistory,
            $session->subject,
            $this->contextHints($contextProfileId),
        );

        $transcriptConfidence = $this->transcriptConfidenceEstimator->resolve(
            providerConfidence: $this->extractTranscriptConfidence($transcription['raw_response']),
            rawTranscript: $transcription['text'],
            interpretedText: $interpretation['interpreted_text'],
        );

        $userMessage = $session->messages()->create([
            'role' => MessageRole::User,
            'content' => $interpretation['interpreted_text'],
            'raw_transcript' => $transcription['text'],
            'interpreted_text' => $interpretation['interpreted_text'],
            'audio_path' => $transcription['audio_path'],
            'is_corrected' => false,
            'metadata' => $contextProfileId ? ['context_profile_id' => $contextProfileId] : null,
        ]);

        $trainingExample = $this->upsertTrainingExampleService->handle(
            message: $userMessage,
            confirmationType: $this->confirmationTypeFor($transcriptConfidence),
            transcriptConfidence: $transcriptConfidence,
        );

        $userMessage->setRelation('trainingExample', $trainingExample);

        $assistantReply = $this->trainingAssistantReplyService->reply(
            rawTranscript: $userMessage->raw_transcript,
            interpretedText: $userMessage->interpreted_text,
            history: $canonicalHistory,
            sessionSubject: $session->subject,
        );

        $assistantMessage = $session->messages()->create([
            'reply_to_message_id' => $userMessage->id,
            'role' => MessageRole::Assistant,
            'content' => $assistantReply['assistant_reply'],
        ]);

        $response = [
            'session_id' => $session->id,
            'raw_transcript' => $transcription['text'],
            'transcript_confidence' => $transcriptConfidence,
            'interpreted_text' => $interpretation['interpreted_text'],
            'assistant_reply' => $assistantReply['assistant_reply'],
            'audio_path' => $transcription['audio_path'],
            'user_message' => $this->serializeMessage($userMessage),
            'assistant_message' => $this->serializeMessage($assistantMessage),
        ];

        if (app()->hasDebugModeEnabled()) {
            $response['debug'] = [
                'transcription' => $transcription['raw_response'],
                'interpretation' => $interpretation['raw_response'],
                'assistant' => $assistantReply['raw_response'],
            ];
        }

        return $response;
    }

    private function resolveSession(?int $sessionId, ?int $userId, ?string $subject): Session
    {
        if ($sessionId !== null) {
            /** @var Session|null $session */
            $session = Session::query()->find($sessionId);

            if (! $session) {
                throw new RuntimeException('The selected training session could not be found.');
            }

            if (filled($subject) && blank($session->subject)) {
                $session->forceFill(['subject' => $subject])->save();
            }

            return $session;
        }

        return Session::query()->create([
            'user_id' => $userId,
            'mode' => SessionMode::Training,
            'subject' => $subject,
        ]);
    }

    /**
     * @return array<int, string>
     */
    private function contextHints(?int $contextProfileId): array
    {
        if ($contextProfileId === null) {
            return [];
        }

        return [
            sprintf('Context profile id: %d', $contextProfileId),
        ];
    }

    /**
     * @return list<array{role: string, content: string}>
     */
    private function canonicalHistory(Session $session): array
    {
        return $session->messages()
            ->get()
            ->map(fn (Message $message): array => [
                'role' => $message->role->value,
                'content' => $message->content,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeMessage(Message $message): array
    {
        return [
            'id' => $message->id,
            'session_id' => $message->session_id,
            'reply_to_message_id' => $message->reply_to_message_id,
            'role' => $message->role->value,
            'content' => $message->content,
            'raw_transcript' => $message->raw_transcript,
            'interpreted_text' => $message->interpreted_text,
            'audio_path' => $message->audio_path,
            'is_corrected' => $message->is_corrected,
            'confirmation_type' => $message->trainingExample?->confirmation_type?->value,
            'transcript_confidence' => $this->transcriptConfidenceFromMessage($message),
            'metadata' => $message->metadata,
        ];
    }

    private function extractTranscriptConfidence(array $rawResponse): ?float
    {
        $confidence = Arr::get($rawResponse, 'transcript_confidence');

        if (! is_numeric($confidence)) {
            return null;
        }

        return max(0.0, min(1.0, (float) $confidence));
    }

    private function confirmationTypeFor(float $transcriptConfidence): TrainingExampleConfirmationType
    {
        if ($transcriptConfidence >= (float) config('training.acceptance.auto_accept_threshold', 0.85)) {
            return TrainingExampleConfirmationType::Accepted;
        }

        return TrainingExampleConfirmationType::Pending;
    }

    private function transcriptConfidenceFromMessage(Message $message): ?float
    {
        $transcriptConfidence = is_array($message->trainingExample?->metadata)
            ? ($message->trainingExample->metadata['transcript_confidence'] ?? null)
            : null;

        if (! is_numeric($transcriptConfidence)) {
            return null;
        }

        return max(0.0, min(1.0, (float) $transcriptConfidence));
    }
}
