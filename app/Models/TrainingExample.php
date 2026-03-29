<?php

namespace App\Models;

use App\SpeakerType;
use App\TrainingExampleConfirmationType;
use Database\Factories\TrainingExampleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'message_id',
    'language_id',
    'notes',
    'metadata',
    'confirmation_type',
    'embedding_input',
    'embedding',
])]
class TrainingExample extends Model
{
    /** @use HasFactory<TrainingExampleFactory> */
    use HasFactory;

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    public function language(): BelongsTo
    {
        return $this->belongsTo(Language::class);
    }

    public function scopeCorrected(Builder $query): Builder
    {
        return $query->where('confirmation_type', TrainingExampleConfirmationType::Corrected);
    }

    public function scopeTrustedMemory(Builder $query): Builder
    {
        return $query
            ->whereIn('confirmation_type', [
                TrainingExampleConfirmationType::Accepted->value,
                TrainingExampleConfirmationType::Corrected->value,
            ])
            ->whereHas('message', fn (Builder $query): Builder => $query->where('speaker_type', SpeakerType::User->value));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'language_id' => 'integer',
            'confirmation_type' => TrainingExampleConfirmationType::class,
            'embedding' => 'array',
        ];
    }
}
