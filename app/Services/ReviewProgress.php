<?php

namespace App\Services;

use App\Models\ReviewRun;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ReviewProgress
{
    public function forWriter(int $writer): Collection
    {
        $runs = ReviewRun::where('user_id', $writer)->where('state', '!=', 'completed')->latest()->get();
        $active = $runs->contains(fn ($run) => $run->state !== 'failed' && ! $run->interrupted());
        $seconds = $active ? $this->typicalSeconds() : 0;

        return $runs->map(function (ReviewRun $run) use ($seconds) {
            $state = $run->interrupted() ? 'failed' : $run->state;
            $elapsed = max(0, now()->timestamp - $run->updated_at->timestamp);
            $ahead = $state === 'queued' ? $this->ahead($run) : 0;
            $remaining = $state === 'queued' ? ($ahead + 1) * $seconds : $seconds - $elapsed;
            $stale = $state !== 'failed' && $elapsed > max(480, $seconds * ($ahead + 1) * 2);

            return [
                'id' => $run->id, 'title' => $run->draft['title'] ?? 'Untitled essay',
                'state' => $state, 'stale' => $stale,
                'ahead' => $state === 'queued' ? $ahead : null,
                'minutes' => $state === 'failed' || $stale || $remaining <= 0 ? null : (int) ceil($remaining / 60),
            ];
        });
    }

    private function typicalSeconds(): int
    {
        $times = DB::table('assessment_events')->where('channel', 'background')->where('outcome', 'completed')
            ->where('duration_ms', '>', 0)->latest('recorded_at')->limit(30)->pluck('duration_ms');

        // Use the rounded pilot median until there is enough recent production history.
        return $times->count() < 5 ? 120 : (int) ceil($times->median() / 1000);
    }

    private function ahead(ReviewRun $run): int
    {
        // A retry rejoins the queue when its state changes back to queued.
        return ReviewRun::where(function ($query) use ($run) {
            $query->whereIn('state', ['checking', 'assessing'])->where('updated_at', '>=', now()->subMinutes(10))
                ->orWhere(function ($waiting) use ($run) {
                    $waiting->where('state', 'queued')->where(function ($earlier) use ($run) {
                        $earlier->where('updated_at', '<', $run->updated_at)
                            ->orWhere(fn ($tie) => $tie->where('updated_at', $run->updated_at)->where('id', '<', $run->id));
                    });
                });
        })->count();
    }
}
