<?php

namespace App\Services;

use App\Models\User;

class WritingInsights
{
    public function forWriter(User $writer, ?int $scale): array
    {
        $reviews = $writer->essays()->where('score_max', $scale)->where('word_count', '>', 0)
            ->latest()->orderByDesc('id')->limit(6)
            ->get(['id', 'word_count', 'analysis', 'created_at'])
            ->filter(fn ($e) => is_array($e->analysis['grammar']['issues'] ?? null))
            ->reverse()->values();
        $rules = [];
        $history = [];
        $components = [];
        foreach ($reviews as $review) {
            $issues = $review->analysis['grammar']['issues'];
            $history[] = ['id' => $review->id, 'date' => $review->created_at->format('M j'),
                'rate' => round(100 * count($issues) / $review->word_count, 2)];
            foreach ($review->analysis['rubric']['components'] ?? [] as $key => $component) {
                $components[$key]['name'] = $component['name'];
                $components[$key]['scores'][] = $component['score'];
            }
            foreach ($issues as $issue) {
                $rule = $issue['rule_id'] ?? null;
                if (! $rule) {
                    continue;
                }
                $rules[$rule]['example'] = [
                    'id' => $review->id, 'text' => mb_substr($issue['text'] ?? '', 0, 100),
                    'message' => $issue['message'], 'replacement' => $issue['replacements'][0] ?? null,
                    'type' => $issue['type'] ?? 'grammar',
                ];
                $rules[$rule]['counts'][$review->id] = ($rules[$rule]['counts'][$review->id] ?? 0) + 1;
            }
        }
        $patterns = [];
        foreach ($rules as $rule => $data) {
            if (count($data['counts']) < 2) {
                continue;
            }
            $example = $data['example'];
            [$label,$exercise] = $this->practice(strtoupper($rule.' '.$example['type']));
            $rates = $reviews->map(fn ($review) => round(100 * ($data['counts'][$review->id] ?? 0) / $review->word_count, 2))->all();
            $patterns[] = ['rule' => $rule, 'label' => $label, 'exercise' => $exercise, 'example' => $example,
                'reviews' => count($data['counts']), 'rates' => $rates];
        }
        usort($patterns, fn ($a, $b) => [$b['reviews'], array_sum($b['rates'])] <=> [$a['reviews'], array_sum($a['rates'])]);
        $averages = [];
        foreach ($components as $component) {
            $averages[] = ['name' => $component['name'], 'mean' => round(array_sum($component['scores']) / count($component['scores']), 1)];
        }

        $patterns = array_slice($patterns, 0, 3);

        return ['history' => $history, 'components' => $averages, 'patterns' => $patterns,
            'practice' => app(PracticeSession::class)->next($writer, $patterns)];
    }

    private function practice(string $rule): array
    {
        return match (true) {
            str_contains($rule, 'AGREEMENT'), str_contains($rule, 'SVA'), str_contains($rule, 'SUBJECT_VERB'), str_contains($rule, 'PLURAL_VERB'),str_contains($rule, 'PLURAL_SUBJECT'),str_contains($rule, 'HE_VERB') => ['Subject–verb agreement', 'Underline the subject of three sentences. Change each subject from singular to plural and adjust the verb.'],
            str_contains($rule, 'ARTICLE'), str_contains($rule, 'A_VS_AN') => ['Articles', 'Choose three nouns from your draft. Explain why each needs a, an, the or no article.'],
            str_contains($rule, 'SPELL'), str_contains($rule, 'MORFOLOGIK') => ['Spelling', 'Check the flagged word in context. Write it from memory in two new sentences, then check your spelling.'],
            str_contains($rule, 'PUNCT'),str_contains($rule, 'COMMA') => ['Punctuation', 'Read the sentence aloud. Mark its clauses and check the punctuation between them.'],
            str_contains($rule, 'TENSE') => ['Verb tense', 'Mark each time reference, then match the surrounding verbs to that time.'],
            str_contains($rule, 'UPPERCASE'),str_contains($rule, 'CASING') => ['Capitalisation', 'Check sentence openings and proper names in your next paragraph.'],
            default => ['Sentence review', 'Rewrite the flagged sentence using the explanation. Apply the same rule in a second example and check both.'],
        };
    }
}
