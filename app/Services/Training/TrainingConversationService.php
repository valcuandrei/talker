<?php

namespace App\Services\Training;

use App\MessageRole;
use App\Models\Language;
use App\Models\Message;
use App\Models\Session;
use App\Services\Language\ResolveLanguageService;
use App\Services\Voice\SpeakerVerificationService;
use App\SessionMode;
use App\SpeakerType;
use App\Support\ConversationTurnMeta;
use App\Support\Debug\TrainingDebugLogger;
use App\TrainingExampleConfirmationType;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use RuntimeException;

class TrainingConversationService
{
    public function __construct(
        private readonly AudioTranscriptionService $audioTranscriptionService,
        private readonly SpeakerVerificationService $speakerVerificationService,
        private readonly UtteranceEmbeddingService $utteranceEmbeddingService,
        private readonly TrainingInterpretationService $trainingInterpretationService,
        private readonly TrainingAssistantReplyService $trainingAssistantReplyService,
        private readonly TranscriptConfidenceEstimator $transcriptConfidenceEstimator,
        private readonly UpsertTrainingExampleService $upsertTrainingExampleService,
        private readonly ResolveLanguageService $resolveLanguageService,
    ) {}

    /**
     * @return array{
     *     session_id: int,
     *     raw_transcript: string,
     *     transcript_confidence: float|null,
     *     interpreted_text: string|null,
     *     assistant_reply: string,
     *     audio_path: string|null,
     *     session_language_id: int|null,
     *     speaker_type: string,
     *     speaker_confidence: float|null,
     *     user_message: array<string, mixed>,
     *     assistant_message: array<string, mixed>|null,
     *     debug?: array<string, array<string, mixed>>
     * }
     */
    public function handle(
        ?UploadedFile $audio,
        ?string $typedMessage,
        ?int $sessionId = null,
        ?string $subject = null,
        ?int $languageId = null,
        ?int $contextProfileId = null,
        ?int $userId = null,
    ): array {
        $pipelineStartedAt = microtime(true);
        $session = $this->resolveSession(
            sessionId: $sessionId,
            userId: $userId,
            subject: $subject,
            languageId: $languageId,
        );
        $resolvedTranscriptionLanguage = $this->resolveTranscriptionLanguage(
            requestedLanguageId: $languageId,
            session: $session,
            userId: $userId,
        );

        $canonicalHistory = $this->canonicalHistory($session);

        $transcriptionStartedAt = microtime(true);
        $transcription = $audio
            ? $this->audioTranscriptionService->transcribe($audio, $resolvedTranscriptionLanguage['code'])
            : $this->audioTranscriptionService->typedFallback((string) $typedMessage);
        $transcriptionDurationMs = $this->elapsedMilliseconds($transcriptionStartedAt);

        $speakerVerificationStartedAt = microtime(true);
        $speakerVerification = $audio
            ? $this->speakerVerificationService->classifyStoredAudio($transcription['audio_path'], $userId)
            : $this->speakerVerificationService->typedFallback();
        $speakerVerificationDurationMs = $this->elapsedMilliseconds($speakerVerificationStartedAt);

        $shouldInterpret = $speakerVerification['speaker_type'] === SpeakerType::User;
        $providerTranscriptConfidence = $this->extractTranscriptConfidence($transcription['raw_response']);
        $preInterpretationConfidence = $this->transcriptConfidenceEstimator->resolve(
            providerConfidence: $providerTranscriptConfidence,
            rawTranscript: $transcription['text'],
        );
        $interpretationSkipReason = $shouldInterpret
            ? $this->interpretationSkipReason($transcription['text'], $preInterpretationConfidence)
            : 'speaker_type_'.$speakerVerification['speaker_type']->value;
        $shouldGenerateUtteranceEmbedding = $audio && $shouldInterpret && $interpretationSkipReason === null;

        $utteranceEmbeddingStartedAt = microtime(true);
        $utteranceEmbedding = $shouldGenerateUtteranceEmbedding
            ? $this->utteranceEmbeddingService->embedStoredAudio($transcription['audio_path'])
            : [
                'embedding' => null,
                'raw_response' => [
                    'skipped' => true,
                    'reason' => $audio
                        ? ($interpretationSkipReason ?? 'speaker_type_'.$speakerVerification['speaker_type']->value)
                        : 'typed_fallback',
                ],
            ];
        $utteranceEmbeddingDurationMs = $this->elapsedMilliseconds($utteranceEmbeddingStartedAt);

        $interpretationStartedAt = microtime(true);
        $interpretation = ($shouldInterpret && $interpretationSkipReason === null)
            ? $this->trainingInterpretationService->interpret(
                $transcription['text'],
                $canonicalHistory,
                $session->subject,
                $this->contextHints($contextProfileId),
                $session->language_id,
                $utteranceEmbedding['embedding'],
            )
            : [
                'interpreted_text' => null,
                'retrieval_summary' => [
                    'examples_used' => 0,
                    'strongest_text_similarity' => null,
                    'strongest_audio_similarity' => null,
                ],
                'raw_response' => [
                    'skipped' => true,
                    'reason' => $interpretationSkipReason,
                ],
            ];
        $interpretationDurationMs = $this->elapsedMilliseconds($interpretationStartedAt);

        $transcriptConfidence = $this->transcriptConfidenceEstimator->resolve(
            providerConfidence: $providerTranscriptConfidence,
            rawTranscript: $transcription['text'],
            interpretedText: $interpretation['interpreted_text'],
            retrievalSimilarity: max(
                (float) ($interpretation['retrieval_summary']['strongest_text_similarity'] ?? 0.0),
                (float) ($interpretation['retrieval_summary']['strongest_audio_similarity'] ?? 0.0),
            ) ?: null,
        );

        $messageMetadata = array_filter([
            ...($contextProfileId !== null ? ['context_profile_id' => $contextProfileId] : []),
            'speaker_verification' => $speakerVerification['raw_response'],
            'interpretation' => [
                'skip_reason' => $interpretationSkipReason,
                'retrieval_summary' => $interpretation['retrieval_summary'],
            ],
        ], fn (mixed $value): bool => $value !== null);

        $canonicalUserContent = filled($interpretation['interpreted_text'])
            ? $interpretation['interpreted_text']
            : $transcription['text'];

        $userMessageAttributes = [
            'language_id' => $session->language_id,
            'role' => MessageRole::User,
            'content' => $shouldInterpret ? $canonicalUserContent : $transcription['text'],
            'raw_transcript' => $transcription['text'],
            'interpreted_text' => $interpretation['interpreted_text'],
            'audio_path' => $transcription['audio_path'],
            'speaker_type' => $speakerVerification['speaker_type'],
            'speaker_confidence' => $speakerVerification['speaker_confidence'],
            'voice_profile_id' => $speakerVerification['voice_profile_id'],
            'is_corrected' => false,
            'metadata' => $messageMetadata !== [] ? $messageMetadata : null,
        ];

        if ($this->utteranceEmbeddingService->supportsStorage()) {
            $userMessageAttributes['utterance_embedding'] = $shouldInterpret ? $utteranceEmbedding['embedding'] : null;
        }

        $userMessage = $session->messages()->create($userMessageAttributes);

        $trainingExample = null;

        if ($shouldInterpret) {
            $trainingExample = $this->upsertTrainingExampleService->handle(
                message: $userMessage,
                confirmationType: $this->confirmationTypeFor(
                    $transcriptConfidence ?? 0.0,
                    $speakerVerification['speaker_confidence'],
                ),
                transcriptConfidence: $transcriptConfidence,
            );

            $userMessage->setRelation('trainingExample', $trainingExample);
        }

        $assistantReplyStartedAt = microtime(true);
        $assistantReply = $shouldInterpret
            ? $this->trainingAssistantReplyService->reply(
                rawTranscript: $userMessage->raw_transcript,
                interpretedText: $userMessage->interpreted_text,
                history: $canonicalHistory,
                sessionSubject: $session->subject,
            )
            : null;
        $assistantReplyDurationMs = $this->elapsedMilliseconds($assistantReplyStartedAt);

        $assistantMessage = $assistantReply
            ? $session->messages()->create([
                'language_id' => $session->language_id,
                'reply_to_message_id' => $userMessage->id,
                'role' => MessageRole::Assistant,
                'content' => $assistantReply['assistant_reply'],
            ])
            : null;

        $response = [
            'session_id' => $session->id,
            'raw_transcript' => $transcription['text'],
            'transcript_confidence' => $transcriptConfidence,
            'interpreted_text' => $interpretation['interpreted_text'],
            'assistant_reply' => $assistantReply['assistant_reply'] ?? '',
            'audio_path' => $transcription['audio_path'],
            'session_language_id' => $session->language_id,
            'speaker_type' => $speakerVerification['speaker_type']->value,
            'speaker_confidence' => $speakerVerification['speaker_confidence'],
            'user_message' => $this->serializeMessage($userMessage),
            'assistant_message' => $assistantMessage ? $this->serializeMessage($assistantMessage) : null,
        ];

        if ($this->shouldExposeDebugPayload()) {
            $response['debug'] = [
                'transcription' => $transcription['raw_response'],
                'interpretation' => $interpretation['raw_response'],
                'speaker_verification' => $speakerVerification['raw_response'],
                'utterance_embedding' => $utteranceEmbedding['raw_response'],
                'assistant' => $assistantReply['raw_response'] ?? [
                    'skipped' => true,
                    'reason' => 'speaker_type_'.$speakerVerification['speaker_type']->value,
                ],
            ];
        }

        TrainingDebugLogger::pipeline([
            'mode' => 'training',
            'session_id' => $session->id,
            'speaker_type' => $speakerVerification['speaker_type'],
            'transcription_ms' => $transcriptionDurationMs,
            'speaker_verification_ms' => $speakerVerificationDurationMs,
            'utterance_embedding_ms' => $utteranceEmbeddingDurationMs,
            'interpretation_ms' => $interpretationDurationMs,
            'assistant_reply_ms' => $assistantReplyDurationMs,
            'total_ms' => $this->elapsedMilliseconds($pipelineStartedAt),
            'transcription_failed' => false,
            'speaker_fallback' => (bool) Arr::get($speakerVerification['raw_response'], 'fallback', false),
            'utterance_embedding_skipped' => (bool) Arr::get($utteranceEmbedding['raw_response'], 'skipped', false),
            'interpretation_skipped' => (bool) Arr::get($interpretation['raw_response'], 'skipped', false),
            'interpretation_fallback' => (bool) Arr::get($interpretation['raw_response'], 'fallback', false),
            'retrieval_used' => ((int) Arr::get($interpretation, 'retrieval_summary.examples_used', 0)) > 0,
            'retrieval_skipped' => (bool) Arr::get($interpretation['raw_response'], 'retrieval_skipped', false),
        ]);

        return $response;
    }

    private function resolveSession(?int $sessionId, ?int $userId, ?string $subject, ?int $languageId): Session
    {
        if ($sessionId !== null) {
            /** @var Session|null $session */
            $session = Session::query()->find($sessionId);

            if (! $session) {
                throw new RuntimeException('The selected training session could not be found.');
            }

            $updates = [];

            if (filled($subject) && blank($session->subject)) {
                $updates['subject'] = $subject;
            }

            $resolvedLanguageId = $languageId !== null
                ? $this->resolveLanguageService->forUser($userId, $languageId)
                : null;

            if ($resolvedLanguageId !== null && $session->language_id !== $resolvedLanguageId) {
                $updates['language_id'] = $resolvedLanguageId;
            } elseif ($session->language_id === null && $languageId === null) {
                $fallbackLanguageId = $this->resolveLanguageService->forUser($userId);

                if ($fallbackLanguageId !== null) {
                    $updates['language_id'] = $fallbackLanguageId;
                }
            }

            if ($updates !== []) {
                $session->forceFill($updates)->save();
            }

            return $session;
        }

        return Session::query()->create([
            'user_id' => $userId,
            'language_id' => $this->resolveLanguageService->forUser($userId, $languageId),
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
                'content' => $this->historyContentFor($message),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeMessage(Message $message): array
    {
        $metadata = is_array($message->metadata) ? $message->metadata : null;

        return [
            'id' => $message->id,
            'session_id' => $message->session_id,
            'language_id' => $message->language_id,
            'reply_to_message_id' => $message->reply_to_message_id,
            'role' => $message->role->value,
            'created_at' => $message->created_at?->toIso8601String(),
            'content' => $message->content,
            'raw_transcript' => $message->raw_transcript,
            'interpreted_text' => $message->interpreted_text,
            'audio_path' => $message->audio_path,
            'speaker_type' => $message->speaker_type?->value,
            'speaker_confidence' => $message->speaker_confidence,
            'voice_profile_id' => $message->voice_profile_id,
            'is_corrected' => $message->is_corrected,
            'confirmation_type' => $message->trainingExample?->confirmation_type?->value,
            'transcript_confidence' => $this->transcriptConfidenceFromMessage($message),
            'metadata' => $metadata,
            ...ConversationTurnMeta::speakerVerificationFields($metadata),
            ...ConversationTurnMeta::retrievalFields($metadata),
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

    private function confirmationTypeFor(float $transcriptConfidence, ?float $speakerConfidence): TrainingExampleConfirmationType
    {
        if (
            $transcriptConfidence >= (float) config('training.acceptance.auto_accept_threshold', 0.85)
            && ($speakerConfidence ?? 0.0) >= (float) config('training.acceptance.auto_accept_speaker_threshold', 0.75)
        ) {
            return TrainingExampleConfirmationType::Accepted;
        }

        return TrainingExampleConfirmationType::Pending;
    }

    private function transcriptConfidenceFromMessage(Message $message): ?float
    {
        if ($message->speaker_type !== SpeakerType::User) {
            return null;
        }

        $transcriptConfidence = is_array($message->trainingExample?->metadata)
            ? ($message->trainingExample->metadata['transcript_confidence'] ?? null)
            : null;

        if (! is_numeric($transcriptConfidence)) {
            return null;
        }

        return max(0.0, min(1.0, (float) $transcriptConfidence));
    }

    private function historyContentFor(Message $message): string
    {
        return match ($message->speaker_type) {
            SpeakerType::Other => 'Other speaker: '.$message->content,
            SpeakerType::Unknown => 'Unknown speaker: '.$message->content,
            default => $message->content,
        };
    }

    private function interpretationSkipReason(string $rawTranscript, float $preInterpretationConfidence): ?string
    {
        if (mb_strlen(trim($rawTranscript)) < (int) config('training.pipeline.min_characters_for_interpretation', 5)) {
            return 'very_short_transcript';
        }

        if ($preInterpretationConfidence < (float) config('training.pipeline.min_confidence_for_interpretation', 0.45)) {
            return 'low_transcript_confidence';
        }

        return null;
    }

    /**
     * @return array{id: int|null, code: string|null}
     */
    private function resolveTranscriptionLanguage(?int $requestedLanguageId, Session $session, ?int $userId): array
    {
        $resolvedLanguageId = $requestedLanguageId
            ?? $session->language_id
            ?? $this->resolveLanguageService->forUser($userId);

        if ($resolvedLanguageId === null) {
            return [
                'id' => null,
                'code' => null,
            ];
        }

        /** @var Language|null $language */
        $language = Language::query()
            ->select(['id', 'code'])
            ->find($resolvedLanguageId);

        return [
            'id' => $language?->id ?? $resolvedLanguageId,
            'code' => $language?->code,
        ];
    }

    private function elapsedMilliseconds(float $startedAt): int
    {
        return (int) round((microtime(true) - $startedAt) * 1000);
    }

    private function shouldExposeDebugPayload(): bool
    {
        return app()->environment('local') || app()->runningUnitTests();
    }
}
