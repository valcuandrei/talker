<?php

namespace App\Models;

use App\MessageRole;
use Database\Factories\MessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model as EloquentModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'session_id',
    'reply_to_message_id',
    'role',
    'content',
    'raw_transcript',
    'interpreted_text',
    'audio_path',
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

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => MessageRole::class,
            'metadata' => 'array',
            'is_corrected' => 'boolean',
        ];
    }
}
