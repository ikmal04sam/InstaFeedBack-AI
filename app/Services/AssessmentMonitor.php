<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class AssessmentMonitor
{
    // Instrument student evaluation only. Tutor traffic and research runs are separate.
    public function measure(string $channel, callable $evaluate): array
    {
        $start = hrtime(true);
        $outcome = 'completed';
        try {
            $result = $evaluate();

            return $result;
        } catch (Throwable $error) {
            $message = $error->getMessage();
            $outcome = match (true) {
                str_contains($message, 'LanguageTool') => 'grammar',
                str_contains($message, 'guidance') => 'retrieval',
                str_contains($message, 'Flask'),str_contains($message, 'unavailable') => 'service',
                $error instanceof \RuntimeException => 'validation',
                default => 'unexpected',
            };
            throw $error;
        } finally {
            try {
                DB::table('assessment_events')->insert([
                    'recorded_at' => now(),
                    'channel' => $channel, 'outcome' => $outcome,
                    'duration_ms' => (int) round((hrtime(true) - $start) / 1e6),
                    'cache_hit' => $result['analysis']['guidance_cache_hit'] ?? null,
                    'warnings' => count($result['analysis']['checks']['warnings'] ?? []),
                ]);
            } catch (Throwable) {
                Log::warning('Could not record assessment telemetry.');
            }
        }
    }
}
