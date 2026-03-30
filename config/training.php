<?php

return [
    'transcription' => [
        'provider' => env('TRAINING_TRANSCRIPTION_PROVIDER', 'openai'),
        'model' => env('TRAINING_TRANSCRIPTION_MODEL', env('OPENAI_TRANSCRIBE_MODEL', 'gpt-4o-transcribe')),
        'language' => env('TRAINING_TRANSCRIPTION_LANGUAGE', 'en'),
        'timeout' => (int) env('TRAINING_TRANSCRIPTION_TIMEOUT', 60),
    ],
    'interpretation' => [
        'provider' => env('TRAINING_INTERPRETATION_PROVIDER', 'openai'),
        'model' => env('TRAINING_INTERPRETATION_MODEL', env('OPENAI_MODEL', 'gpt-4.1-mini')),
        'timeout' => (int) env('TRAINING_INTERPRETATION_TIMEOUT', 60),
    ],
    'reply' => [
        'provider' => env('TRAINING_REPLY_PROVIDER', env('TRAINING_ASSISTANT_PROVIDER', 'openai')),
        'model' => env('TRAINING_REPLY_MODEL', env('TRAINING_ASSISTANT_MODEL', env('OPENAI_MODEL', 'gpt-4.1-mini'))),
        'timeout' => (int) env('TRAINING_REPLY_TIMEOUT', env('TRAINING_ASSISTANT_TIMEOUT', 60)),
    ],
    'acceptance' => [
        'auto_accept_threshold' => (float) env('TRAINING_AUTO_ACCEPT_THRESHOLD', 0.85),
        'auto_accept_speaker_threshold' => (float) env(
            'TRAINING_AUTO_ACCEPT_SPEAKER_THRESHOLD',
            ((float) env('SPEAKER_VERIFICATION_USER_THRESHOLD', 0.70)) + 0.05,
        ),
        'confidence_estimator' => [
            'empty_score' => (float) env('TRAINING_CONFIDENCE_EMPTY_SCORE', 0.05),
            'base_score' => (float) env('TRAINING_CONFIDENCE_BASE_SCORE', 0.78),
            'very_short_penalty' => (float) env('TRAINING_CONFIDENCE_VERY_SHORT_PENALTY', 0.24),
            'short_penalty' => (float) env('TRAINING_CONFIDENCE_SHORT_PENALTY', 0.12),
            'odd_phrase_penalty' => (float) env('TRAINING_CONFIDENCE_ODD_PHRASE_PENALTY', 0.18),
            'high_similarity_bonus' => (float) env('TRAINING_CONFIDENCE_HIGH_SIMILARITY_BONUS', 0.12),
            'medium_similarity_bonus' => (float) env('TRAINING_CONFIDENCE_MEDIUM_SIMILARITY_BONUS', 0.05),
            'low_similarity_penalty' => (float) env('TRAINING_CONFIDENCE_LOW_SIMILARITY_PENALTY', 0.14),
            'very_low_similarity_penalty' => (float) env('TRAINING_CONFIDENCE_VERY_LOW_SIMILARITY_PENALTY', 0.26),
            'high_retrieval_similarity_bonus' => (float) env('TRAINING_CONFIDENCE_HIGH_RETRIEVAL_SIMILARITY_BONUS', 0.08),
            'medium_retrieval_similarity_bonus' => (float) env('TRAINING_CONFIDENCE_MEDIUM_RETRIEVAL_SIMILARITY_BONUS', 0.04),
            'low_retrieval_similarity_penalty' => (float) env('TRAINING_CONFIDENCE_LOW_RETRIEVAL_SIMILARITY_PENALTY', 0.08),
            'punctuation_bonus' => (float) env('TRAINING_CONFIDENCE_PUNCTUATION_BONUS', 0.03),
        ],
    ],
    'pipeline' => [
        'retry_delay_ms' => (int) env('TRAINING_PIPELINE_RETRY_DELAY_MS', 200),
        'transcription_retry_attempts' => (int) env('TRAINING_TRANSCRIPTION_RETRY_ATTEMPTS', 2),
        'interpretation_retry_attempts' => (int) env('TRAINING_INTERPRETATION_RETRY_ATTEMPTS', 2),
        'embedding_retry_attempts' => (int) env('TRAINING_EMBEDDINGS_RETRY_ATTEMPTS', 2),
        'min_confidence_for_interpretation' => (float) env('TRAINING_MIN_CONFIDENCE_FOR_INTERPRETATION', 0.45),
        'min_characters_for_interpretation' => (int) env('TRAINING_MIN_CHARACTERS_FOR_INTERPRETATION', 5),
    ],
    'embeddings' => [
        'provider' => env('TRAINING_EMBEDDINGS_PROVIDER', env('AI_DEFAULT_FOR_EMBEDDINGS', env('AI_DEFAULT_PROVIDER', 'openai'))),
        'model' => env('TRAINING_EMBEDDINGS_MODEL'),
        'dimensions' => (int) env('TRAINING_EMBEDDINGS_DIMENSIONS', 1536),
        'timeout' => (int) env('TRAINING_EMBEDDINGS_TIMEOUT', 30),
        'cache' => filter_var(env('TRAINING_EMBEDDINGS_CACHE', true), FILTER_VALIDATE_BOOL),
        'default_limit' => (int) env('TRAINING_EMBEDDINGS_DEFAULT_LIMIT', 5),
        'min_similarity' => (float) env('TRAINING_EMBEDDINGS_MIN_SIMILARITY', 0.6),
        'min_query_characters' => (int) env('TRAINING_EMBEDDINGS_MIN_QUERY_CHARACTERS', 6),
    ],
    'utterance_embeddings' => [
        'dimensions' => (int) env('TRAINING_UTTERANCE_EMBEDDINGS_DIMENSIONS', 768),
        'audio_limit' => (int) env('TRAINING_UTTERANCE_EMBEDDINGS_AUDIO_LIMIT', 3),
        'min_similarity' => (float) env('TRAINING_UTTERANCE_EMBEDDINGS_MIN_SIMILARITY', 0.55),
        'index_lists' => (int) env('TRAINING_UTTERANCE_EMBEDDINGS_INDEX_LISTS', 50),
    ],
    'audio' => [
        'disk' => env('TRAINING_AUDIO_DISK', 'local'),
        'directory' => env('TRAINING_AUDIO_DIRECTORY', 'training-recordings'),
    ],
    'speaker_verification' => [
        'debug' => filter_var(env('TRAINING_SPEAKER_DEBUG', false), FILTER_VALIDATE_BOOL),
    ],
];
