<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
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
