<?php

namespace App\Console\Commands;

use App\Services\AssessmentMetrics;
use App\Services\OllamaEssayEvaluator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

class EvaluateWriting extends Command
{
    protected $signature = 'writing:evaluate {input : JSON file containing anonymised cases} {output : New JSON results path} {--model= : Local Ollama model for this run only} {--repeats=1 : Runs per condition per essay}';

    protected $description = 'Compare teacher marks with matched assessments with and without retrieval';

    public function handle(OllamaEssayEvaluator $evaluator, AssessmentMetrics $metrics): int
    {
        $model = $this->option('model') ?? config('services.ollama.model');
        if (! is_string($model) || ! preg_match('~^[a-zA-Z0-9][a-zA-Z0-9_./:-]{0,127}$~D', $model)) {
            $this->error('Provide an installed local model name.');

            return self::FAILURE;
        }
        $repeats = filter_var($this->option('repeats'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 20]]);
        if (! $repeats) {
            $this->error('Use 1 to 20 repetitions.');

            return self::FAILURE;
        }
        $path = $this->argument('input');
        $cases = is_file($path) && is_readable($path) ? json_decode(file_get_contents($path), true) : null;
        $validator = Validator::make(['cases' => $cases], [
            'cases' => ['required', 'array', 'list', 'min:1'],
            'cases.*.id' => ['required', 'string', 'distinct', 'max:64'],
            'cases.*.content' => ['required', 'string', 'min:30', 'max:15000'],
            'cases.*.grammar' => ['sometimes', 'array', 'list'],
            'cases.*.grammar.*' => ['array:offset,length'],
            'cases.*.grammar.*.offset' => ['required', 'integer', 'min:0'],
            'cases.*.grammar.*.length' => ['required', 'integer', 'min:0'],
            'cases.*.task' => ['nullable', 'string', 'max:3000'],
            'cases.*.human' => ['required', 'array:language,organisation,task_fulfilment'],
            'cases.*.human.language' => ['required', 'integer', 'between:0,20'],
            'cases.*.human.organisation' => ['required', 'integer', 'between:0,20'],
            'cases.*.human.task_fulfilment' => ['sometimes', 'integer', 'between:0,20'],
        ]);
        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }
        foreach ($cases as $case) {
            $units = strlen(mb_convert_encoding(trim($case['content']), 'UTF-16LE', 'UTF-8')) / 2;
            foreach ($case['grammar'] ?? [] as $span) {
                if ($units < $span['offset'] + $span['length']) {
                    $this->error('Grammar span outside the trimmed essay.');

                    return self::FAILURE;
                }
            }
            if (filled($case['task'] ?? null) !== isset($case['human']['task_fulfilment'])) {
                $this->error('Supply a task fulfilment mark exactly when the question is present.');

                return self::FAILURE;
            }
        }
        $out = @fopen($this->argument('output'), 'xb');
        if (! $out) {
            $this->error('Choose a new writable output file. Existing results are never overwritten.');

            return self::FAILURE;
        }
        $rows = [];
        $summary = [];
        $failed = 0;
        foreach ($cases as $i => $case) {
            for ($repeat = 1; $repeat <= $repeats; $repeat++) {
                $scale = 20 * count($case['human']);
                $row = ['repeat' => $repeat, 'id' => $case['id'], 'maximum' => $scale, 'human' => $case['human'], 'human_total' => array_sum($case['human'])];
                // Alternate order so one condition does not always pay the model startup cost.
                foreach ((($i + $repeat - 1) % 2 ? [false, true] : [true, false]) as $enabled) {
                    $mode = $enabled ? 'rag' : 'baseline';
                    $start = hrtime(true);
                    try {
                        $result = $evaluator->analyze(trim($case['content']), $case['task'] ?? null, null, $enabled, $model);
                        $marks = array_map(fn ($c) => $c['score'], $result['analysis']['rubric']['components']);
                        if (isset($case['grammar']) && ! isset($row['grammar'])) {
                            $row['grammar'] = $metrics->spans($case['grammar'], $result['analysis']['grammar']['issues'] ?? []);
                        }
                        $row[$mode] = ['cache_hit' => $result['analysis']['guidance_cache_hit'] ?? false, 'marks' => $marks, 'score' => $result['score'], 'error' => $result['score'] - $row['human_total']];
                    } catch (RuntimeException $e) {
                        $row[$mode] = ['failed' => true];
                        $failed++;
                        $this->warn($case['id'].' '.$mode.' failed: '.$e->getMessage());
                    }
                    $row[$mode]['elapsed_ms'] = (int) round((hrtime(true) - $start) / 1e6);
                }
                $rows[] = $row;
            }
        }
        foreach (collect($rows)->groupBy('maximum') as $scale => $group) {
            $pairs = $group->filter(fn ($r) => isset($r['rag']['error'],$r['baseline']['error']));
            $summary[$scale] = ['distinct_cases' => $group->unique('id')->count(), 'grammar' => $metrics->grammar($group), 'attempted' => $group->count(), 'paired' => $pairs->count()];
            foreach (['rag', 'baseline'] as $mode) {
                $summary[$scale][$mode] = [
                    ...$metrics->scores($pairs, $mode),
                    'failed' => $group->filter(fn ($r) => isset($r[$mode]['failed']))->count(),
                    'mean_absolute_error' => $pairs->avg(fn ($r) => abs($r[$mode]['error'])),
                    'mean_signed_error' => $pairs->avg(fn ($r) => $r[$mode]['error']),
                    'mean_elapsed_ms' => $pairs->avg(fn ($r) => $r[$mode]['elapsed_ms']),
                ];
            }
        }
        $json = json_encode(['repeats' => $repeats, 'generated_at' => now()->toIso8601String(), 'model' => $model,
            'rubric' => config('essay_rubric.version'), 'summary' => $summary, 'cases' => $rows], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
        $written = fwrite($out, $json);
        fclose($out);
        if ($written !== strlen($json)) {
            $this->error('Results file incomplete.');

            return self::FAILURE;
        }
        $this->info(count($rows).' paired attempts. '.$failed.' assessment failures.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
