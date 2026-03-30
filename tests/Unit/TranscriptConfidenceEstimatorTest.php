<?php

use App\Services\Training\TranscriptConfidenceEstimator;

it('uses provider confidence when present', function () {
    $score = app(TranscriptConfidenceEstimator::class)->resolve(
        providerConfidence: 0.42,
        rawTranscript: 'Of course, but I do not want it to fall.',
        interpretedText: 'Of course, but I do not want it to sound desperate.',
        retrievalSimilarity: 0.98,
    );

    expect($score)->toBe(0.42);
});

it('returns 1.0 for the typed fallback path', function () {
    $score = app(TranscriptConfidenceEstimator::class)->resolve(
        providerConfidence: 1.0,
        rawTranscript: 'pest e two e',
        interpretedText: 'pest-e2e',
    );

    expect($score)->toBe(1.0);
});

it('returns a heuristic score when provider confidence is unavailable', function () {
    $score = app(TranscriptConfidenceEstimator::class)->resolve(
        providerConfidence: null,
        rawTranscript: 'Of course, but I do not want it to fall.',
        interpretedText: 'Of course, but I do not want it to sound desperate.',
    );

    expect($score)->toBeFloat()->toBeGreaterThanOrEqual(0.0)->toBeLessThanOrEqual(1.0);
});

it('boosts heuristic confidence when trusted retrieval is a strong match', function () {
    $estimator = app(TranscriptConfidenceEstimator::class);

    $withoutRetrieval = $estimator->estimate(
        'pest e two e',
        'pest-e2e',
    );

    $withRetrieval = $estimator->estimate(
        'pest e two e',
        'pest-e2e',
        0.92,
    );

    expect($withRetrieval)->toBeGreaterThan($withoutRetrieval);
});

it('scores an obviously poor transcript lower than a clean transcript', function () {
    $estimator = app(TranscriptConfidenceEstimator::class);

    $cleanScore = $estimator->estimate(
        'Of course, but I do not want it to sound desperate.',
        'Of course, but I do not want it to sound desperate.',
    );

    $poorScore = $estimator->estimate(
        'uh uh x qqq fall fall',
        'Of course, but I do not want it to sound desperate.',
    );

    expect($cleanScore)->toBeGreaterThan($poorScore);
    expect($cleanScore)->toBeGreaterThanOrEqual(0.8);
    expect($poorScore)->toBeLessThanOrEqual(0.6);
});
