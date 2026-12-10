<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsurePasswordIsChanged;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequirePower;
use App\Http\Middleware\SetLocale;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            // Before Inertia, so the shared texts and <html lang> are in the chosen language (U10).
            SetLocale::class,
            HandleInertiaRequests::class,
            EnsureAccountIsActive::class,
        ]);

        // Route checks for roles and permissions, e.g. ->middleware('role:admin').
        // Put 'auth' first: ->middleware(['auth', 'role:admin']).
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
            // Temporary password must be changed first (UC-2.1)
            'password.changed' => EnsurePasswordIsChanged::class,
            // Task #171: a route for people who earn points, or who run events (App\Services\Powers).
            'power' => RequirePower::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Too many login or "forgot password" attempts: show a message on the
        // form instead of an error page (Task #16 rate limits).
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if ($request->routeIs('login.store', 'password.email')) {
                return back()->withErrors([
                    'email' => __('errors.too_many_attempts'),
                ]);
            }
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // A logged-in user who opens a page they may not see goes back to the
        // Leaderboard with a message (Functional Specification UC-1.2, UC-2.2).
        // Requests that expect JSON (for example the QR scanner) still get a 403.
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if ($e->getStatusCode() !== 403 || $request->expectsJson() || $request->is('/')) {
                return null;
            }

            return redirect('/')->with('error', __('errors.no_permission'));
        });

        // The address a form was sent from, but only when it is an address of this application. The
        // Referer is set by a form on another site too, and nobody may be sent there after signing in.
        $cameFrom = function (): ?string {
            $previous = url()->previous();

            return $previous === url('/') || str_starts_with($previous, url('/').'/') ? $previous : null;
        };

        // A session that ran out (419, Task #142): a form's token did not fit. The person lands on Log in
        // with a message and, once signed in, goes back to where they were. Someone still signed in by
        // "Keep me signed in" goes back to the page with a message and tries again. Requests that expect
        // JSON (the QR scanner) keep the 419.
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) use ($cameFrom) {
            if ($e->getStatusCode() !== 419 || $request->expectsJson()) {
                return null;
            }

            $previous = $cameFrom();

            if ($request->user() !== null) {
                return redirect()->to($previous ?? route('home'))->with('error', __('errors.page_expired_try_again'));
            }

            if ($previous !== null) {
                redirect()->setIntendedUrl($previous);
            }

            return redirect()->route('login')->with('error', __('errors.session_expired'));
        });

        // The same message for a form sent after the session ended in a browser: its token still passes the
        // check (the form comes from this site), so what stops it is "auth", which would send the person to
        // Log in without a word. A page visit (GET) keeps that plain redirect: the person just was not signed
        // in. Requests that expect JSON keep their 401, and the admin panel keeps its own login address.
        $exceptions->render(function (AuthenticationException $e, Request $request) use ($cameFrom) {
            if ($request->expectsJson() || $request->isMethod('GET') || $request->isMethod('HEAD') || $e->redirectTo($request) !== route('login')) {
                return null;
            }

            $previous = $cameFrom();

            if ($previous !== null) {
                redirect()->setIntendedUrl($previous);
            }

            return redirect()->route('login')->with('error', __('errors.session_expired'));
        });

        // The error pages (Task #142) are whole pages: resources/views/errors. When the visit came
        // from Inertia, its answer would show over the page in a pop-up, so the browser is asked to
        // load the address itself, and the error page shows as a page of its own.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            if ($request->header('X-Inertia') && $request->isMethod('GET') && in_array($response->getStatusCode(), [403, 404, 500, 503], true)) {
                return Inertia::location($request->fullUrl());
            }

            return $response;
        });
    })->create();
