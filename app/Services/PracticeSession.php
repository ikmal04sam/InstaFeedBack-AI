<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Random\Engine\Mt19937;
use Random\Randomizer;

class PracticeSession
{
    public function next(User $writer, array $patterns): array
    {
        $attempts = DB::table('practice_attempts')->where('user_id', $writer->id);
        $bank = config('practice');
        $topics = array_unique(array_column($patterns, 'label'));
        $pool = $topics ? array_filter($bank, fn ($item) => in_array($item[0], $topics, true)) : $bank;
        $stats = (clone $attempts)->selectRaw('question, count(*) as total, max(id) as last_id')
            ->groupBy('question')->get()->keyBy('question');
        $last = (clone $attempts)->latest('id')->first();
        $id = collect(array_keys($pool))->sortBy(fn ($key) => [$stats[$key]->total ?? 0, $stats[$key]->last_id ?? 0])->first();
        [$topic,$prompt,$answer,$alternatives] = $bank[$id];
        $week = (clone $attempts)->where('created_at', '>=', now('Asia/Kuala_Lumpur')->startOfWeek()->setTimezone(config('app.timezone')));
        $feedback = null;
        if ($last && isset($bank[$last->question])) {
            $prior = $bank[$last->question];
            $feedback = ['id' => $last->id, 'prompt' => $prior[1], 'choice' => $last->choice, 'answer' => $prior[2], 'correct' => (bool) $last->correct, 'why' => $prior[4]];
        }
        $choices = [$answer, ...$alternatives];
        // Keep the order fixed during polling. A new attempt selects a fresh permutation.
        $seed = crc32($writer->id.':'.$id.':'.($last?->id ?? 0));
        $choices = (new Randomizer(new Mt19937($seed)))->shuffleArray($choices);

        return ['id' => $id, 'topic' => $topic, 'personalised' => count($topics) > 0, 'prompt' => $prompt, 'choices' => $choices, 'feedback' => $feedback,
            'goal' => (int) $writer->weekly_goal, 'completed' => (clone $week)->count(), 'correct' => (clone $week)->where('correct', true)->count(),
            'total' => $attempts->count(), 'lifetime_correct' => (clone $attempts)->where('correct', true)->count()];
    }

    public function check(User $writer, string $id, string $choice): void
    {
        $question = config('practice')[$id] ?? null;
        if (! $question || ! in_array($choice, [$question[2], ...$question[3]], true)) {
            throw ValidationException::withMessages(['choice' => 'Choose an option from this question.']);
        }
        DB::table('practice_attempts')->insert(['user_id' => $writer->id, 'question' => $id, 'choice' => $choice,
            'correct' => $choice === $question[2], 'created_at' => now(), 'updated_at' => now()]);
    }
}
