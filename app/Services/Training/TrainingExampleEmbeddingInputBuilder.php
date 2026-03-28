<?php

namespace App\Services\Training;

use App\Models\TrainingExample;

class TrainingExampleEmbeddingInputBuilder
{
    public function build(TrainingExample $trainingExample): string
    {
        $trainingExample->loadMissing('message.session');

        $message = $trainingExample->message;
        $messageMetadata = is_array($message?->metadata) ? $message->metadata : [];
        $trainingMetadata = is_array($trainingExample->metadata) ? $trainingExample->metadata : [];

        $sections = array_filter([
            $this->section('Raw Transcript', $message?->raw_transcript),
            $this->section('Interpreted Text', $message?->interpreted_text),
            $this->section('Canonical Meaning', $message?->content),
            $message?->is_corrected ? $this->section('User Correction', $message?->content) : null,
            $this->section('Session Subject', $message?->session?->subject),
            $this->section('Context Profile Terms', $this->resolveContextProfileTerms($messageMetadata, $trainingMetadata)),
            $this->section('Context Profile ID', $messageMetadata['context_profile_id'] ?? $trainingMetadata['context_profile_id'] ?? null),
            $this->section('Training Notes', $trainingExample->notes),
        ]);

        return implode("\n\n", $sections);
    }

    private function section(string $label, mixed $value): ?string
    {
        $normalizedValue = $this->normalize($value);

        if ($normalizedValue === null) {
            return null;
        }

        return sprintf("%s:\n%s", $label, $normalizedValue);
    }

    private function resolveContextProfileTerms(array $messageMetadata, array $trainingMetadata): string|array|null
    {
        return $messageMetadata['context_profile_terms']
            ?? $trainingMetadata['context_profile_terms']
            ?? $messageMetadata['context_terms']
            ?? $trainingMetadata['context_terms']
            ?? null;
    }

    private function normalize(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = collect($value)
                ->map(fn (mixed $item): string => trim((string) $item))
                ->filter()
                ->implode(', ');
        }

        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        return preg_replace("/\r\n?/", "\n", $value);
    }
}
