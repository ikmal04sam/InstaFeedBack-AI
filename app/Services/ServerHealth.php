<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Throwable;

class ServerHealth
{
    public function snapshot(): array
    {
        $local = $this->website('http://127.0.0.1:8787/up', [
            'Host' => 'instafeedback.xyz', 'X-Forwarded-Proto' => 'https',
        ]);
        $tunnel = $this->tunnel();
        $public = $this->website('https://instafeedback.xyz/up');
        $host = $this->resources();

        try {
            $database = DB::connection()->getDriverName() === 'pgsql'
                ? (DB::selectOne('select 1 as ready')->ready == 1 ? 'online' : 'unavailable')
                : 'not configured';
        } catch (Throwable) {
            $database = 'unavailable';
        }

        return [
            'local' => $local, 'public' => $public, 'database' => $database,
            'tunnel' => $tunnel, ...$host,
            'checked' => now('Asia/Kuala_Lumpur')->format('H:i:s'),
        ];
    }

    private function website(string $url, array $headers = []): string
    {
        try {
            $response = Http::withoutRedirecting()->connectTimeout(2)->timeout(3)
                ->withHeaders($headers + ['Cache-Control' => 'no-cache'])->get($url);
            if (! $response->ok()) {
                return 'HTTP '.$response->status();
            }

            return str_contains($response->body(), 'Application up') ? 'online' : 'unexpected page';
        } catch (Throwable $error) {
            return str_contains($error->getMessage(), 'cURL error 60:') ? 'certificate error' : 'unreachable';
        }
    }

    private function tunnel(): array
    {
        try {
            $result = Http::withoutRedirecting()->connectTimeout(1)->timeout(2)
                ->get('http://127.0.0.1:20241/ready');
            $count = $result->json('readyConnections');
            if (is_int($count) && $count >= 0) {
                return ['state' => $result->ok() && $count > 0 ? 'connected' : 'not ready', 'connections' => $count];
            }
        } catch (Throwable) {
            // A missing metrics listener cannot prove that the tunnel is down.
        }

        return ['state' => 'unknown', 'connections' => null];
    }

    private function resources(): array
    {
        $data = [];
        try {
            $result = Process::timeout(5)->run([
                'C:/Windows/System32/WindowsPowerShell/v1.0/powershell.exe',
                '-NoProfile', '-NonInteractive', '-ExecutionPolicy', 'Bypass', '-File', base_path('deploy/health.ps1'),
            ]);
            if ($result->successful()) {
                $data = json_decode($result->output(), true) ?: [];
            }
        } catch (Throwable) {
            // The web server may not have access to Windows performance counters.
        }
        $disk = null;
        try {
            $total = disk_total_space(storage_path());
            $free = disk_free_space(storage_path());
            if ($total && $free !== false) {
                $disk = 100 * (1 - $free / $total);
            }
        } catch (Throwable) {
            // Leave the disk reading unavailable.
        }
        $percent = static fn ($value) => is_numeric($value) && $value >= 0 && $value <= 100
            ? round((float) $value, 1) : null;

        return [
            'worker' => in_array($data['worker'] ?? null, ['running', 'stopped'], true) ? $data['worker'] : 'unknown',
            'cpu' => $percent($data['cpu'] ?? null),
            'ram' => $percent($data['ram'] ?? null),
            'disk' => $percent($disk),
        ];
    }
}
