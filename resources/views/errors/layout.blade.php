{{--
    The frame of every error page (Task #142). It stands on its own: no Vite, no Inertia, no database.
    An error can come from a missing build or a broken database, and the page that explains it must
    not fail for the same reason. The colours are the ones of resources/css/app.css, light and dark.

    The same pattern as an empty state (Sprint 5, U22): a picture from lucide, one sentence, one action.
    The status colours mean something (U20): blue for "not here", amber for "wait or ask", red for "our fault".

    Each page gives: status (number), tone (info, warning or danger), a title, a text and the shapes of
    its lucide icon ("icon"). It may add buttons in "actions".
--}}
@php
    // Who is looking: signed in sends them Home, otherwise to Log in. Never let this fail the page.
    try {
        $signedIn = auth()->check();
    } catch (\Throwable) {
        $signedIn = false;
    }
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="{{ 'noindex' }}">
    <meta name="theme-color" content="{{ '#1a73db' }}">
    <title>@yield('title') · {{ __('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <script>
        // The person's choice of light, dark or the device's setting, as the app keeps it (stores/theme.js).
        (function () {
            try {
                var choice = localStorage.getItem('theme');
                var dark = choice === 'dark' || ((choice === null || choice === 'system') && window.matchMedia('(prefers-color-scheme: dark)').matches);
                if (dark) {
                    document.documentElement.classList.add('dark');
                    document.querySelector('meta[name="theme-color"]').setAttribute('content', '#0b1220');
                }
            } catch (e) { /* storage blocked: the light theme */ }
        })();
    </script>
    <style>
        :root { color-scheme: light; --canvas: #f5f8fc; --surface: #ffffff; --line: #dde4ee; --fg: #0f1b2d; --fg-muted: #52617a; --primary: #1a73db; --primary-hover: #1864c2; --on-primary: #ffffff; --ring: #4596f5; --shadow: 0 1px 2px rgb(15 27 45 / 0.06), 0 8px 24px rgb(15 27 45 / 0.06); }
        .dark { color-scheme: dark; --canvas: #0b1220; --surface: #111a2b; --line: #243149; --fg: #e6edf7; --fg-muted: #9aa8bf; --ring: #6fb2fb; --shadow: none; }
        .tone-info { --tone-soft: #e0efff; --tone-fg: #1864c2; }
        .tone-warning { --tone-soft: #fef3c7; --tone-fg: #92400e; }
        .tone-danger { --tone-soft: #fee2e2; --tone-fg: #b91c1c; }
        .dark .tone-info { --tone-soft: #12284a; --tone-fg: #6fb2fb; }
        .dark .tone-warning { --tone-soft: #3a2a07; --tone-fg: #fcd34d; }
        .dark .tone-danger { --tone-soft: #3b1212; --tone-fg: #fca5a5; }
        * { box-sizing: border-box; }
        html { background: var(--canvas); }
        body { margin: 0; min-height: 100vh; min-height: 100dvh; display: grid; place-items: center; padding: 16px; font-family: "Instrument Sans", system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: var(--fg); background: var(--canvas); line-height: 1.5; }
        main { width: 100%; max-width: 32rem; }
        .brand { display: inline-flex; align-items: center; gap: 10px; margin-bottom: 20px; color: var(--fg); font-weight: 600; font-size: 1.125rem; text-decoration: none; border-radius: 8px; }
        .brand img { width: 36px; height: 36px; border-radius: 8px; }
        .card { background: var(--surface); border: 1px solid var(--line); border-radius: 16px; padding: 28px 24px; box-shadow: var(--shadow); }
        .head { display: flex; align-items: center; gap: 12px; margin-bottom: 16px; }
        .icon { display: grid; place-items: center; width: 52px; height: 52px; border-radius: 14px; background: var(--tone-soft); color: var(--tone-fg); }
        .icon svg { width: 28px; height: 28px; }
        .code { margin: 0; padding: 2px 12px; border-radius: 999px; background: var(--tone-soft); color: var(--tone-fg); font-size: 0.875rem; font-weight: 600; }
        h1 { margin: 0 0 8px; font-size: 1.5rem; line-height: 1.25; text-wrap: balance; }
        .text { margin: 0 0 24px; color: var(--fg-muted); font-size: 1rem; text-wrap: pretty; }
        .actions { display: flex; flex-wrap: wrap; gap: 12px; }
        .button { display: inline-flex; align-items: center; justify-content: center; min-height: 44px; padding: 0 18px; border-radius: 10px; border: 1px solid var(--line); background: var(--surface); color: var(--fg); font: inherit; font-weight: 600; text-decoration: none; cursor: pointer; }
        .button:hover { border-color: var(--fg-muted); }
        .button.primary { background: var(--primary); border-color: var(--primary); color: var(--on-primary); }
        .button.primary:hover { background: var(--primary-hover); border-color: var(--primary-hover); }
        a:focus-visible, button:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
        @media (min-width: 40rem) { .card { padding: 36px 36px; } h1 { font-size: 1.75rem; } }
    </style>
</head>
<body>
    <main>
        <a class="brand" href="{{ url('/') }}">
            <img src="{{ asset('icons/icon-192.png') }}" width="36" height="36" alt="">
            <span>{{ __('app.name') }}</span>
        </a>
        <section class="card tone-{{ $tone }}" aria-labelledby="error-title">
            <div class="head">
                <span class="icon" aria-hidden="true">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">@yield('icon')</svg>
                </span>
                <p class="code">{{ __('errors.page.error_code', ['code' => $status]) }}</p>
            </div>
            <h1 id="error-title">@yield('title')</h1>
            <p class="text">@yield('text')</p>
            <div class="actions">
                <a class="button primary" href="{{ $signedIn ? url('/') : url('/login') }}">{{ $signedIn ? __('errors.page.go_home') : __('errors.page.log_in') }}</a>
                @yield('actions')
            </div>
        </section>
    </main>
</body>
</html>
