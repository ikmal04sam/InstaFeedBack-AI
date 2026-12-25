<?php

use App\Models\User;
use App\Services\OllamaEssayEvaluator;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

test('focused grading keeps structured output and does not change full task scoring', function () {
    config(['services.rag.key' => 'testing', 'services.rag.url' => 'http://localhost:5001', 'services.ollama.provisional' => 'focused']);
    $fixture = json_decode(file_get_contents(base_path('tests/Fixtures/ollama-feedback.json')), true);
    Http::preventStrayRequests();
    Http::fake([
        '*/api/grammar' => Http::response(['matches' => []]),
        '*/api/assess' => function ($request) use ($fixture) {
            $hasTask = isset(json_decode($request['messages'][1]['content'], true)['task']);
            expect($request['format']['properties']['suggestions']['maxItems'])->toBe($hasTask ? 3 : 1);
            if ($hasTask) {
                $fixture['rubric']['task_fulfilment'] = $fixture['rubric']['language'];
                expect($request['messages'][0]['content'])->toContain('Return only JSON matching this schema');
            } else {
                expect($request['messages'][0]['content'])->not->toContain('Return only JSON matching this schema');
            }

            return Http::response(['done' => true, 'rag_used' => true, 'message' => ['content' => json_encode($fixture)]]);
        },
    ]);
    $grader = app(OllamaEssayEvaluator::class);
    $essay = 'Students learn by talking to other students online.';
    expect($grader->analyze($essay)['analysis']['grading_profile'])->toBe('focused')
        ->and($grader->analyze($essay, 'Discuss education.')['score_max'])->toBe(60);
    Http::assertSentCount(4);
});

test('paired comparison rejects overlap, alternates order and exports only scores for both conditions', function () {
    $old = storage_path();
    $root = storage_path('framework/testing/comparison-'.Str::uuid());
    $base = $root.'/app/private';
    File::ensureDirectoryExists($base);
    try {
        app()->useStoragePath($root);
        $pilot = $cases = [];
        foreach (range(1, 30) as $i) {
            $pilot[] = ['id' => 'old'.$i, 'content' => 'Old sample '.$i];
        }
        foreach (range(1, 12) as $i) {
            $cases[] = ['id' => 'new'.$i, 'content' => 'Private essay for paired evaluation '.$i, 'ellipse_scores' => ['Overall' => $i % 5 + 1]];
        }
        file_put_contents($base.'/ellipse-pilot-30.json', json_encode($pilot));
        $path = $base.'/ellipse-holdout-12.json';
        $overlap = $cases;
        $overlap[3]['id'] = 'old1';
        file_put_contents($path, json_encode($overlap));
        $this->artisan('writing:compare')->assertFailed();
        file_put_contents($path, json_encode($cases));
        $calls = 0;
        $grader = $this->mock(OllamaEssayEvaluator::class);
        $grader->shouldReceive('analyze')->times(36)->andReturnUsing(function ($essay, $task, $cb, $rag, $model, $profile) use (&$calls, $cases) {
            $index = $calls < 24 ? intdiv($calls, 2) : $calls - 24;
            $focused = $profile === 'focused';
            expect($essay)->toBe($cases[$index]['content'])->and($task)->toBeNull()->and($rag)->toBeTrue()
                ->and($profile)->toBe($calls >= 24 ? 'brief' : ($calls % 2 !== $index % 2 ? 'focused' : 'original'));
            $calls++;
            if ($calls === 2) {
                throw new RuntimeException('Failed');
            }
            $mark = $cases[$index]['ellipse_scores']['Overall'];

            return ['score_max' => 40, 'score' => $focused ? $mark * 2 : 30 - $mark, 'analysis' => [
                'rubric' => ['components' => []], 'checks' => ['matched' => 1, 'suggestions' => 1], 'guidance_cache_hit' => false]];
        });
        $this->artisan('writing:compare')->assertFailed();
        $this->artisan('writing:compare', ['--report-only' => true])->assertFailed();
        $this->artisan('writing:compare', ['--brief' => true])->assertSuccessful();
        expect(file_get_contents($base.'/ellipse-brief/report.html'))->toContain('exploratory follow-up', 'Brief grading');
        $dir = $base.'/ellipse-comparison';
        $summary = json_decode(file_get_contents($dir.'/results.json'), true)['summary'];
        expect($summary['paired'])->toBe(11)->and($summary['focused']['failed'])->toBe(1)
            ->and($summary['focused']['rho'])->toEqual(1)->and($summary['original']['rho'])->toEqual(-1);
        expect(file($dir.'/results.csv'))->toHaveCount(13);
        expect(file_get_contents($dir.'/report.html'))->toContain('new12', '<svg', 'Failed')->not->toContain('Private essay', '@foreach');
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->get('/admin/comparison/html')->assertOk();
        $this->get('/admin/comparison/csv')->assertDownload('comparison-results.csv');
        $this->get('/admin/comparison/json')->assertDownload('comparison-results.json');
        $this->get('/admin/brief/html')->assertOk();
        $this->get('/admin/brief/csv')->assertDownload('brief-results.csv');
        $this->get('/admin/brief/json')->assertDownload('brief-results.json');
        $this->get('/admin/comparison/progress')->assertNotFound();
    } finally {
        app()->useStoragePath($old);
        File::deleteDirectory($root);
    }
});
