<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Changes the language of the app (Sprint 5, U10). A signed-in person's choice is saved to the
 * account, so it follows them to every device; a guest's is kept in the session and in a cookie,
 * so the login page keeps it too. The page is loaded again afterwards, because the browser reads
 * the language from <html lang> once per load.
 */
class LocaleController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'locale' => ['required', 'string', Rule::in(SetLocale::available())],
        ]);

        $request->user()?->update(['locale' => $validated['locale']]);
        $request->session()->put(SetLocale::COOKIE, $validated['locale']);

        return back()->withCookie(cookie()->forever(SetLocale::COOKIE, $validated['locale']));
    }
}
