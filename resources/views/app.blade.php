<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ \App\Support\Theme::resolve(request()->cookie(\App\Support\Theme::COOKIE)) }}" data-season="{{ \App\Support\Theme::season() }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <link rel="icon" href="/favicon.ico?v={{ filemtime(public_path('favicon.ico')) }}" sizes="any">
        <link rel="icon" href="/favicon.svg?v={{ filemtime(public_path('favicon.svg')) }}" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png?v={{ filemtime(public_path('apple-touch-icon.png')) }}">
        <link rel="manifest" href="/site.webmanifest">
        <meta name="theme-color" content="#2F5BEA">

        @php($meta ??= \App\Support\PageMeta::make())
        <meta name="description" content="{{ $meta['description'] }}">
        <meta property="og:type" content="website">
        <meta property="og:site_name" content="{{ config('app.name') }}">
        <meta property="og:title" content="{{ $meta['title'] }}">
        <meta property="og:description" content="{{ $meta['description'] }}">
        <meta property="og:url" content="{{ url()->current() }}">
        <meta property="og:image" content="{{ $meta['image'] }}">
        <meta property="og:image:width" content="1200">
        <meta property="og:image:height" content="630">
        <meta name="twitter:card" content="summary_large_image">

        @fonts

        @vite(['resources/css/app.css', 'resources/js/app.ts', "resources/js/pages/{$page['component']}.vue"])
        <x-inertia::head>
            <title>{{ $meta['title'] }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <div class="festive" aria-hidden="true"></div>
        <svg class="drift" viewBox="0 0 400 46" preserveAspectRatio="none" aria-hidden="true">
            <path d="M0 24C40 6 80 8 130 22S230 40 280 22S360 8 400 20V46H0Z" />
        </svg>
        <x-inertia::app />
    </body>
</html>
