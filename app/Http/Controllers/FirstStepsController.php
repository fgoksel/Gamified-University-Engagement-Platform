<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The first-steps list on a student's Home (Sprint 5, U23) can be closed for good.
 */
class FirstStepsController extends Controller
{
    public function dismiss(Request $request): RedirectResponse
    {
        $request->user()->forceFill(['onboarding_dismissed_at' => now()])->save();

        return back();
    }
}
