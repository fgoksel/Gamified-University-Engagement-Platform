<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

/**
 * The language of the page (Sprint 5, U10): the one the signed-in person chose (users.locale), or
 * for a guest the one remembered in the session or in the "locale" cookie. With no choice the app's
 * default (APP_LOCALE) stays, so the test language of Task #95 still works.
 */
class SetLocale
{
    /** The cookie that remembers a guest's language across log-outs, for a year. */
    public const COOKIE = 'locale';

    /**
     * @return list<string>
     */
    public static function available(): array
    {
        return array_keys(config('app.locales', ['en' => 'English']));
    }

    public static function isAvailable(?string $locale): bool
    {
        return $locale !== null && in_array($locale, self::available(), true);
    }

    public function handle(Request $request, Closure $next): Response
    {
        $choice = $request->user()?->locale
            ?? $request->session()->get(self::COOKIE)
            ?? $request->cookie(self::COOKIE);

        if (self::isAvailable($choice)) {
            app()->setLocale($choice);
            Carbon::setLocale($choice);
        }

        return $next($request);
    }
}
