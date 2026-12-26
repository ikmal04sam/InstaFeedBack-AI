<?php

namespace App\Services;

use App\Models\Essay;
use App\Models\ReviewRun;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AdministrationReport
{
    public function build(int $days): array
    {
        $zone = 'Asia/Kuala_Lumpur';
        $now = now($zone);
        $start = $now->copy()->startOfDay()->subDays($days - 1);
        $since = $start->copy()->setTimezone(config('app.timezone'));
        $daily = [];
        for ($date = $start->copy(); $date <= $now; $date->addDay()) {
            $daily[$date->toDateString()] = [
                'date' => $date->toDateString(), 'registrations' => 0, 'saved_reviews' => 0, 'rated_reviews' => 0, 'rating_sum' => 0,
                'foreground' => 0, 'background' => 0, 'completed' => 0, 'grammar' => 0, 'retrieval' => 0, 'service' => 0, 'validation' => 0, 'unexpected' => 0,
                'completed_ms' => 0, 'with_warnings' => 0, 'cache_hits' => 0,
            ];
        }
        foreach (['users', 'essays', 'assessment_events'] as $table) {
            $time = $table === 'assessment_events' ? 'recorded_at' : 'created_at';
            $fields = match ($table) {
                'users' => ['created_at'],
                'essays' => ['created_at', 'rating'],
                default => ['recorded_at', 'channel', 'outcome', 'duration_ms', 'warnings', 'cache_hit'],
            };
            foreach (DB::table($table)->where($time, '>=', $since)->select($fields)->cursor() as $row) {
                $day = Carbon::parse($row->$time)->setTimezone($zone)->toDateString();
                if (! isset($daily[$day])) {
                    continue;
                }
                if ($table === 'users') {
                    $daily[$day]['registrations']++;
                } elseif ($table === 'essays') {
                    $daily[$day]['saved_reviews']++;
                    if ($row->rating !== null) {
                        $daily[$day]['rated_reviews']++;
                        $daily[$day]['rating_sum'] += $row->rating;
                    }
                } else {
                    $daily[$day][$row->channel]++;
                    $daily[$day][$row->outcome]++;
                    if ($row->outcome === 'completed') {
                        $daily[$day]['completed_ms'] += $row->duration_ms;
                        $daily[$day]['with_warnings'] += (int) ($row->warnings > 0);
                        $daily[$day]['cache_hits'] += (int) $row->cache_hit;
                    }
                }
            }
        }
        $totals = [];
        foreach (array_keys(reset($daily)) as $name) {
            if ($name !== 'date') {
                $totals[$name] = array_sum(array_column($daily, $name));
            }
        }
        $queue = ReviewRun::where('state', '!=', 'completed')->selectRaw('state,count(*) as amount')->groupBy('state')->pluck('amount', 'state');
        $interrupted = ReviewRun::whereIn('state', ['checking', 'assessing'])->where('updated_at', '<', now()->subMinutes(10))->count();

        return [
            'brief' => app(GradingComparison::class)->published(true),
            'comparison' => app(GradingComparison::class)->published(),
            'ellipse' => app(EllipseReport::class)->progress(),
            'days' => $days, 'daily' => array_values($daily), 'totals' => $totals,
            'users' => User::count(), 'essays' => Essay::count(),
            'ratings' => Essay::where('created_at', '>=', $since)->whereNotNull('rating')->selectRaw('rating,count(*) as amount')->groupBy('rating')->pluck('amount', 'rating'),
            'queue' => [
                'waiting' => $queue['queued'] ?? 0,
                'running' => max(0, ($queue['checking'] ?? 0) + ($queue['assessing'] ?? 0) - $interrupted),
                'interrupted' => $interrupted,
                'failed' => $queue['failed'] ?? 0,
            ],
            'since' => DB::table('assessment_events')->min('recorded_at'),
            'as_of' => $now->format('j M Y, H:i'),
        ];
    }
}
