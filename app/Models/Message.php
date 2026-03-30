<?php

namespace App\Models;

use App\MessageRole;
use App\SpeakerType;
use Database\Factories\MessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model as EloquentModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'session_id',
    'language_id',
    'reply_to_message_id',
    'role',
    'content',
    'raw_transcript',
    'interpreted_text',
    'audio_path',
    'speaker_type',
    'speaker_confidence',
    'voice_profile_id',
    'utterance_embedding',
    'is_corrected',
    'metadata',
])]
class Message extends EloquentModel
{
    /** @use HasFactory<MessageFactory> */
    use HasFactory;

    public function session(): BelongsTo
    {
        return $this->belongsTo(Session::class);
    }

    public function language(): BelongsTo
    {
        return $this->belongsTo(Language::class);
    }

    public function replyToMessage(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'reply_to_message_id');
    }

    public function assistantReply(): HasOne
    {
        return $this->hasOne(Message::class, 'reply_to_message_id')
            ->where('role', MessageRole::Assistant);
    }

    public function trainingExample(): HasOne
    {
        return $this->hasOne(TrainingExample::class);
    }

    public function voiceProfile(): BelongsTo
    {
        return $this->belongsTo(VoiceProfile::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => MessageRole::class,
            'language_id' => 'integer',
            'speaker_type' => SpeakerType::class,
            'speaker_confidence' => 'float',
            'utterance_embedding' => 'array',
            'metadata' => 'array',
            'is_corrected' => 'boolean',
        ];
    }
}
