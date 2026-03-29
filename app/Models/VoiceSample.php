<?php

namespace App\Models;

use Database\Factories\VoiceSampleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'voice_profile_id',
    'audio_path',
    'embedding',
    'duration_ms',
    'metadata',
])]
class VoiceSample extends Model
{
    /** @use HasFactory<VoiceSampleFactory> */
    use HasFactory;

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
            'embedding' => 'array',
            'duration_ms' => 'integer',
            'metadata' => 'array',
        ];
    }
}
