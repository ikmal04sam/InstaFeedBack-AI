<?php

namespace App\Http\Controllers;

use App\Models\UatResponse;
use App\Services\UatReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UatController extends Controller
{
    public function index(Request $request): Response
    {
        $record = UatResponse::where('user_id', $request->user()->id)->first();

        return Inertia::render('uat', ['questions' => config('uat'), 'existing' => $record?->answers]);
    }

    public function save(Request $request): RedirectResponse
    {
        $rules = [
            'consent' => ['accepted'],
            'device' => ['required', 'string', 'in:Phone,Tablet,Laptop,Desktop'],
            'tasks' => ['required', 'array', 'list', 'size:7'],
            'tasks.*' => ['required', 'array:outcome,active,wait'],
            'tasks.*.outcome' => ['required', 'string', 'in:Unaided,Assisted,Unsuccessful,Skipped'],
            'tasks.*.active' => ['present', 'nullable', 'integer', 'between:0,86400'],
            'tasks.*.wait' => ['present', 'nullable', 'integer', 'between:0,86400'],
            'ratings' => ['required', 'array', 'list', 'size:8'],
            'ratings.*' => ['nullable', 'string', 'in:1,2,3,4,5,NA'],
            'comments' => ['required', 'array', 'list', 'size:3'],
            'comments.*' => ['nullable', 'string', 'max:800'],
        ];
        $answers = $request->validate($rules);
        unset($answers['consent']);
        foreach ($answers['tasks'] as $i => $entry) {
            if ($entry['outcome'] === 'Skipped') {
                $answers['tasks'][$i] = ['outcome' => 'Skipped', 'active' => null, 'wait' => null];
            }
        }
        UatResponse::updateOrCreate(['user_id' => $request->user()->id], ['answers' => $answers, 'consented_at' => now()]);
        Inertia::clearHistory();

        return to_route('uat.index');
    }

    public function withdraw(Request $request): RedirectResponse
    {
        UatResponse::where('user_id', $request->user()->id)->delete();
        Inertia::clearHistory();

        return to_route('uat.index');
    }

    public function results(UatReport $report): Response
    {
        return Inertia::render('uat-results', ['report' => $report->build(true)]);
    }

    public function export(UatReport $report): StreamedResponse
    {
        $data = $report->build();

        return response()->streamDownload(function () use ($data) {
            $stream = fopen('php://output', 'w');
            $write = fn (...$fields) => fputcsv($stream, $fields, ',', '"', '');
            $write('item', 'question', 'metric', 'value');
            $write('study', 'All responses', 'count', $data['count']);
            foreach ($data['devices'] as $name => $count) {
                $write('device', $name, 'count', $count);
            }
            foreach (['tasks' => 'T', 'ratings' => 'Q'] as $key => $prefix) {
                foreach ($data[$key] as $i => $row) {
                    $label = $row['label'];
                    unset($row['label']);
                    foreach ($row as $metric => $value) {
                        if ($metric === 'distribution') {
                            foreach ($value as $j => $count) {
                                $write($prefix.($i + 1), $label, 'rating_'.($j + 1), $count);
                            }
                        } else {
                            $write($prefix.($i + 1), $label, match ($metric) {
                                'active','wait' => 'median_'.$metric.'_seconds','percent' => 'unaided_percent',default => $metric
                            }, $value);
                        }
                    }
                }
            }
            fclose($stream);
        }, 'uat-summary.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
