<?php

namespace App\Http\Controllers;

use App\Jobs\ReviewEssay;
use App\Models\Essay;
use App\Models\ReviewRun;
use App\Models\TutorTurn;
use App\Services\AssessmentMonitor;
use App\Services\OllamaEssayEvaluator;
use App\Services\ReviewProgress;
use App\Services\WritingInsights;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class EssayController extends Controller
{
    public function index(Request $request): Response
    {
        $runs = fn () => app(ReviewProgress::class)->forWriter($request->user()->id);
        if ($request->header('X-Inertia') && $request->header('X-Inertia-Partial-Component') === 'dashboard'
            && $request->header('X-Inertia-Partial-Data') === 'runs') {
            return Inertia::render('dashboard', ['runs' => $runs]);
        }

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'scale' => ['nullable', 'integer', 'in:40,60,100'],
            'minimum' => ['nullable', 'integer', 'between:0,100'],
        ]);
        $user = $request->user();
        $ordered = $user->essays()->latest()->orderByDesc('id');
        $history = $request->query('section') === 'history';
        $rows = clone $ordered;
        if ($history) {
            if (filled($filters['q'] ?? null)) {
                $term = '%'.$filters['q'].'%';
                $rows->where(fn ($q) => $q->whereLike('title', $term)->orWhereLike('content', $term)->orWhereLike('task', $term));
            }
            if ($filters['date'] ?? null) {
                $rows->whereDate('created_at', $filters['date']);
            }
            if ($filters['scale'] ?? null) {
                $rows->where('score_max', $filters['scale']);
            }
            if (isset($filters['minimum'])) {
                $rows->whereRaw('score * 100 >= score_max * ?', [$filters['minimum']]);
            }
        }
        $page = $rows->select(['id', 'title', 'score', 'score_max', 'word_count', 'created_at'])
            ->selectRaw('substr(content, 1, 140) as excerpt')
            ->paginate($history ? 8 : 5)->withQueryString();
        $items = $page->getCollection()->map(fn (Essay $essay) => $this->summaryRow($essay));
        $selectedId = $request->integer('essay');
        $selected = $selectedId ? (clone $ordered)->findOrFail($selectedId) : null;
        $previous = $selected?->revision_of ? (clone $ordered)->find($selected->revision_of) : null;

        $groups = $user->essays()->selectRaw('score_max, COUNT(*) as count, AVG(score) as average, MAX(score) as best')
            ->groupBy('score_max')->get()->keyBy('score_max');
        $scale = $request->integer('scale') ?: (clone $ordered)->value('score_max');
        $group = $groups->get($scale);
        $series = (clone $ordered)->where('score_max', $scale)->limit(8)
            ->get(['id', 'score', 'score_max', 'created_at'])->reverse()->values()
            ->map(fn (Essay $essay) => $this->summaryRow($essay));
        $latest = $series->last()['score_percentage'] ?? null;
        $change = $series->isEmpty() ? 0 : round($latest - $series->first()['score_percentage'], 1);

        return Inertia::render('dashboard', [
            'runs' => $runs,
            'insights' => fn () => $request->has('section') ? null : app(WritingInsights::class)->forWriter($user, $scale),
            'essays' => $items,
            'filters' => $filters,
            'pagination' => ['total' => $page->total(), 'page' => $page->currentPage(), 'last' => $page->lastPage()],
            'selectedEssay' => $selected ? $this->serializeEssay($selected) : null,
            'previousEssay' => $previous ? [
                ...$this->summaryRow($previous),
                'content' => $previous->content,
                'components' => $previous->analysis['rubric']['components'] ?? [],
                'same_rubric' => $previous->score_max === $selected->score_max
                    && ($previous->analysis['rubric']['version'] ?? null) === ($selected->analysis['rubric']['version'] ?? null)
                    && $previous->task === $selected->task,
            ] : null,
            'dashboardSummary' => [
                'scale' => $scale,
                'scales' => $groups->keys()->sort()->values(),
                'total_essays' => (int) ($group->count ?? 0),
                'average_score' => $group ? round($group->average / $scale * 100, 1) : null,
                'best_score' => $group ? round($group->best / $scale * 100, 1) : null,
                'latest_score' => $latest,
                'progress_change' => $change,
                'progress_label' => match (true) {
                    $series->count() < 2 => 'Need more submissions',
                    $change > 0 => 'Improving',
                    $change < 0 => 'Needs attention',
                    default => 'Stable',
                },
                'score_history' => $series,
                'recent_submissions' => $items->take(5),
            ],
        ]);
    }

    private function summaryRow(Essay $essay): array
    {
        return [
            'id' => $essay->id,
            'title' => $essay->title ?: 'Essay #'.$essay->id,
            'excerpt' => $essay->excerpt,
            'score' => $essay->score,
            'score_max' => $essay->score_max,
            'score_percentage' => round($essay->score / $essay->score_max * 100, 1),
            'word_count' => $essay->word_count,
            'created_at' => $essay->created_at?->format('M j, Y g:i A'),
        ];
    }

    public function status(Request $request, string $token): JsonResponse
    {
        return response()->json(['grammar_checked' => Cache::has('review:'.$request->user()->id.':'.$token)])
            ->header('Cache-Control', 'no-store');
    }

    public function store(Request $request, OllamaEssayEvaluator $evaluator): RedirectResponse
    {
        // Grading can exceed the tunnel's HTTP timeout, even for older clients.
        if (app()->isProduction()) {
            $request->merge(['background' => true]);
        }

        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:120', 'not_regex:/[\x00-\x1F]/'],
            'revision_of' => ['nullable', 'integer', Rule::exists('essays', 'id')->where('user_id', $request->user()->id)],
            'token' => ['nullable', 'uuid', Rule::requiredIf($request->boolean('background'))],
            'background' => ['sometimes', 'boolean'],
            'content' => ['required', 'string', 'min:30', 'max:15000', 'not_regex:/[\x00-\x08\x0B\x0E-\x1F]/', 'regex:/\p{L}/u'],
            'task' => ['nullable', 'string', 'max:3000', 'not_regex:/[\x00-\x08\x0B\x0E-\x1F]/'],
            'file' => ['prohibited'],
        ], [
            'content.regex' => 'Include readable essay text.',
            'content.not_regex' => 'Remove binary or control characters from the essay.',
            'file.prohibited' => 'Import the file in the editor and submit its text.',
        ]);
        $task = filled($validated['task'] ?? null) ? trim($validated['task']) : null;

        if ($request->boolean('background')) {
            DB::transaction(function () use ($request, $validated) {
                $user = $request->user();
                $user->newQuery()->lockForUpdate()->findOrFail($user->id);
                $key = ['user_id' => $user->id, 'token' => $validated['token']];
                if (ReviewRun::where($key)->exists()) {
                    return;
                }
                $this->requireAvailableSlot($user->id, 'content');
                $run = ReviewRun::create($key + [
                    'draft' => array_intersect_key($validated, array_flip(['title', 'task', 'content', 'revision_of'])),
                ]);
                ReviewEssay::dispatch($run->id);
            });

            return to_route('dashboard');
        }

        $start = hrtime(true);
        try {
            $token = $validated['token'] ?? null;
            $result = app(AssessmentMonitor::class)->measure('foreground', fn () => $evaluator->analyze($validated['content'], $task, $token
                ? fn () => Cache::put('review:'.$request->user()->id.':'.$token, true, 600)
                : null));
        } catch (\RuntimeException $exception) {
            Log::warning('Essay evaluation failed.', ['exception' => $exception::class]);

            return back()->withErrors(['content' => 'We could not finish your review. Your draft is still here. Please try again in a moment.']);
        }

        $essay = $request->user()->essays()->create([
            'title' => $validated['title'] ?? null,
            'revision_of' => $validated['revision_of'] ?? null,
            'content' => $validated['content'],
            'task' => $task,
            'review_ms' => (int) round((hrtime(true) - $start) / 1e6),
            ...$result,
        ]);

        return redirect()->route('dashboard', [
            'section' => 'essay-review',
            'essay' => $essay->id,
        ])->with('success', 'Your review is ready.');
    }

    public function update(Request $request, int $essay): RedirectResponse
    {
        $record = $request->user()->essays()->findOrFail($essay);
        $fields = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:120', 'not_regex:/[\x00-\x1F]/'],
            'rating' => ['sometimes', 'integer', 'between:1,5'],
            'rating_note' => ['nullable', 'string', 'max:500'],
        ]);
        $record->update($fields);

        return back();
    }

    public function destroy(Request $request, int $essay): RedirectResponse
    {
        $request->user()->essays()->findOrFail($essay)->delete();
        Inertia::clearHistory();

        return to_route('dashboard', ['section' => 'history']);
    }

    // Serialize submissions and retries on the same PostgreSQL user row.
    private function requireAvailableSlot(int $userId, string $field): void
    {
        if (ReviewRun::where('user_id', $userId)->whereIn('state', ['queued', 'checking', 'assessing'])->exists()) {
            throw ValidationException::withMessages([
                $field => 'A review is already in progress. Check your dashboard before submitting again.',
            ]);
        }
    }

    public function retry(Request $request, int $id): RedirectResponse
    {
        $run = ReviewRun::where('user_id', $request->user()->id)->findOrFail($id);
        if ($run->interrupted()) {
            ReviewRun::whereKey($id)->where('state', $run->state)->where('updated_at', $run->updated_at)
                ->update(['state' => 'failed']);
            $run->refresh();
        }
        if (! app()->isProduction() && $request->boolean('immediate') && in_array($run->state, ['queued', 'failed'], true)) {
            ReviewRun::whereKey($id)->where('state', 'failed')->update(['state' => 'queued']);
            // The worker and this request compete for the same atomic queued-to-checking transition.
            ReviewEssay::dispatchSync($id);
            $result = $run->fresh();
            if ($result?->essay_id) {
                return to_route('dashboard', ['section' => 'essay-review', 'essay' => $result->essay_id]);
            }

            return back();
        }
        DB::transaction(function () use ($request, $id) {
            $user = $request->user();
            $user->newQuery()->lockForUpdate()->findOrFail($user->id);
            if (ReviewRun::whereKey($id)->where('state', 'failed')->exists()) {
                $this->requireAvailableSlot($user->id, 'retry');
                if (ReviewRun::whereKey($id)->where('state', 'failed')->update(['state' => 'queued'])) {
                    ReviewEssay::dispatch($id);
                }
            }
        });

        return back();
    }

    public function cancel(Request $request, int $id): RedirectResponse
    {
        ReviewRun::where('user_id', $request->user()->id)->where('state', '!=', 'completed')->findOrFail($id)->delete();

        return back();
    }

    /** @return array<string, mixed> */
    private function serializeEssay(Essay $essay): array
    {
        return [
            'id' => $essay->id,
            'title' => $essay->title ?: 'Essay #'.$essay->id,
            'content' => $essay->content,
            'task' => $essay->task,
            'excerpt' => str($essay->content)->squish()->limit(180)->toString(),
            'word_count' => $essay->word_count,
            'sentence_count' => $essay->sentence_count,
            'score' => $essay->score,
            'score_max' => $essay->score_max,
            'score_percentage' => round($essay->score / $essay->score_max * 100, 1),
            'level' => $essay->level,
            'conversation' => TutorTurn::recent($essay->id),
            'review_ms' => $essay->review_ms,
            'rating' => $essay->rating,
            'rating_note' => $essay->rating_note,
            'analysis' => $essay->analysis,
            'feedback' => $essay->feedback,
            'suggestions' => $essay->suggestions,
            'created_at' => $essay->created_at?->format('M j, Y g:i A'),
        ];
    }
}
