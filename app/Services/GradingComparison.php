<?php

namespace App\Services;

use Illuminate\Support\Facades\File;

class GradingComparison
{
    public function __construct(private EllipseReport $ranks) {}

    public function summarize(array $cases, string $variant): array
    {
        $pairs = collect($cases)->filter(fn ($row) => isset($row['original']['ai'],$row[$variant]['ai']))->values();
        $summary = ['total' => count($cases), 'paired' => $pairs->count()];
        foreach (['original', $variant] as $mode) {
            $scores = $pairs->map(fn ($r) => ['human' => $r['human'], 'ai' => $r[$mode]['ai'], 'attempts' => []])->all();
            $rows = $pairs->pluck($mode);
            $summary[$mode] = [
                'failed' => count(array_filter($cases, fn ($row) => ! isset($row[$mode]['ai']))),
                'rho' => $this->ranks->compare($scores)['summary']['spearman'],
                'median_ms' => $rows->median('elapsed_ms'),
                'mean_ms' => $rows->avg('elapsed_ms'),
                'under_minute' => $rows->where('elapsed_ms', '<', 60000)->count(),
                'distinct_marks' => $rows->pluck('ai')->unique()->count(),
                'min' => $rows->min('ai'), 'max' => $rows->max('ai'),
                'matched' => $rows->sum('matched'), 'suggestions' => $rows->sum('suggestions'),
                'cache_hits' => $rows->where('cache_hit', true)->count(),
            ];
        }
        $summary['faster'] = $pairs->filter(fn ($p) => $p[$variant]['elapsed_ms'] < $p['original']['elapsed_ms'])->count();
        $summary['median_saved_ms'] = $pairs->map(fn ($p) => $p['original']['elapsed_ms'] - $p[$variant]['elapsed_ms'])->median();

        return $summary;
    }

    public function export(string $dir, array $run): array
    {
        $variant = $run['metadata']['profile'] === 'brief-v1' ? 'brief' : 'focused';
        $summary = $this->summarize($run['cases'], $variant);
        $report = [...$run, 'summary' => $summary];
        $csv = fopen('php://temp', 'w+');
        fputcsv($csv, ['id', 'ellipse_overall', 'first', 'original_score_40', $variant.'_score_40', 'original_ms', $variant.'_ms', 'original_matched', 'original_suggestions', $variant.'_matched', $variant.'_suggestions'], ',', '"', '');
        foreach ($run['cases'] as $row) {
            $a = $row['original'];
            $b = $row[$variant];
            fputcsv($csv, [$row['id'], $row['human'], $row['first'], $a['ai'], $b['ai'], $a['elapsed_ms'], $b['elapsed_ms'], $a['matched'] ?? null, $a['suggestions'] ?? null, $b['matched'] ?? null, $b['suggestions'] ?? null], ',', '"', '');
        }
        rewind($csv);
        $html = view('grading-comparison', $report)->render();
        File::replace($dir.'/results.csv', stream_get_contents($csv));
        fclose($csv);
        File::replace($dir.'/report.html', $html);
        File::replace($dir.'/results.json', json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

        return $summary;
    }

    public function published(bool $brief = false): ?array
    {
        $dir = storage_path($brief ? 'app/private/ellipse-brief/' : 'app/private/ellipse-comparison/');
        foreach (['results.json', 'report.html', 'results.csv'] as $file) {
            if (! is_file($dir.$file)) {
                return null;
            }
        }

        return json_decode(file_get_contents($dir.'results.json'), true)['summary'] ?? null;
    }
}
