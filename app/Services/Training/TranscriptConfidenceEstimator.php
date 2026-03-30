<?php

namespace App\Services\Training;

class TranscriptConfidenceEstimator
{
    public function resolve(
        ?float $providerConfidence,
        string $rawTranscript,
        ?string $interpretedText = null,
        ?float $retrievalSimilarity = null,
    ): float {
        if ($providerConfidence !== null) {
            return $this->normalizeScore($providerConfidence);
        }

        return $this->estimate($rawTranscript, $interpretedText, $retrievalSimilarity);
    }

    public function estimate(string $rawTranscript, ?string $interpretedText = null, ?float $retrievalSimilarity = null): float
    {
        $normalizedRawTranscript = $this->normalizeText($rawTranscript);

        if ($normalizedRawTranscript === '') {
            return $this->config('empty_score', 0.05);
        }

        $score = $this->config('base_score', 0.78);
        $rawTokens = $this->tokens($normalizedRawTranscript);
        $tokenCount = count($rawTokens);

        if ($tokenCount <= 1) {
            $score -= $this->config('very_short_penalty', 0.24);
        } elseif ($tokenCount <= 3) {
            $score -= $this->config('short_penalty', 0.12);
        }

        $score -= $this->oddPhrasePenalty($rawTranscript, $rawTokens);

        if (preg_match('/[.?!]\s*$/', trim($rawTranscript)) === 1) {
            $score += $this->config('punctuation_bonus', 0.03);
        }

        $normalizedInterpretedText = $this->normalizeText((string) $interpretedText);

        if ($normalizedInterpretedText !== '') {
            $similarity = $this->lexicalSimilarity($normalizedRawTranscript, $normalizedInterpretedText);

            if ($similarity >= 0.9) {
                $score += $this->config('high_similarity_bonus', 0.12);
            } elseif ($similarity >= 0.72) {
                $score += $this->config('medium_similarity_bonus', 0.05);
            } elseif ($similarity < 0.25) {
                $score -= $this->config('very_low_similarity_penalty', 0.26);
            } elseif ($similarity < 0.45) {
                $score -= $this->config('low_similarity_penalty', 0.14);
            }
        }

        if (is_numeric($retrievalSimilarity)) {
            $normalizedRetrievalSimilarity = $this->normalizeScore((float) $retrievalSimilarity);

            if ($normalizedRetrievalSimilarity >= 0.85) {
                $score += $this->config('high_retrieval_similarity_bonus', 0.08);
            } elseif ($normalizedRetrievalSimilarity >= 0.7) {
                $score += $this->config('medium_retrieval_similarity_bonus', 0.04);
            } elseif ($normalizedRetrievalSimilarity < 0.35) {
                $score -= $this->config('low_retrieval_similarity_penalty', 0.08);
            }
        }

        return $this->normalizeScore($score);
    }

    private function oddPhrasePenalty(string $rawTranscript, array $rawTokens): float
    {
        if ($rawTokens === []) {
            return $this->config('odd_phrase_penalty', 0.18);
        }

        $penalty = 0.0;
        $tokenCount = count($rawTokens);
        $singleCharacterTokenCount = count(array_filter($rawTokens, fn (string $token): bool => strlen($token) === 1));
        $singleCharacterTokenRatio = $singleCharacterTokenCount / max(1, $tokenCount);

        if ($singleCharacterTokenRatio >= 0.5) {
            $penalty += $this->config('odd_phrase_penalty', 0.18) / 2;
        }

        $mostFrequentTokenCount = max(array_count_values($rawTokens));

        if ($mostFrequentTokenCount / max(1, $tokenCount) >= 0.6) {
            $penalty += $this->config('odd_phrase_penalty', 0.18) / 2;
        }

        if (preg_match('/[^a-z0-9\s\'".,?!-]/i', $rawTranscript) === 1) {
            $penalty += $this->config('odd_phrase_penalty', 0.18) / 3;
        }

        return min($penalty, $this->config('odd_phrase_penalty', 0.18));
    }

    private function lexicalSimilarity(string $left, string $right): float
    {
        if ($left === '' || $right === '') {
            return 0.0;
        }

        similar_text($left, $right, $characterSimilarity);

        $leftTokens = $this->tokens($left);
        $rightTokens = $this->tokens($right);
        $intersectionCount = count(array_intersect($leftTokens, $rightTokens));
        $unionCount = count(array_unique([...$leftTokens, ...$rightTokens]));
        $tokenSimilarity = $unionCount > 0 ? $intersectionCount / $unionCount : 0.0;

        return (($characterSimilarity / 100) * 0.6) + ($tokenSimilarity * 0.4);
    }

    /**
     * @return array<int, string>
     */
    private function tokens(string $text): array
    {
        preg_match_all("/[a-z0-9']+/i", $text, $matches);

        return array_values(array_filter(array_map('strtolower', $matches[0] ?? [])));
    }

    private function normalizeText(string $text): string
    {
        $normalizedText = preg_replace('/\s+/', ' ', strtolower(trim($text)));

        return is_string($normalizedText) ? $normalizedText : '';
    }

    private function normalizeScore(float $score): float
    {
        return round(max(0.0, min(1.0, $score)), 2);
    }

    private function config(string $key, float $default): float
    {
        return (float) config("training.acceptance.confidence_estimator.{$key}", $default);
    }
}
