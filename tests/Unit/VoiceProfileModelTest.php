<?php

use App\Models\VoiceProfile;

it('casts speaker enrollment fields on voice profiles', function () {
    $voiceProfile = new VoiceProfile([
        'name' => 'My voice',
        'is_active' => 1,
        'embedding' => [0.11, 0.22, 0.33],
        'sample_count' => '3',
        'metadata' => ['source' => 'test'],
    ]);

    expect($voiceProfile->is_active)->toBeTrue();
    expect($voiceProfile->embedding)->toBe([0.11, 0.22, 0.33]);
    expect($voiceProfile->sample_count)->toBe(3);
    expect($voiceProfile->metadata)->toBe(['source' => 'test']);
});
