<?php

return [
    'service_url' => env(
        'SPEAKER_VERIFICATION_SERVICE_URL',
        env('LARAVEL_SAIL')
            ? 'http://speaker-verification:8010'
            : 'http://127.0.0.1:8010',
    ),
    'timeout' => (int) env('SPEAKER_VERIFICATION_TIMEOUT', 20),
    'connect_timeout' => (int) env('SPEAKER_VERIFICATION_CONNECT_TIMEOUT', 5),
    'embedding_dimensions' => (int) env('SPEAKER_VERIFICATION_EMBEDDING_DIMENSIONS', 192),
    'user_threshold' => (float) env('SPEAKER_VERIFICATION_USER_THRESHOLD', 0.78),
    'unknown_threshold' => (float) env('SPEAKER_VERIFICATION_UNKNOWN_THRESHOLD', 0.58),
    'sample_target_count' => (int) env('SPEAKER_VERIFICATION_SAMPLE_TARGET_COUNT', 5),
    'audio' => [
        'disk' => env('SPEAKER_VERIFICATION_AUDIO_DISK', env('TRAINING_AUDIO_DISK', 'local')),
        'directory' => env('SPEAKER_VERIFICATION_AUDIO_DIRECTORY', 'voice-enrollment'),
    ],
];
