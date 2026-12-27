<?php

namespace App\Http\Controllers;

use App\Services\PracticeSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PracticeController extends Controller
{
    public function answer(Request $request, PracticeSession $practice): RedirectResponse
    {
        $fields = $request->validate(['id' => 'required|string|max:50', 'choice' => 'required|string|max:200']);
        $practice->check($request->user(), $fields['id'], $fields['choice']);

        return back();
    }

    public function goal(Request $request): RedirectResponse
    {
        $fields = $request->validate(['goal' => 'required|integer|min:1|max:50']);
        $request->user()->forceFill(['weekly_goal' => $fields['goal']])->save();

        return back();
    }
}
