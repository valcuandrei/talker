<?php

namespace App\Services;

use App\Models\Language;
use App\Models\Message;
use App\Models\Session;
use App\SessionMode;
use App\Support\ConversationTurnMeta;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class LiveSessionData
{
    public function visibleSessionsQuery(?Authenticatable $user): Builder
    {
        return Session::query()
            ->where('mode', SessionMode::Conversation)
            ->when($user, function (Builder $query, Authenticatable $user): Builder {
                return $query->where(function (Builder $query) use ($user): void {
                    $query
                        ->where('user_id', $user->getAuthIdentifier())
                        ->orWhereNull('user_id');
                });
            });
    }

    public function findVisibleSession(int $sessionId, ?Authenticatable $user): Session
    {
        $session = $this->visibleSessionsQuery($user)
            ->with([
                'messages.trainingExample',
                'messages.language',
                'language',
            ])
            ->find($sessionId);

        if (! $session) {
            throw new NotFoundHttpException('The selected live session could not be found.');
        }

        return $session;
    }

    public function ensureVisibleSession(Session $session, ?Authenticatable $user): Session
    {
        return $this->findVisibleSession($session->id, $user);
    }

    /**
     * @param  Collection<int, Session>  $sessions
     * @return array<int, array<string, mixed>>
     */
    public function summaries(Collection $sessions): array
    {
        return $sessions
            ->map(fn (Session $session): array => $this->summary($session))
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(Session $session): array
    {
        $session->loadMissing([
            'messages.trainingExample',
            'language',
        ]);

        return [
            'id' => $session->id,
            'subject' => $session->subject,
            'language_id' => $session->language_id,
            'language' => $this->serializeLanguage($session->language),
            'turns_count' => $session->messages->count(),
            'saved_examples_count' => $session->messages->filter(fn (Message $message): bool => $message->trainingExample !== null)->count(),
            'last_message_preview' => $session->messages->last()?->content,
            'updated_at' => $session->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(Session $session): array
    {
        $session->loadMissing([
            'messages.trainingExample',
            'messages.language',
            'language',
        ]);

        return [
            'id' => $session->id,
            'subject' => $session->subject,
            'language_id' => $session->language_id,
            'language' => $this->serializeLanguage($session->language),
            'turns_count' => $session->messages->count(),
            'saved_examples_count' => $session->messages->filter(fn (Message $message): bool => $message->trainingExample !== null)->count(),
            'last_message_preview' => $session->messages->last()?->content,
            'updated_at' => $session->updated_at?->toIso8601String(),
            'turns' => $session->messages->map(fn (Message $message): array => [
                'id' => $message->id,
                'language_id' => $message->language_id,
                'language' => $this->serializeLanguage($message->language),
                'created_at' => $message->created_at?->toIso8601String(),
                'raw_transcript' => $message->raw_transcript,
                'interpreted_text' => $message->interpreted_text,
                'content' => $message->content,
                'audio_path' => $message->audio_path,
                'speaker_type' => $message->speaker_type?->value,
                'speaker_confidence' => $message->speaker_confidence,
                'voice_profile_id' => $message->voice_profile_id,
                'is_corrected' => $message->is_corrected,
                'confirmation_type' => $message->trainingExample?->confirmation_type?->value,
                'transcript_confidence' => $this->transcriptConfidenceFor($message),
                ...ConversationTurnMeta::speakerVerificationFields(is_array($message->metadata) ? $message->metadata : null),
                ...ConversationTurnMeta::retrievalFields(is_array($message->metadata) ? $message->metadata : null),
            ])->all(),
        ];
    }

    private function transcriptConfidenceFor(Message $message): ?float
    {
        $transcriptConfidence = is_array($message->trainingExample?->metadata)
            ? ($message->trainingExample->metadata['transcript_confidence'] ?? null)
            : null;

        if (! is_numeric($transcriptConfidence)) {
            return null;
        }

        return max(0.0, min(1.0, (float) $transcriptConfidence));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function serializeLanguage(?Language $language): ?array
    {
        if (! $language) {
            return null;
        }

        return [
            'id' => $language->id,
            'code' => $language->code,
            'name' => $language->name,
            'native_name' => $language->native_name,
            'flag_emoji' => $language->flag_emoji,
        ];
    }
}
