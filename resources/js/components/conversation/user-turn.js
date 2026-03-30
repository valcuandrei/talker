export const USER_TURN_TABS = {
    raw: 'Raw transcript',
    understood: 'What I understood',
    meant: 'What I meant',
};

export function isLowTranscriptConfidence(transcriptConfidence, threshold = 0.72) {
    return typeof transcriptConfidence === 'number' && transcriptConfidence < threshold;
}

export function isSpeakerUncertain(decisionScore, userThreshold, unknownThreshold, boundary = 0.03) {
    if (
        typeof decisionScore !== 'number'
        || typeof userThreshold !== 'number'
        || typeof unknownThreshold !== 'number'
    ) {
        return false;
    }

    return Math.abs(decisionScore - userThreshold) <= boundary
        || Math.abs(decisionScore - unknownThreshold) <= boundary;
}

export function retrievalSourceLabel(retrievalSource) {
    if (retrievalSource === 'both') {
        return 'text + audio';
    }

    if (retrievalSource === 'text') {
        return 'text';
    }

    if (retrievalSource === 'audio') {
        return 'audio';
    }

    return null;
}
