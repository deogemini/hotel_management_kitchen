@php
    $platformName = \App\Support\Branding::platformName();
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') | {{ $platformName }} admin</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/platform-admin.css') }}">
</head>
<body>
    <header class="pa-header">
        <a class="pa-brand" href="{{ route('platform.admin.index') }}"><img src="{{ asset('brand/logo-light.svg') }}" alt="{{ \App\Support\Branding::platformName() }}" width="120" height="40"><small>Platform admin</small></a>
        <nav>
            <a href="{{ route('platform.admin.index') }}" @class(['active' => request()->routeIs('platform.admin.index', 'platform.admin.hotels.*')])>Hotels</a>
            <a href="{{ route('platform.admin.payments') }}" @class(['active' => request()->routeIs('platform.admin.payments')])>Payments</a>
            <a href="{{ route('platform.home') }}" target="_blank" rel="noopener">View website ↗</a>
            <span class="pa-user">{{ auth()->user()->name }}</span>
            <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit">Log out</button></form>
        </nav>
    </header>
    <main class="pa-main">
        @if(session('success'))<div class="pa-flash" role="status">{{ session('success') }}</div>@endif
        @if($errors->any())<div class="pa-flash pa-flash-error" role="alert">{{ $errors->first() }}</div>@endif
        @yield('content')
    </main>
</body>
</html>
