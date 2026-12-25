<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Services\AssessmentMonitor;
use App\Services\FeedbackChecks;
use App\Services\RAGService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

test('administration pages and downloads require a server granted role', function () {
    $user = User::factory()->create();
    $user->fill(['is_admin' => true])->save();
    foreach (['/admin', '/admin/export', '/admin/ellipse/html', '/admin/ellipse/csv', '/admin/ellipse/json', '/admin/comparison/html', '/admin/comparison/json', '/admin/comparison/csv', '/admin/brief/html', '/admin/brief/csv', '/admin/brief/json'] as $url) {
        $this->get($url)->assertRedirect(route('login'));
    }
    $this->actingAs($user->fresh());
    foreach (['/admin', '/admin/export', '/admin/ellipse/html', '/admin/ellipse/csv', '/admin/ellipse/json', '/admin/comparison/html', '/admin/comparison/json', '/admin/comparison/csv', '/admin/brief/html', '/admin/brief/csv', '/admin/brief/json'] as $url) {
        $this->get($url)->assertForbidden();
    }
    $this->artisan('admin:access', ['email' => $user->email])->assertSuccessful();
    $this->actingAs($user->fresh())->get('/admin?days=999')->assertInertia(fn (Assert $page) => $page
        ->component('administration')->where('report.days', 30)->where('report.users', 1)->where('report.since', null)->missing('health'));
    config(['services.rag.key' => '']);
    $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()), 'X-Inertia-Partial-Component' => 'administration', 'X-Inertia-Partial-Data' => 'health'])
        ->get('/admin')->assertOk()->assertJsonPath('props.health.flask', 'unconfigured');
    $this->flushHeaders();
    $this->artisan('admin:access', ['email' => $user->email, '--revoke' => true])->assertSuccessful();
    $this->actingAs($user->fresh())->get('/admin/export')->assertForbidden();
});

test('daily stats include failed attempts without exporting student or error details', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $monitor = app(AssessmentMonitor::class);
    $this->travelTo(now()->subDays(9));
    $monitor->measure('foreground', fn () => []);
    $this->travelBack();
    $monitor->measure('background', fn () => ['analysis' => ['guidance_cache_hit' => true, 'checks' => ['warnings' => ['private text']]]]);
    expect(fn () => $monitor->measure('foreground', fn () => throw new RuntimeException('LanguageTool private text')))->toThrow(RuntimeException::class);
    expect(DB::table('assessment_events')->count())->toBe(3);
    $this->actingAs($user)->get('/admin?days=7')->assertInertia(fn (Assert $page) => $page
        ->has('report.daily', 7)->where('report.totals.completed', 1)->where('report.totals.with_warnings', 1)
        ->where('report.totals.cache_hits', 1)->where('report.totals.foreground', 1)->where('report.totals.grammar', 1));
    $csv = $this->get('/admin/export?days=7')->assertOk()->streamedContent();
    expect($csv)->toStartWith('date,registrations,saved_reviews')->not->toContain($user->email, 'private text');
    expect(explode("\n", trim($csv)))->toHaveCount(8);
});

test('health only reports known service fields and distinguishes missing models', function () {
    config(['services.rag.key' => 'testing', 'services.rag.url' => 'http://localhost:5001', 'services.ollama.model' => 'grader']);
    Http::preventStrayRequests();
    Http::fake(['*/api/status' => Http::sequence()->push(['flask' => 'online', 'language_tool' => 'online', 'ollama' => 'online', 'chroma' => 'empty', 'passages' => 0, 'models' => ['grader:latest'], 'embedding' => 'embedding'])->push([], 401)]);
    $service = app(RAGService::class);
    expect($service->status())->toMatchArray(['grader' => 'installed', 'embedding' => 'missing', 'chroma' => 'empty', 'passages' => 0]);
    expect($service->status())->toMatchArray(['flask' => 'unauthorized', 'ollama' => 'unknown']);
});

test('feedback checks reject invented attributions and contradictory marks', function () {
    $checks = app(FeedbackChecks::class);
    $grade = ['score' => 15, 'score_max' => 40, 'rubric' => ['provisional' => true, 'components' => [['name' => 'Language', 'score' => 9, 'feedback' => 'Clear.']]]];
    $grade['rubric']['components'][0]['feedback'] = 'You cited 12 out of 20 participants.';
    $inspect = fn ($note) => $checks->inspect(['feedback' => [$note], 'suggestions' => ['Explain.'], 'structure_feedback' => [], 'vocabulary_feedback' => [], 'cefr' => ['explanation' => 'Clear.']], $grade, 'My essay', [null], [], true);
    expect($inspect('You wrote “My essay”. Overall: 15/40.')['warnings'])->toHaveCount(3);
    foreach (['You wrote “Fake sentence”.', 'Overall: 20/40', 'Language score is 12/20'] as $note) {
        expect(fn () => $inspect($note))->toThrow(RuntimeException::class);
    }
});
