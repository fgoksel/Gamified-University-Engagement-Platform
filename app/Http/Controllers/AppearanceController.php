<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Saves the theme picked in Profile to users.appearance, so it is loaded again at the next login,
 * on any device: light, dark, or "system", which follows the device's own setting (Sprint 5, U21).
 */
class AppearanceController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'appearance' => ['required', Rule::in(['light', 'dark', 'system'])],
        ]);

        $request->user()->update($validated);

        return back();
    }
}
