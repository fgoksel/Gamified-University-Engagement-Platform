<?php

namespace App\Http\Controllers;

use App\Services\Powers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The first-steps list on a student's Home (Sprint 5, U23) can be closed for good.
 */
class FirstStepsController extends Controller
{
    public function dismiss(Request $request, Powers $powers): RedirectResponse
    {
        // The list is on the Home of the people who earn points.
        abort_unless($powers->earnsPoints($request->user()), 403);

        $request->user()->forceFill(['onboarding_dismissed_at' => now()])->save();

        return back();
    }
}
