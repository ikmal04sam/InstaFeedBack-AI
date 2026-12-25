<?php

use App\Models\User;
use App\Services\EllipseReport;
use App\Services\OllamaEssayEvaluator;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

test('ellipse correlation uses tied average ranks and excludes missing pairs', function () {
    $compare = fn ($values) => app(EllipseReport::class)->compare(array_map(fn ($v) => ['human' => $v[0], 'ai' => $v[1], 'attempts' => [['success' => $v[1] !== null]]], $values));
    $report = $compare([[1, 20], [5, null], [1, 10], [3, 30], [4, 40]]);
    expect($report['summary']['paired'])->toBe(4)
        ->and($report['summary']['failed'])->toBe(1)
        ->and($report['cases'][2]['human_rank'])->toEqual(1.5)
        ->and($report['cases'][1]['human_rank'])->toBeNull()
        ->and($report['cases'][0]['ai_rank'])->toEqual(2)
        ->and($report['summary']['spearman'])->toEqualWithDelta(0.94868329805, 0.0000001)
        ->and($compare([[1, 40], [2, 0]])['summary']['spearman'])->toEqual(-1)
        ->and($compare([[1, 3], [2, 3]])['summary']['spearman'])->toBeNull()
        ->and($compare([])['summary']['spearman'])->toBeNull();
});

test('ellipse pilot grades only text, checkpoints failures and exports no drafts', function () {
    $original = storage_path();
    $root = storage_path('framework/testing/ellipse-'.Str::uuid());
    $base = $root.'/app/private';
    File::ensureDirectoryExists($base);
    try {
        app()->useStoragePath($root);
        $cases = [];
        foreach (range(1, 30) as $i) {
            $cases[] = ['id' => 'case'.$i, 'content' => 'Private writing sample for pilot case '.$i, 'topic' => 'Hidden prompt', 'ellipse_scores' => ['Overall' => $i % 5 + 1]];
        }
        $path = $base.'/ellipse-pilot-30.json';
        file_put_contents($path, json_encode($cases));
        $dir = $base.'/ellipse-pilot';
        $grader = $this->mock(OllamaEssayEvaluator::class);
        $calls = 0;
        $grader->shouldReceive('analyze')->times(31)->andReturnUsing(function ($essay, $task, $callback, $guidance, $model) use (&$calls, $cases) {
            $calls++;
            $index = $calls === 31 ? 0 : $calls - 1;
            expect($essay)->toBe($cases[$index]['content'])->and($task)->toBeNull()->and($guidance)->toBeTrue();
            if ($calls === 1) {
                throw new RuntimeException('temporary failure');
            }
            $mark = $cases[$index]['ellipse_scores']['Overall'];

            return ['score_max' => 40, 'score' => $mark * 2, 'analysis' => ['rubric' => ['components' => ['language' => ['score' => $mark], 'organisation' => ['score' => $mark]]]]];
        });
        $this->artisan('writing:ellipse')->assertFailed();
        $read = fn () => json_decode(file_get_contents($dir.'/results.json'), true);
        expect($read()['summary']['failed'])->toBe(1);
        $this->artisan('writing:ellipse')->assertFailed();
        $this->artisan('writing:ellipse', ['--retry-failed' => true])->assertSuccessful();
        $this->artisan('writing:ellipse', ['--report-only' => true])->assertSuccessful();
        expect($read()['summary'])->toMatchArray(['paired' => 30, 'failed' => 0, 'attempts' => 31, 'failed_attempts' => 1, 'spearman' => 1]);
        foreach (['results.json', 'results.csv', 'report.html'] as $file) {
            expect(file_get_contents($dir.'/'.$file))->not->toContain('Private writing', 'Hidden prompt');
        }
        expect(app(EllipseReport::class)->progress())->toMatchArray(['ready' => true, 'paired' => 30, 'processed' => 30]);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->get('/admin/ellipse/html')->assertOk()->assertHeader('Content-Type', 'text/html; charset=utf-8');
        $this->get('/admin/ellipse/json')->assertDownload('ellipse-results.json');
        $this->get('/admin/ellipse/csv')->assertDownload('ellipse-results.csv');
        $this->get('/admin/ellipse/manifest')->assertNotFound();
        expect(file($dir.'/results.csv'))->toHaveCount(31);
        expect(file_get_contents($dir.'/report.html'))->toContain('1.000', 'case30', '<svg', '<circle');
        $cases[0]['content'] .= ' revised';
        file_put_contents($path, json_encode($cases));
        $this->artisan('writing:ellipse')->assertFailed();
    } finally {
        app()->useStoragePath($original);
        File::deleteDirectory($root);
    }
});
