import test from 'node:test';
import assert from 'node:assert/strict';
import { getSpeakAloudLanguageCode, getSpeakAloudText } from './tts.js';

test('corrected meaning is preferred over interpreted meaning and raw transcript', () => {
    const turn = {
        canonicalText: 'What I meant',
        interpretedText: 'What I understood',
        rawTranscript: 'raw transcript',
        isCorrected: true,
    };

    assert.equal(getSpeakAloudText(turn), 'What I meant');
});

test('interpreted meaning is preferred over raw transcript when there is no correction', () => {
    const turn = {
        canonicalText: 'What I understood',
        interpretedText: 'What I understood',
        rawTranscript: 'raw transcript',
        isCorrected: false,
    };

    assert.equal(getSpeakAloudText(turn), 'What I understood');
});

test('raw transcript is used as the final fallback', () => {
    const turn = {
        canonicalText: '',
        interpretedText: '',
        rawTranscript: 'raw transcript',
        isCorrected: false,
    };

    assert.equal(getSpeakAloudText(turn), 'raw transcript');
});

test('turn language code is preferred over the fallback session language', () => {
    const turn = {
        languageId: 2,
    };
    const languages = [
        { id: 1, code: 'en' },
        { id: 2, code: 'ro' },
    ];

    assert.equal(getSpeakAloudLanguageCode(turn, languages, 'en'), 'ro');
});

test('fallback language is returned when the turn has no language', () => {
    const turn = {
        languageId: null,
    };

    assert.equal(getSpeakAloudLanguageCode(turn, [], 'en'), 'en');
});
