<?php

use App\Jobs\ReviewEssay;
use App\Models\Essay;
use App\Models\ReviewRun;
use App\Models\User;
use App\Services\WritingInsights;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['services.rag.url' => 'http://localhost:5001', 'services.rag.key' => 'testing']);
    Http::preventStrayRequests();
});

function simulateWritingReview(): void
{
    $fixture = json_decode(file_get_contents(base_path('tests/Fixtures/ollama-feedback.json')), true);
    $fixture['suggestions'] = ['Rewrite this statement.', 'Include another example.'];
    $fixture['suggestion_evidence'] = ['Online classes', 'A fabricated excerpt'];
    Http::fake([
        '*/api/grammar' => Http::response(['matches' => []]),
        '*/api/assess' => fn ($request) => Http::response(['done' => true, 'rag_used' => ! $request['evaluation_without_guidance'],
            'message' => ['content' => json_encode($fixture)]]),
    ]);
}

function writingSubmission(): array
{
    return ['title' => 'Learning online', 'content' => 'Online classes help students learn from home and save time.',
        'token' => (string) Str::uuid(), 'background' => true];
}

test('a background review is idempotent and keeps only exact excerpts', function () {
    simulateWritingReview();
    $user = User::factory()->create();
    $draft = writingSubmission();
    $this->actingAs($user)->post('/essays', $draft)->assertRedirect(route('dashboard'));
    $this->post('/essays', $draft)->assertRedirect(route('dashboard'));
    $essay = Essay::sole();
    expect($essay->analysis['suggestion_evidence'])->toBe(['Online classes', null])
        ->and($essay->analysis['checks']['matched'])->toBe(1)
        ->and($essay->analysis['checks']['suggestions'])->toBe(2)
        ->and($essay->analysis['checks']['warnings'])->not->toBeEmpty()
        ->and($essay->analysis['rag_used'])->toBeTrue()
        ->and(ReviewRun::sole()->draft)->toBeNull();
    $this->assertDatabaseCount('assessment_events', 1);
    $this->assertDatabaseHas('assessment_events', ['channel' => 'background', 'outcome' => 'completed']);
    Http::assertSentCount(2);
    $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page->has('runs', 0));
});

test('production queues reviews even when an older client requests foreground grading', function () {
    Queue::fake();
    $this->app->instance('env', 'production');
    $draft = writingSubmission();
    $draft['background'] = false;
    $draft['_token'] = Str::random(40);
    $this->withSession(['_token' => $draft['_token']]);
    $this->actingAs(User::factory()->create())->post('/essays', $draft)->assertRedirect(route('dashboard'));
    Queue::assertPushed(ReviewEssay::class, 1);
    Http::assertNothingSent();
});

test('queued drafts are encrypted, private and cancellable before assessment', function () {
    Queue::fake();
    $user = User::factory()->create();
    $draft = writingSubmission();
    $this->actingAs($user)->post('/essays', $draft)->assertSessionHasNoErrors();
    $run = ReviewRun::sole();
    expect($run->getRawOriginal('draft'))->not->toContain($draft['content']);
    Queue::assertPushed(ReviewEssay::class, 1);
    $this->actingAs(User::factory()->create())->delete('/reviews/'.$run->id)->assertNotFound();
    $this->get('/dashboard')->assertInertia(fn (Assert $p) => $p->has('runs', 0));
    $this->post('/reviews/'.$run->id.'/retry')->assertNotFound();
    $this->actingAs($user)->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('runs.0.title', $draft['title'])->missing('runs.0.draft'));
    $this->delete('/reviews/'.$run->id)->assertRedirect();
    app()->call([new ReviewEssay($run->id), 'handle']);
    expect(ReviewRun::count())->toBe(0);
    Http::assertNothingSent();
});

test('failed work can be retried without duplicate essays', function () {
    Http::fake(['*/api/grammar' => Http::sequence()->push([], 503)->push(['matches' => []]),
        '*/api/assess' => Http::response(['done' => true, 'rag_used' => true, 'message' => ['content' => file_get_contents(base_path('tests/Fixtures/ollama-feedback.json'))]])]);
    $this->actingAs(User::factory()->create())->post('/essays', writingSubmission());
    $run = ReviewRun::sole();
    expect($run->state)->toBe('failed')->and(Essay::count())->toBe(0);
    $this->post('/reviews/'.$run->id.'/retry')->assertRedirect();
    $this->post('/reviews/'.$run->id.'/retry')->assertRedirect();
    expect($run->fresh()->state)->toBe('completed')->and(Essay::count())->toBe(1);
});

test('rename, rate and delete are restricted to the author', function () {
    simulateWritingReview();
    $user = User::factory()->create();
    $this->actingAs($user)->post('/essays', writingSubmission());
    $essay = Essay::sole();
    $url = '/essays/'.$essay->id;
    $this->actingAs(User::factory()->create())->patch($url, ['title' => 'Other'])->assertNotFound();
    $this->delete($url)->assertNotFound();
    $this->actingAs($user)->patch($url, ['rating' => 6])->assertSessionHasErrors('rating');
    $this->patch($url, ['title' => 'First draft', 'rating' => 4, 'rating_note' => 'Clear advice', 'score' => 0])->assertSessionHasNoErrors();
    expect($essay->fresh()->rating)->toBe(4)->and($essay->fresh()->title)->toBe('First draft')->and($essay->fresh()->score)->toBe($essay->score);
    $this->delete($url)->assertRedirect();
    expect(Essay::count())->toBe(0)->and(ReviewRun::count())->toBe(0);
});

test('practice requires recurrence across reviews and normalises by words and scale', function () {
    $writer = User::factory()->create();
    $issue = ['rule_id' => 'SUBJECT_VERB_AGREEMENT', 'message' => 'Check the verb.', 'text' => 'go', 'replacements' => ['goes']];
    foreach ([100, 200, 100] as $i => $words) {
        $writer->essays()->create(['content' => 'Example student essay.', 'word_count' => $words, 'score' => 22, 'score_max' => $i === 2 ? 60 : 40, 'level' => 'Average',
            'analysis' => ['grammar' => ['issues' => [$issue, $issue]]], 'feedback' => [], 'suggestions' => []]);
    }
    $insights = app(WritingInsights::class);
    expect($insights->forWriter($writer, 40)['patterns'][0]['rates'])->toBe([2.0, 1.0])
        ->and($insights->forWriter($writer, 60)['patterns'])->toBe([])
        ->and($insights->forWriter(User::factory()->create(), 40)['history'])->toBe([]);
});

test('the evaluation command produces paired metrics without saving student text', function () {
    simulateWritingReview();
    $input = tempnam(sys_get_temp_dir(), 'cases');
    $output = $input.'.results.json';
    $content = writingSubmission()['content'];
    try {
        file_put_contents($input, json_encode([['id' => 'case01', 'content' => $content, 'human' => ['language' => 15, 'organisation' => 12]]]));
        $this->artisan('writing:evaluate', ['input' => $input, 'output' => $output])->assertSuccessful();
        $result = file_get_contents($output);
        $summary = json_decode($result, true)['summary'][40];
        expect($result)->not->toContain($content);
        expect($summary['paired'])->toBe(1)->and($summary['rag']['mean_absolute_error'])->toBe(2)
            ->and($summary['baseline']['mean_signed_error'])->toBe(2)->and(Essay::count())->toBe(0);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/api/assess') && $request['evaluation_without_guidance'] === true);
        $this->artisan('writing:evaluate', ['input' => $input, 'output' => $output])->assertFailed();
    } finally {
        unlink($input);
        if (file_exists($output)) {
            unlink($output);
        }
    }
});

test('a waiting submission can be processed in this tab without a second result', function () {
    simulateWritingReview();
    $writer = User::factory()->create();
    $run = ReviewRun::create(['user_id' => $writer->id, 'draft' => writingSubmission(), 'token' => (string) Str::uuid()]);
    $url = '/reviews/'.$run->id.'/retry';
    $this->actingAs($writer)->post($url, ['immediate' => true])->assertRedirect(route('dashboard', ['section' => 'essay-review', 'essay' => Essay::sole()->id]));
    app()->call([new ReviewEssay($run->id), 'handle']);
    expect(Essay::count())->toBe(1);
    Http::assertSentCount(2);
});

test('a failed baseline never contributes unpaired marks to the comparison', function () {
    Http::fake([
        '*/api/grammar' => Http::response(['matches' => []]),
        '*/api/assess' => Http::response(['done' => true, 'rag_used' => true, 'message' => ['content' => file_get_contents(base_path('tests/Fixtures/ollama-feedback.json'))]]),
    ]);
    $input = tempnam(sys_get_temp_dir(), 'cases');
    $output = $input.'.evaluation';
    try {
        file_put_contents($input, json_encode([['id' => 'case02', 'content' => writingSubmission()['content'], 'human' => ['language' => 14, 'organisation' => 13]]]));
        $this->artisan('writing:evaluate', ['input' => $input, 'output' => $output])->assertFailed();
        $metrics = json_decode(file_get_contents($output), true)['summary'][40];
        expect($metrics['paired'])->toBe(0)->and($metrics['rag']['mean_absolute_error'])->toBeNull()->and($metrics['baseline']['failed'])->toBe(1);
    } finally {
        unlink($input);
        if (file_exists($output)) {
            unlink($output);
        }
    }
});

test('a lost worker leaves a recoverable review without resubmitting an active draft', function () {
    simulateWritingReview();
    $writer = User::factory()->create();
    $run = ReviewRun::create(['user_id' => $writer->id, 'state' => 'assessing', 'draft' => writingSubmission(), 'token' => (string) Str::uuid()]);
    $url = '/reviews/'.$run->id.'/retry';
    $this->actingAs($writer)->post($url, ['immediate' => true]);
    Http::assertNothingSent();
    $this->travel(11)->minutes();
    $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('runs.0.state', 'failed'));
    $this->post($url, ['immediate' => true])->assertRedirect();
    expect($run->fresh()->state)->toBe('completed')->and(Essay::count())->toBe(1);
});
