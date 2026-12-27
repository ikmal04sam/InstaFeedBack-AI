<?php

namespace App\Services;

use RuntimeException;

class FeedbackChecks
{
    // Numeric conflicts and invented attributions can be checked without asking the model to grade itself.
    public function inspect(array $result, array $grade, string $essay, array $evidence, array $references, bool $withGuidance): array
    {
        $warnings = [];
        $scores = [];
        foreach ($grade['rubric']['components'] as $component) {
            $scores[strtolower($component['name'])] = $component['score'];
            $text = $component['feedback'];
            if (preg_match_all('~(?:^\s*|\b(?:you scored|your score is|this component scores|score:)\s+)(\d{1,3})\s*(?:/|out of)\s*20(?=\s*(?:$|[.,:;()-]))~i', $text, $matches)) {
                foreach ($matches[1] as $score) {
                    if ((int) $score !== $component['score']) {
                        throw new RuntimeException('Conflicting component marks.');
                    }
                }
            }
        }
        $notes = [...$result['feedback'], ...$result['suggestions'], ...$result['structure_feedback'], ...$result['vocabulary_feedback'],
            $result['cefr']['explanation'], ...array_column($grade['rubric']['components'], 'feedback')];
        foreach ($notes as $text) {
            preg_match_all('~\b(overall|total|language|organisation|organization|task fulfil+ment)(?: score| mark)?\s*(?:is|of|:|=)?\s*(\d{1,3})\s*(?:/|out of)\s*(20|40|60)\b~i', $text, $matches, PREG_SET_ORDER);
            foreach ($matches as $match) {
                $label = str_replace(['organization', 'fulfillment'], ['organisation', 'fulfilment'], strtolower($match[1]));
                $total = in_array($label, ['overall', 'total'], true);
                $expected = $total ? $grade['score'] : ($scores[$label] ?? null);
                if ($expected !== (int) $match[2] || ($total ? $grade['score_max'] : 20) !== (int) $match[3]) {
                    throw new RuntimeException('Feedback contradicts recorded marks.');
                }
            }
            preg_match_all('~\b(?:you (?:wrote|write|said)|your (?:essay|draft) (?:says|states|reads))\s*[:,]?\s*["“]([^"”\r\n]{3,300})["”]~iu', $text, $quotes);
            foreach ($quotes[1] as $quote) {
                if (! str_contains($essay, trim($quote))) {
                    throw new RuntimeException('Unverified quotation attributed to the writer.');
                }
            }
        }
        if (count(array_filter($evidence)) < count($result['suggestions'])) {
            $warnings[] = 'Some suggestions have no matching excerpt. Check them against the full draft.';
        }
        if ($withGuidance && ! $references) {
            $warnings[] = 'No source details were available for this review.';
        }
        if ($grade['rubric']['provisional']) {
            $warnings[] = 'No assignment question was provided. Task fulfilment was not assessed.';
        }

        return ['matched' => count(array_filter($evidence)), 'suggestions' => count($evidence), 'warnings' => $warnings];
    }
}
