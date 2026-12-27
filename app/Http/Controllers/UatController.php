<?php

namespace App\Http\Controllers;

use App\Models\UatResponse;
use App\Models\UsabilityResponse;
use App\Services\SystemUsabilityScale;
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
        $record = UsabilityResponse::where('user_id', $request->user()->id)->first();

        return Inertia::render('uat', [
            'questions' => ['tasks' => config('uat.tasks'), 'sus' => SystemUsabilityScale::ITEMS,
                'ratings' => UatReport::ratingLabels(false), 'comments' => config('uat.comments')],
            'existing' => $record?->answers,
            'earlier' => UatResponse::where('user_id', $request->user()->id)->exists(),
        ]);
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
            'sus' => ['required', 'array', 'list', 'size:10'],
            'sus.*' => ['required', 'integer', 'between:1,5', 'regex:/^[1-5]$/D'],
            'ratings' => ['required', 'array', 'list', 'size:'.count(UatReport::ratingLabels(false))],
            'ratings.*' => ['nullable', 'string', 'in:1,2,3,4,5,NA'],
            'comments' => ['required', 'array', 'list', 'size:3'],
            'comments.*' => ['nullable', 'string', 'max:800'],
        ];
        $answers = $request->validate($rules, [
            'sus.required' => 'Please answer all ten usability statements.',
            'sus.*.required' => 'Please select a response for usability statement :position.',
        ]);
        $answers['sus'] = array_map('intval', $answers['sus']);
        unset($answers['consent']);
        foreach ($answers['tasks'] as $i => $entry) {
            if ($entry['outcome'] === 'Skipped') {
                $answers['tasks'][$i] = ['outcome' => 'Skipped', 'active' => null, 'wait' => null];
            }
        }
        UsabilityResponse::updateOrCreate(['user_id' => $request->user()->id], ['answers' => $answers, 'consented_at' => now()]);
        Inertia::clearHistory();

        return to_route('uat.index');
    }

    public function withdraw(Request $request): RedirectResponse
    {
        UsabilityResponse::where('user_id', $request->user()->id)->delete();
        Inertia::clearHistory();

        return to_route('uat.index');
    }

    public function withdrawEarlier(Request $request): RedirectResponse
    {
        UatResponse::where('user_id', $request->user()->id)->delete();
        Inertia::clearHistory();

        return to_route('uat.index');
    }

    public function results(Request $request, UatReport $report): Response
    {
        return Inertia::render('uat-results', ['report' => $report->build(true, $request->boolean('earlier'))]);
    }

    public function export(Request $request, UatReport $report): StreamedResponse
    {
        $data = $report->build(false, $request->boolean('earlier'));

        return response()->streamDownload(function () use ($data) {
            $stream = fopen('php://output', 'w');
            $write = fn (...$fields) => fputcsv($stream, $fields, ',', '"', '');
            $write('item', 'question', 'metric', 'value');
            $write('study', 'Questionnaire', 'version', $data['earlier'] ? 'UAT only' : 'UAT and SUS');
            $write('study', 'All responses', 'count', $data['count']);
            if ($data['sus'] !== null) {
                foreach (['count', 'mean', 'median'] as $metric) {
                    $write('SUS', 'System Usability Scale (0-100)', $metric, $data['sus'][$metric]);
                }
                foreach ($data['sus']['distribution'] as $range => $count) {
                    $write('SUS', $range, 'frequency', $count);
                }
                foreach ($data['sus']['scores'] as $score) {
                    $write('SUS', 'Individual score without account details', 'score', $score);
                }
            }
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
        }, $data['earlier'] ? 'uat-earlier.csv' : 'uat-sus-summary.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
