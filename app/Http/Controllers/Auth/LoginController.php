<?php

namespace App\Http\Controllers\Auth;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Login and logout for teachers and students (UC-1.1 B, UC-2.1).
 */
class LoginController extends Controller
{
    /**
     * Show the login page.
     */
    public function create(): Response
    {
        return Inertia::render('Auth/Login');
    }

    /** How long "Keep me signed in" lasts (Sprint 5, U4): 30 days, in minutes. */
    public const REMEMBER_MINUTES = 60 * 24 * 30;

    /**
     * Log the user in.
     *
     * Only "active" accounts can log in. Invited accounts must activate first,
     * and deactivated accounts are refused. Every failure shows the same
     * message, so nobody can find out which email addresses exist.
     *
     * "Keep me signed in" (Sprint 5, U4) sets Laravel's remember cookie for 30 days, so a student
     * who opens the app at the door of an event is still signed in. Without it the session ends
     * as before, after SESSION_LIFETIME minutes of inactivity.
     */
    public function store(Request $request): HttpResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        Auth::guard('web')->setRememberDuration(self::REMEMBER_MINUTES);

        if (! Auth::attempt([...$credentials, 'status' => 'active'], $request->boolean('remember'))) {
            throw ValidationException::withMessages([
                'email' => __('auth.login.failed'),
            ]);
        }

        $request->session()->regenerate();

        $user = $request->user();

        // Administrators work in the Filament admin panel.
        if ($user->hasRole(UserRole::Admin)) {
            return Inertia::location('/admin');
        }

        // First login with a temporary password (UC-2.1 A).
        if ($user->must_change_password) {
            return redirect()->route('password.change');
        }

        return redirect()->intended(route('home'));
    }

    /**
     * Log the user out.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
