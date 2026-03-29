<?php

namespace App\Models;

use Database\Factories\VoiceProfileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id',
    'name',
    'is_active',
    'embedding_input',
    'embedding',
    'sample_count',
    'metadata',
])]
class VoiceProfile extends Model
{
    /** @use HasFactory<VoiceProfileFactory> */
    use HasFactory;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function voiceSamples(): HasMany
    {
        return $this->hasMany(VoiceSample::class)->orderByDesc('id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'embedding' => 'array',
            'sample_count' => 'integer',
            'metadata' => 'array',
        ];
    }
}
