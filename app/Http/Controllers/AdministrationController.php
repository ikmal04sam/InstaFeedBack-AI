<?php

namespace App\Http\Controllers;

use App\Services\AdministrationReport;
use App\Services\RAGService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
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
            'health' => Inertia::defer(fn () => $rag->status()),
        ]);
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
