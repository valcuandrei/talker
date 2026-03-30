import test from 'node:test';
import assert from 'node:assert/strict';
import { USER_TURN_TABS, isLowTranscriptConfidence, isSpeakerUncertain, retrievalSourceLabel } from './user-turn.js';

test('tab labels stay human friendly and consistent', () => {
    assert.deepEqual(USER_TURN_TABS, {
        raw: 'Raw transcript',
        understood: 'What I understood',
        meant: 'What I meant',
    });
});

test('low transcript confidence helper flags low scores only', () => {
    assert.equal(isLowTranscriptConfidence(0.61), true);
    assert.equal(isLowTranscriptConfidence(0.84), false);
    assert.equal(isLowTranscriptConfidence(null), false);
});

test('speaker uncertainty helper flags scores near thresholds', () => {
    assert.equal(isSpeakerUncertain(0.779, 0.78, 0.58), true);
    assert.equal(isSpeakerUncertain(0.582, 0.78, 0.58), true);
    assert.equal(isSpeakerUncertain(0.91, 0.78, 0.58), false);
});

test('retrieval source label stays compact', () => {
    assert.equal(retrievalSourceLabel('text'), 'text');
    assert.equal(retrievalSourceLabel('audio'), 'audio');
    assert.equal(retrievalSourceLabel('both'), 'text + audio');
    assert.equal(retrievalSourceLabel(null), null);
});
