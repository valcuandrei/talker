<?php

use App\Services\Training\TranscriptConfidenceEstimator;

it('uses provider confidence when present', function () {
    $score = app(TranscriptConfidenceEstimator::class)->resolve(
        providerConfidence: 0.42,
        rawTranscript: 'Of course, but I do not want it to fall.',
        interpretedText: 'Of course, but I do not want it to sound desperate.',
    );

    expect($score)->toBe(0.42);
});

it('returns a heuristic score when provider confidence is unavailable', function () {
    $score = app(TranscriptConfidenceEstimator::class)->resolve(
        providerConfidence: null,
        rawTranscript: 'Of course, but I do not want it to fall.',
        interpretedText: 'Of course, but I do not want it to sound desperate.',
    );

    expect($score)->toBeFloat()->toBeGreaterThanOrEqual(0.0)->toBeLessThanOrEqual(1.0);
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
