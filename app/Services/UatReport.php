<?php

namespace App\Services;

use App\Models\UatResponse;
use App\Models\UsabilityResponse;

class UatReport
{
    public static function ratingLabels(bool $earlier): array
    {
        return $earlier ? config('uat.ratings') : array_merge(config('uat.ratings'), config('uat.feedback'));
    }

    public function build(bool $includeComments = false, bool $earlier = false): array
    {
        $rows = ($earlier ? UatResponse::query() : UsabilityResponse::query())->get(['answers'])->map(fn ($row) => $row->answers);
        $tasks = [];
        foreach (config('uat.tasks') as $i => $label) {
            $entries = $rows->map(fn ($a) => $a['tasks'][$i]);
            $counts = $entries->countBy('outcome');
            $attempts = $entries->where('outcome', '!=', 'Skipped');
            $unaided = $counts['Unaided'] ?? 0;
            $tasks[] = ['label' => $label, 'attempted' => $attempts->count(), 'unaided' => $unaided,
                'assisted' => $counts['Assisted'] ?? 0, 'unsuccessful' => $counts['Unsuccessful'] ?? 0, 'skipped' => $counts['Skipped'] ?? 0,
                'percent' => $attempts->count() ? round(100 * $unaided / $attempts->count(), 1) : null,
                'active' => $attempts->median('active'), 'wait' => $attempts->median('wait')];
        }
        $ratings = [];
        foreach (self::ratingLabels($earlier) as $i => $label) {
            $values = $rows->map(fn ($a) => $a['ratings'][$i]);
            $numbers = $values->filter(fn ($v) => is_numeric($v));
            $ratings[] = ['label' => $label, 'n' => $numbers->count(), 'median' => $numbers->median(),
                'distribution' => array_map(fn ($v) => $numbers->filter(fn ($x) => (int) $x === $v)->count(), range(1, 5)),
                'no_opinion' => $values->filter(fn ($v) => $v === 'NA')->count(), 'blank' => $values->filter(fn ($v) => $v === null)->count()];
        }
        $comments = [];
        if ($includeComments) {
            foreach (config('uat.comments') as $i => $label) {
                $comments[] = ['label' => $label, 'answers' => $rows->map(fn ($a) => $a['comments'][$i])->filter(fn ($v) => filled($v))->shuffle()->values()];
            }
        }

        return ['earlier' => $earlier, 'sus' => $earlier ? null : SystemUsabilityScale::summary($rows),
            'count' => $rows->count(), 'devices' => $rows->countBy('device')->all(), 'tasks' => $tasks, 'ratings' => $ratings, 'comments' => $comments];
    }
}
