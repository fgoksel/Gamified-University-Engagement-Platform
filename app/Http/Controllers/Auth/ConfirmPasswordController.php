<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Confirm your password" (Sprint 5, U28): asked before adding or removing a passkey, unless the
 * password was typed in the last three hours (auth.password_timeout). Laravel's password.confirm
 * middleware sends people here, so someone who finds a phone left signed in cannot add their own
 * passkey to the account.
 */
class ConfirmPasswordController extends Controller
{
    public function show(): Response
    {
        return Inertia::render('Auth/ConfirmPassword');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(
            ['password' => ['required', 'string', 'current_password']],
            ['password.current_password' => __('auth.confirm.wrong')],
        );

        $request->session()->passwordConfirmed();

        return redirect()->intended(route('profile.edit'));
    }
}
