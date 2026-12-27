<?php

namespace App\Services;

use Illuminate\Support\Collection;

class AssessmentMetrics
{
    public function scores(Collection $pairs, string $mode): array
    {
        $mse = $pairs->avg(fn ($row) => $row[$mode]['error'] ** 2);
        // For quadratic weights the scale factor cancels. Expected disagreement uses independent marginals.
        $expected = $pairs->isEmpty() ? null :
            $pairs->avg(fn ($row) => $row['human_total'] ** 2 + $row[$mode]['score'] ** 2)
            - 2 * $pairs->avg('human_total') * $pairs->avg(fn ($row) => $row[$mode]['score']);
        $deviations = $pairs->groupBy('id')->filter(fn ($rows) => $rows->count() > 1)
            ->map(function ($rows) use ($mode) {
                $scores = $rows->map(fn ($r) => $r[$mode]['score']);
                $mean = $scores->avg();

                return sqrt($scores->sum(fn ($s) => ($s - $mean) ** 2) / ($scores->count() - 1));
            });

        return [
            'rmse' => $mse === null ? null : sqrt($mse),
            'quadratic_weighted_kappa' => $expected > 0 && $pairs->unique('id')->count() > 1 ? 1 - $mse / $expected : null,
            'within_case_sample_sd' => $deviations->all(),
            'mean_within_case_sd' => $deviations->avg(),
        ];
    }

    public function spans(array $labels, array $issues): array
    {
        $keys = fn ($items) => array_unique(array_map(fn ($v) => $v['offset'].':'.$v['length'], $items));
        $truth = $keys($labels);
        $flags = $keys($issues);
        $tp = count(array_intersect($truth, $flags));

        return ['tp' => $tp, 'fp' => count($flags) - $tp, 'fn' => count($truth) - $tp];
    }

    public function grammar(Collection $rows): ?array
    {
        $counts = $rows->filter(fn ($row) => isset($row['grammar']))->unique('id')->pluck('grammar');
        if ($counts->isEmpty()) {
            return null;
        }
        $tp = $counts->sum('tp');
        $fp = $counts->sum('fp');
        $fn = $counts->sum('fn');

        return ['cases' => $counts->count(), 'tp' => $tp, 'fp' => $fp, 'fn' => $fn,
            'precision' => $tp + $fp > 0 ? $tp / ($tp + $fp) : null,
            'recall' => $tp + $fn > 0 ? $tp / ($tp + $fn) : null,
            'f1' => 2 * $tp + $fp + $fn > 0 ? 2 * $tp / (2 * $tp + $fp + $fn) : null];
    }
}
