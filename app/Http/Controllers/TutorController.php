<?php

namespace App\Http\Controllers;

use App\Models\TutorTurn;
use App\Services\EssayTutor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use RuntimeException;

class TutorController extends Controller
{
    public function ask(Request $request, int $essay, EssayTutor $tutor): RedirectResponse
    {
        $record = $request->user()->essays()->findOrFail($essay);
        $question = $request->validate(['question' => ['required', 'string', 'max:600']])['question'];
        $history = TutorTurn::recent($record->id, 3)->map->only(['question', 'answer'])->all();
        $lock = Cache::lock('tutor:'.$request->user()->id, 540);
        if (! $lock->get()) {
            return back()->withErrors(['question' => 'Wait for the tutor to finish your previous question.']);
        }
        try {
            $reply = $tutor->reply($record, $question, $history);
            TutorTurn::create(['essay_id' => $record->id, 'question' => $question, ...$reply]);
        } catch (RuntimeException $error) {
            Log::warning('Essay tutor unavailable', ['exception' => $error::class]);

            return back()->withErrors(['question' => 'The tutor could not finish answering. Your question is still here. Please retry.']);
        } finally {
            $lock->release();
        }

        return back();
    }

    public function clear(Request $request, int $essay): RedirectResponse
    {
        $record = $request->user()->essays()->findOrFail($essay);
        TutorTurn::where('essay_id', $record->id)->delete();
        Inertia::clearHistory();

        return back();
    }
}
