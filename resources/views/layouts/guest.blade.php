<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="theme-color" content="#171916">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="default">
        <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
        <link rel="apple-touch-icon" href="{{ asset('icons/hotel-180.png') }}">
        <title>{{ config('app.name', 'HOTEL TANZANIA') }}</title>
        <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}" />
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700&display=swap" rel="stylesheet" />
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans text-gray-900 antialiased">
        <div class="relative min-h-screen overflow-hidden bg-slate-950">
            <img src="{{ asset('img/menuatserve.jpg') }}" alt="Hotel service" class="absolute inset-0 h-full w-full object-cover opacity-35">
            <div class="absolute inset-0 bg-gradient-to-br from-slate-950/90 via-slate-900/75 to-cyan-950/70"></div>

            <div class="relative flex min-h-screen flex-col items-center justify-center px-4 py-8">
                <a href="/" class="mb-6 text-center text-white">
                    <img src="{{ asset('brand/logo-stacked-light.svg') }}" alt="{{ \App\Support\Branding::platformName() }}" width="150" height="128">
                </a>

                <div class="w-full max-w-md overflow-hidden rounded-2xl bg-white p-6 shadow-2xl ring-1 ring-white/20 sm:p-8">
                    {{ $slot }}
                </div>
            </div>
        </div>
        @include('partials.pwa')
    </body>
</html>
