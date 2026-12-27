<?php

namespace App\Console\Commands;

use App\Services\EllipseReport;
use App\Services\OllamaEssayEvaluator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

class EvaluateEllipse extends Command
{
    protected $signature = 'writing:ellipse {--run=ellipse-pilot : Private output directory name} {--report-only : Regenerate exports without grading} {--retry-failed : Retry earlier failures once}';

    protected $description = 'Compare provisional writing scores with ELLIPSE Overall ranks';

    public function handle(OllamaEssayEvaluator $grader): int
    {
        $base = storage_path('app/private/');
        $run = $this->option('run');
        if (! preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_-]{0,63}$/D', $run)) {
            $this->error('Choose a simple run name.');

            return self::FAILURE;
        }
        $path = $base.'ellipse-pilot-30.json';
        $raw = is_file($path) ? file_get_contents($path) : '';
        $cases = json_decode($raw, true);
        $validation = Validator::make(['cases' => $cases], [
            'cases' => 'required|array|list|size:30',
            'cases.*.id' => 'required|string|distinct|regex:/^[A-Za-z0-9_-]{1,64}$/D',
            'cases.*.content' => 'required|string|min:30|max:15000',
            'cases.*.ellipse_scores.Overall' => 'required|numeric|between:1,5',
        ]);
        if ($validation->fails()) {
            $this->error('Check ellipse-pilot-30.json. '.$validation->errors()->first());

            return self::FAILURE;
        }
        $dir = $base.$run;
        if (! is_dir($dir)) {
            mkdir($dir, 0700);
        }
        $lock = fopen($dir.'/run.lock', 'c');
        if (! flock($lock, LOCK_EX | LOCK_NB)) {
            $this->error('This run is active.');

            return self::FAILURE;
        }
        try {
            $meta = ['dataset_sha256' => hash('sha256', $raw), 'model' => config('services.ollama.model'), 'rubric' => config('essay_rubric.version'), 'retrieval' => true, 'maximum' => 40];
            $manifest = $dir.'/manifest.json';
            if (is_file($manifest)) {
                $original = json_decode(file_get_contents($manifest), true, 512, JSON_THROW_ON_ERROR);
                if ($original['dataset_sha256'] !== $meta['dataset_sha256'] || (! $this->option('report-only') && $original !== $meta)) {
                    $this->error('Dataset, model or rubric changed. Choose another --run name.');

                    return self::FAILURE;
                }
                $meta = $original;
            } else {
                if ($this->option('report-only') || count(scandir($dir)) > 3) {
                    $this->error('Choose a fresh run directory or an existing pilot.');

                    return self::FAILURE;
                }
                file_put_contents($manifest, json_encode($meta, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
            }
            $rows = [];
            foreach ($cases as $i => $case) {
                $file = $dir.'/case-'.($i + 1).'.json';
                $row = is_file($file) ? json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR) :
                    ['id' => $case['id'], 'human' => (float) $case['ellipse_scores']['Overall'], 'ai' => null, 'attempts' => []];
                $eligible = ! $row['attempts'] || ($row['ai'] === null && $this->option('retry-failed'));
                if (! $this->option('report-only') && $eligible) {
                    $start = hrtime(true);
                    try {
                        // The corpus topic is a label, not the assignment. Send only the writing.
                        $result = $grader->analyze(trim($case['content']), null, null, true, $meta['model'], 'original');
                        if ($result['score_max'] !== 40) {
                            throw new RuntimeException('Unexpected rubric.');
                        }
                        $row['ai'] = $result['score'];
                        $row['components'] = array_map(fn ($component) => $component['score'], $result['analysis']['rubric']['components']);
                    } catch (RuntimeException $e) {
                        $this->warn('Case '.($i + 1).' failed: '.$e->getMessage());
                    }
                    $row['attempts'][] = ['at' => now()->toIso8601String(), 'elapsed_ms' => (int) round((hrtime(true) - $start) / 1e6), 'success' => $row['ai'] !== null];
                    file_put_contents($file.'.tmp', json_encode($row, JSON_THROW_ON_ERROR));
                    if (! rename($file.'.tmp', $file)) {
                        throw new RuntimeException('Checkpoint failed.');
                    }
                    $this->line(($i + 1).'/30 '.($row['ai'] === null ? 'failed' : 'graded'));
                }
                $rows[] = $row;
            }
            $summary = app(EllipseReport::class)->export($dir, $meta, $rows);
            $this->info(json_encode($summary, JSON_THROW_ON_ERROR));

            return $summary['paired'] === count($rows) || $this->option('report-only') ? self::SUCCESS : self::FAILURE;
        } finally {
            fclose($lock);
        }
    }
}
