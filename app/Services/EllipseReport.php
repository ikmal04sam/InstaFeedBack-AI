<?php

namespace App\Services;

class EllipseReport
{
    public function progress(): ?array
    {
        $dir = storage_path('app/private/ellipse-pilot/');
        if (! is_file($dir.'manifest.json')) {
            return null;
        }
        $files = glob($dir.'case-*.json') ?: [];
        $status = ['processed' => count($files), 'ready' => false, 'rho' => null, 'paired' => null];
        $lock = fopen($dir.'run.lock', 'r');
        try {
            if (! flock($lock, LOCK_SH | LOCK_NB) || ! is_file($dir.'results.json') || ! is_file($dir.'report.html') || ! is_file($dir.'results.csv')) {
                return $status;
            }
            $data = json_decode(file_get_contents($dir.'results.json'), true);
            $summary = $data['summary'] ?? null;
            if (! $summary || $summary['pending'] || count($files) !== $summary['total']) {
                return $status;
            }
            foreach ($files as $file) {
                if (filemtime($file) > filemtime($dir.'results.json')) {
                    return $status;
                }
            }

            return ['processed' => count($files), 'ready' => true, 'rho' => $summary['spearman'], 'paired' => $summary['paired']];
        } finally {
            fclose($lock);
        }
    }

    // Ascending average ranks, including ties. Preserve the original case keys.
    private function ranks(array $values): array
    {
        asort($values, SORT_NUMERIC);
        $keys = array_keys($values);
        $ranks = [];
        for ($i = 0; $i < count($keys); $i = $end) {
            $end = $i + 1;
            while (isset($keys[$end]) && $values[$keys[$end]] == $values[$keys[$i]]) {
                $end++;
            }
            for ($j = $i; $j < $end; $j++) {
                $ranks[$keys[$j]] = ($i + 1 + $end) / 2;
            }
        }

        return $ranks;
    }

    public function compare(array $rows): array
    {
        $paired = array_filter($rows, fn ($r) => $r['ai'] !== null);
        $x = $this->ranks(array_map(fn ($r) => $r['human'], $paired));
        $y = $this->ranks(array_map(fn ($r) => $r['ai'], $paired));
        $mean = (count($paired) + 1) / 2;
        $xx = $yy = $xy = 0;
        $failed = $pending = $attempts = $errors = 0;
        foreach ($rows as $i => $row) {
            $rows[$i]['human_rank'] = $x[$i] ?? null;
            $rows[$i]['ai_rank'] = $y[$i] ?? null;
            $attempts += count($row['attempts']);
            $errors += count(array_filter($row['attempts'], fn ($a) => ! $a['success']));
            if (! isset($x[$i])) {
                if ($row['attempts']) {
                    $failed++;
                } else {
                    $pending++;
                }

                continue;
            }
            $a = $x[$i] - $mean;
            $b = $y[$i] - $mean;
            $xx += $a * $a;
            $yy += $b * $b;
            $xy += $a * $b;
        }

        return ['summary' => ['total' => count($rows), 'paired' => count($paired), 'failed' => $failed, 'pending' => $pending,
            'attempts' => $attempts, 'failed_attempts' => $errors, 'spearman' => $xx && $yy ? $xy / sqrt($xx * $yy) : null],
            'cases' => $rows];
    }

    public function export(string $dir, array $meta, array $rows): array
    {
        $report = ['metadata' => $meta, 'generated_at' => now()->toIso8601String(), ...$this->compare($rows)];
        $csv = fopen('php://temp', 'w+');
        fputcsv($csv, ['id', 'status', 'ellipse_overall_1_5', 'ai_total_40', 'language_20', 'organisation_20', 'human_rank', 'ai_rank', 'attempts', 'total_elapsed_ms'], ',', '"', '');
        foreach ($report['cases'] as $r) {
            $status = $r['ai'] !== null ? 'graded' : ($r['attempts'] ? 'failed' : 'pending');
            fputcsv($csv, [$r['id'], $status, $r['human'], $r['ai'], $r['components']['language'] ?? null, $r['components']['organisation'] ?? null,
                $r['human_rank'], $r['ai_rank'], count($r['attempts']), array_sum(array_column($r['attempts'], 'elapsed_ms'))], ',', '"', '');
        }
        rewind($csv);
        $files = ['results.json' => json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), 'results.csv' => stream_get_contents($csv),
            'report.html' => view('ellipse-report', $report)->render()];
        fclose($csv);
        foreach ($files as $name => $contents) {
            $file = $dir.'/'.$name;
            file_put_contents($file.'.tmp', $contents);
            rename($file.'.tmp', $file);
        }

        return $report['summary'];
    }
}
