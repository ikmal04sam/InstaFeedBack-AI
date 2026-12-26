<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\ReviewRun;
use App\Models\User;
use App\Services\OllamaEssayEvaluator;
use App\Services\ReviewProgress;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

function createProgressRun(User $writer, string $state, int $seconds, string $title = 'Private essay'): ReviewRun
{
    $run = ReviewRun::create(['user_id' => $writer->id, 'state' => $state, 'token' => (string) Str::uuid(),
        'draft' => ['title' => $title, 'content' => 'Private submission text']]);
    $run->forceFill(['updated_at' => now()->subSeconds($seconds)])->save();

    return $run;
}

test('the progress poll returns just the owner runs and an aggregate queue estimate', function () {
    $this->freezeTime();
    $writer = User::factory()->create();
    createProgressRun($writer, 'queued', 20, 'My essay');
    createProgressRun(User::factory()->create(), 'queued', 30);
    createProgressRun(User::factory()->create(), 'checking', 5);
    createProgressRun(User::factory()->create(), 'assessing', 610);
    createProgressRun(User::factory()->create(), 'queued', 10);
    createProgressRun(User::factory()->create(), 'failed', 70);

    $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => 'dashboard', 'X-Inertia-Partial-Data' => 'runs'];
    $this->actingAs($writer)->get('/dashboard', $headers)->assertOk()
        ->assertJsonCount(1, 'props.runs')->assertJsonPath('props.runs.0.ahead', 2)
        ->assertJsonPath('props.runs.0.minutes', 6)->assertJsonPath('props.runs.0.title', 'My essay')
        ->assertJsonMissingPath('props.essays')->assertJsonMissingPath('props.insights')
        ->assertDontSee('Private essay')->assertDontSee('Private submission text');
});

test('the estimate uses the recent background median and expires on long or interrupted reviews', function () {
    $this->freezeTime();
    foreach ([30000, 40000, 70000, 200000, 240000] as $duration) {
        DB::table('assessment_events')->insert(['channel' => 'background', 'outcome' => 'completed',
            'recorded_at' => now(), 'duration_ms' => $duration]);
    }
    $writer = User::factory()->create();
    createProgressRun($writer, 'assessing', 15);
    $progress = fn () => app(ReviewProgress::class)->forWriter($writer->id)->first();
    expect($progress()['minutes'])->toBe(1);
    $this->travel(1)->minute();
    expect($progress()['minutes'])->toBeNull();
    $this->travel(10)->minutes();
    expect($progress()['state'])->toBe('failed')->and($progress()['minutes'])->toBeNull();
});

test('short context is restricted to eligible provisional reviews', function ($length, $task, $enabled, $context) {
    config(['services.ollama.model' => 'llama3.1:8b', 'services.ollama.short_context' => $enabled,
        'services.ollama.provisional' => 'original', 'services.rag.key' => 'test']);
    Http::preventStrayRequests();
    Http::fake(['*/api/grammar' => Http::response(['matches' => []]), '*/api/assess' => Http::response([], 503)]);
    expect(fn () => app(OllamaEssayEvaluator::class)->analyze(str_repeat('word ', $length), $task, fn () => null))
        ->toThrow(RuntimeException::class);
    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/api/assess') && $request['options']['num_ctx'] === $context);
})->with([[30, null, true, 8192], [500, null, true, 16384], [30, 'Discuss transport.', true, 16384], [30, null, false, 16384]]);

test('a large retrieved prompt triggers full context before accepting feedback', function () {
    config(['services.ollama.model' => 'llama3.1:8b', 'services.ollama.short_context' => true,
        'services.ollama.provisional' => 'original', 'services.rag.key' => 'test']);
    Http::preventStrayRequests();
    Http::fake(['*/api/grammar' => Http::response(['matches' => []]),
        '*/api/assess' => Http::sequence()->push(['prompt_eval_count' => 7000])->push([], 503)]);
    expect(fn () => app(OllamaEssayEvaluator::class)->analyze('Online classes can save time for many students.', null, fn () => null))
        ->toThrow(RuntimeException::class);
    Http::assertSentCount(3);
    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/api/assess') && $request['options']['num_ctx'] === 16384);
});
