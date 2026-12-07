@php
    // Thème choisi dans « Mon compte » ; le portail client, les écrans de connexion et les impressions restent clairs.
    $component = $page['component'] ?? '';
    $bare = str_starts_with($component, 'Auth/') || str_starts_with($component, 'Portal/') || str_ends_with($component, '/Print');
    $theme = $bare ? null : ($page['props']['auth']['user']['theme'] ?? null);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @if ($theme && $theme !== 'light') data-theme="{{ $theme }}" @endif>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex, nofollow">
        <title inertia>{{ config('app.name') }}</title>
        @routes
        @vite('resources/js/app.js')
        @inertiaHead
    </head>
    <body class="h-full bg-slate-50 font-sans text-slate-800 antialiased">
        @inertia
    </body>
</html>
