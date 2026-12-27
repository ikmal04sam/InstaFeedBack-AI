<?php

namespace App\Services;

use InvalidArgumentException;

final class SystemUsabilityScale
{
    // John Brooke (1996), SUS: A "quick and dirty" usability scale. Preserve order and polarity.
    public const ITEMS = [
        'I think that I would like to use this system frequently.',
        'I found the system unnecessarily complex.',
        'I thought the system was easy to use.',
        'I think that I would need the support of a technical person to be able to use this system.',
        'I found the various functions in this system were well integrated.',
        'I thought there was too much inconsistency in this system.',
        'I would imagine that most people would learn to use this system very quickly.',
        'I found the system very cumbersome to use.',
        'I felt very confident using the system.',
        'I needed to learn a lot of things before I could get going with this system.',
    ];

    public static function score(array $answers): float
    {
        if (! array_is_list($answers) || count($answers) !== count(self::ITEMS)) {
            throw new InvalidArgumentException('All ten SUS answers are required.');
        }
        $sum = 0;
        foreach ($answers as $i => $answer) {
            if (! in_array($answer, [1, 2, 3, 4, 5, '1', '2', '3', '4', '5'], true)) {
                throw new InvalidArgumentException('SUS responses must be integers from 1 to 5.');
            }
            $sum += $i % 2 === 0 ? (int) $answer - 1 : 5 - (int) $answer;
        }

        return $sum * 2.5;
    }

    public static function summary(iterable $responses): array
    {
        $scores = collect($responses)->map(fn ($answers) => self::score($answers['sus']))->sort()->values();
        $bins = array_fill(0, 5, 0);
        foreach ($scores as $score) {
            $bins[min(4, (int) floor($score / 20))]++;
        }

        return [
            'count' => $scores->count(),
            'mean' => $scores->isEmpty() ? null : round($scores->avg(), 2),
            'median' => $scores->median(),
            'scores' => $scores->all(),
            'distribution' => array_combine(['0 to <20', '20 to <40', '40 to <60', '60 to <80', '80 to 100'], $bins),
        ];
    }
}
