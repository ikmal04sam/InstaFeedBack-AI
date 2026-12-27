<?php

namespace App\Jobs;

use App\Models\Essay;
use App\Models\ReviewRun;
use App\Services\AssessmentMonitor;
use App\Services\OllamaEssayEvaluator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ReviewEssay implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 540;

    // Only the run ID enters the jobs and failed_jobs tables.
    public function __construct(public int $runId) {}

    public function handle(OllamaEssayEvaluator $evaluator): void
    {
        if (! ReviewRun::whereKey($this->runId)->where('state', 'queued')->update(['state' => 'checking'])) {
            return;
        }
        $run = ReviewRun::find($this->runId);
        if (! $run) {
            return;
        }
        $draft = $run->draft;
        $start = hrtime(true);
        try {
            $result = app(AssessmentMonitor::class)->measure('background', fn () => $evaluator->analyze($draft['content'], $draft['task'] ?? null,
                fn () => ReviewRun::whereKey($run->id)->where('state', 'checking')->update(['state' => 'assessing'])));
        } catch (\RuntimeException $exception) {
            $this->failed($exception);

            return;
        }

        DB::transaction(function () use ($draft, $result, $start) {
            $current = ReviewRun::lockForUpdate()->find($this->runId);
            if (! $current || $current->state !== 'assessing') {
                return;
            }
            $parent = isset($draft['revision_of']) ? Essay::where('user_id', $current->user_id)->find($draft['revision_of']) : null;
            $essay = Essay::create([
                'user_id' => $current->user_id,
                'title' => $draft['title'] ?? null,
                'task' => $draft['task'] ?? null,
                'revision_of' => $parent?->id,
                'content' => $draft['content'],
                'review_ms' => (int) round((hrtime(true) - $start) / 1e6),
                ...$result,
            ]);
            $current->update(['state' => 'completed', 'essay_id' => $essay->id, 'draft' => null]);
        });
    }

    public function failed(?Throwable $error): void
    {
        Log::warning('Background essay assessment failed', ['run' => $this->runId, 'exception' => $error ? $error::class : null]);
        ReviewRun::whereKey($this->runId)->whereIn('state', ['checking', 'assessing', 'queued'])->update(['state' => 'failed']);
    }
}
