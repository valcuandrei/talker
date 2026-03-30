/**
 * @param {{ canonicalText?: string | null, interpretedText?: string | null, rawTranscript?: string | null, isCorrected?: boolean }} turn
 * @returns {string}
 */
export function getSpeakAloudText(turn) {
    const correctedMeaning = typeof turn.canonicalText === 'string' ? turn.canonicalText.trim() : '';
    const interpretedMeaning = typeof turn.interpretedText === 'string' ? turn.interpretedText.trim() : '';
    const rawTranscript = typeof turn.rawTranscript === 'string' ? turn.rawTranscript.trim() : '';

    if (turn.isCorrected && correctedMeaning !== '') {
        return correctedMeaning;
    }

    if (interpretedMeaning !== '') {
        return interpretedMeaning;
    }

    return rawTranscript;
}

/**
 * @param {{ languageId?: number | null }} turn
 * @param {Array<{ id: number, code: string }>} [languages=[]]
 * @param {string | null} [fallbackLanguageCode=null]
 * @returns {string | null}
 */
export function getSpeakAloudLanguageCode(turn, languages = [], fallbackLanguageCode = null) {
    const turnLanguage = languages.find((language) => language.id === turn.languageId);

    if (turnLanguage?.code) {
        return turnLanguage.code;
    }

    return fallbackLanguageCode;
}
