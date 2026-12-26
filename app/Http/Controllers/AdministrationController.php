<?php

namespace App\Http\Controllers;

use App\Services\AdministrationReport;
use App\Services\DatabaseBackups;
use App\Services\EllipseReport;
use App\Services\GradingComparison;
use App\Services\RAGService;
use App\Services\ServerHealth;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdministrationController extends Controller
{
    private function days(Request $request): int
    {
        $days = $request->integer('days', 30);

        return in_array($days, [7, 30, 90], true) ? $days : 30;
    }

    public function index(Request $request, AdministrationReport $report, RAGService $rag): Response
    {
        return Inertia::render('administration', [
            'report' => fn () => $report->build($this->days($request)),
            'backup' => fn () => app(DatabaseBackups::class)->status(),
            'health' => Inertia::defer(fn () => $rag->status()),
            'server' => Inertia::defer(fn () => app(ServerHealth::class)->snapshot(), 'server'),
        ]);
    }

    public function ellipse(string $format, EllipseReport $pilot): BinaryFileResponse
    {
        abort_unless($pilot->progress()['ready'] ?? false, 404);

        return $this->researchFile('ellipse-pilot', 'ellipse', $format);
    }

    public function comparison(string $format, GradingComparison $comparison): BinaryFileResponse
    {
        abort_unless($comparison->published(), 404);

        return $this->researchFile('ellipse-comparison', 'comparison', $format);
    }

    public function brief(string $format, GradingComparison $comparison): BinaryFileResponse
    {
        abort_unless($comparison->published(true), 404);

        return $this->researchFile('ellipse-brief', 'brief', $format);
    }

    private function researchFile(string $folder, string $prefix, string $format): BinaryFileResponse
    {
        $name = $format === 'html' ? 'report.html' : 'results.'.$format;
        $path = storage_path('app/private/'.$folder.'/'.$name);
        $headers = ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];
        if ($format === 'html') {
            $headers['Content-Security-Policy'] = "default-src 'none'; style-src 'unsafe-inline'; frame-ancestors 'none'; base-uri 'none'";
            $headers['Content-Type'] = 'text/html; charset=utf-8';

            return response()->file($path, $headers);
        }

        return response()->download($path, $prefix.'-'.$name, $headers);
    }

    public function export(Request $request, AdministrationReport $report): StreamedResponse
    {
        $rows = $report->build($this->days($request))['daily'];

        return response()->streamDownload(function () use ($rows) {
            $file = fopen('php://output', 'w');
            fputcsv($file, array_keys($rows[0]), ',', '"', '');
            foreach ($rows as $row) {
                fputcsv($file, array_values($row), ',', '"', '');
            }
            fclose($file);
        }, 'assessment-stats-'.$rows[0]['date'].'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
