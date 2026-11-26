<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ __('app.title') }}</title>
    {{-- Installable on phones (Sprint 5, U4): name, icons and the colour of the status bar --}}
    <link rel="manifest" href="/manifest.webmanifest">
    <meta name="theme-color" content="{{ '#1a73db' }}">
    <meta name="apple-mobile-web-app-title" content="{{ __('app.name') }}">
    <link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @inertiaHead
</head>
<body>
    @inertia
</body>
</html>
