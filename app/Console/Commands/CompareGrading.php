<?php

namespace App\Console\Commands;

use App\Services\GradingComparison;
use App\Services\OllamaEssayEvaluator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

class CompareGrading extends Command
{
    protected $signature = 'writing:compare {--brief : Test shorter lists against the recorded original scores} {--report-only : Rebuild paired exports without grading}';

    protected $description = 'Compare original and focused provisional grading on the ELLIPSE holdout';

    public function handle(OllamaEssayEvaluator $grader): int
    {
        $base = storage_path('app/private/');
        $input = $base.'ellipse-holdout-12.json';
        $pilot = $base.'ellipse-pilot-30.json';
        $cases = is_file($input) ? json_decode(file_get_contents($input), true) : null;
        $seen = is_file($pilot) ? json_decode(file_get_contents($pilot), true) : null;
        $validator = Validator::make(compact('cases', 'seen'), [
            'cases' => 'required|array|list|size:12',
            'cases.*.id' => 'required|string|distinct|regex:/^[A-Za-z0-9][A-Za-z0-9_-]{0,63}$/D',
            'cases.*.content' => 'required|string|min:30|max:15000',
            'cases.*.ellipse_scores.Overall' => 'required|numeric|between:1,5',
            'seen' => 'required|array|list|size:30',
            'seen.*.id' => 'required|string',
            'seen.*.content' => 'required|string',
        ]);
        if ($validator->fails()) {
            $this->error('Check pilot and holdout files. '.$validator->errors()->first());

            return self::FAILURE;
        }
        $ids = array_column($seen, 'id');
        $texts = array_map('trim', array_column($seen, 'content'));
        foreach ($cases as $case) {
            if (in_array($case['id'], $ids, true) || in_array(trim($case['content']), $texts, true)) {
                $this->error('Duplicate or overlapping holdout case.');

                return self::FAILURE;
            }
            $texts[] = trim($case['content']);
        }

        $brief = $this->option('brief');
        $dir = $base.($brief ? 'ellipse-brief' : 'ellipse-comparison');
        File::ensureDirectoryExists($dir, 0700);
        $lock = fopen($dir.'/run.lock', 'c');
        if (! flock($lock, LOCK_EX | LOCK_NB)) {
            $this->error('Comparison already running.');

            return self::FAILURE;
        }
        try {
            $meta = ['holdout' => hash_file('sha256', $input), 'model' => config('services.ollama.model'), 'rubric' => config('essay_rubric.version'), 'profile' => 'focused-v1', 'retrieval' => true];
            if ($brief) {
                $source = $base.'ellipse-comparison/results.json';
                $baseline = is_file($source) ? json_decode(file_get_contents($source), true, 512, JSON_THROW_ON_ERROR) : null;
                if (($baseline['metadata'] ?? null) !== $meta) {
                    $this->error('Run the same original comparison first.');

                    return self::FAILURE;
                }
                $meta['profile'] = 'brief-v1';
                $meta['baseline_sha256'] = hash_file('sha256', $source);
            }
            $file = $dir.'/progress.json';
            $run = is_file($file) ? json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR) : ['metadata' => $meta, 'cases' => []];
            if ($run['metadata']['holdout'] !== $meta['holdout'] || (! $this->option('report-only') && $run['metadata'] !== $meta)) {
                $this->error('Run settings or holdout changed.');

                return self::FAILURE;
            }
            foreach ($cases as $i => $case) {
                $order = $i % 2 ? ['focused', 'original'] : ['original', 'focused'];
                $run['cases'][$i] ??= ['id' => $case['id'], 'human' => (float) $case['ellipse_scores']['Overall'], 'first' => $order[0]];
                if ($brief) {
                    $order = ['brief'];
                    $run['cases'][$i]['first'] = 'original';
                    $run['cases'][$i]['original'] = $baseline['cases'][$i]['original'];
                }
                foreach ($order as $mode) {
                    if (isset($run['cases'][$i][$mode])) {
                        continue;
                    }
                    if ($this->option('report-only')) {
                        $this->error('Comparison still incomplete.');

                        return self::FAILURE;
                    }
                    $start = hrtime(true);
                    try {
                        $result = $grader->analyze(trim($case['content']), null, null, true, $meta['model'], $mode);
                        if ($result['score_max'] !== 40) {
                            throw new RuntimeException('Unexpected scale.');
                        }
                        $checks = $result['analysis']['checks'];
                        $data = ['ai' => $result['score'], 'components' => array_map(fn ($c) => $c['score'], $result['analysis']['rubric']['components']),
                            'matched' => $checks['matched'], 'suggestions' => $checks['suggestions'], 'cache_hit' => $result['analysis']['guidance_cache_hit']];
                    } catch (RuntimeException $error) {
                        $this->warn($error->getMessage());
                        $data = ['ai' => null];
                    }
                    $data['elapsed_ms'] = (int) round((hrtime(true) - $start) / 1e6);
                    $run['cases'][$i][$mode] = $data;
                    File::replace($file, json_encode($run, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
                    $this->line(($i + 1).'/12 '.$mode.' '.($data['ai'] === null ? 'failed' : 'graded').' '.$data['elapsed_ms'].' ms');
                }
            }
            $summary = app(GradingComparison::class)->export($dir, $run);
            $this->info(json_encode($summary, JSON_THROW_ON_ERROR));

            return $summary['paired'] === 12 ? self::SUCCESS : self::FAILURE;
        } finally {
            fclose($lock);
        }
    }
}
