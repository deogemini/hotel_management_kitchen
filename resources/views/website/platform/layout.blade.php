@php
    $platformName = \App\Support\Branding::platformName();
    [$brandTop, $brandBottom] = \App\Support\Branding::lockup($platformName);
    $brandInitials = \App\Support\Branding::initials($platformName);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@hasSection('title')@yield('title') | @endif{{ $platformName }}</title>
    <meta name="description" content="@yield('description', 'Find hotels and lodges across Tanzania, check rates and send booking requests directly to the hotel on '.$platformName.'.')">
    <meta name="theme-color" content="#171916">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/lodge.css') }}">
    <link rel="stylesheet" href="{{ asset('css/platform.css') }}">
    <script defer src="{{ asset('js/lodge.js') }}"></script>
</head>
<body class="platform">
    <a class="skip-link" href="#main">Skip to content</a>
    <header class="site-header">
        <div class="header-inner">
            <a class="brand" href="{{ route('platform.home') }}" aria-label="{{ $platformName }} home">
                <span class="brand-mark" aria-hidden="true">{{ $brandInitials }}</span>
                <span class="brand-text"><strong>{{ $brandTop }}</strong><small>{{ $brandBottom }}</small></span>
            </a>
            <button class="menu-toggle" type="button" aria-expanded="false" aria-controls="primary-navigation">
                <span class="sr-only">Open navigation</span><span></span><span></span><span></span>
            </button>
            <nav class="primary-nav" id="primary-navigation" aria-label="Main navigation">
                <a href="{{ route('platform.home') }}" @class(['active' => request()->routeIs('platform.home')])>Home</a>
                <a href="{{ route('platform.hotels') }}" @class(['active' => request()->routeIs('platform.hotels')])>Hotels</a>
                <a href="{{ route('platform.for-hotels') }}" @class(['active' => request()->routeIs('platform.for-hotels')])>For hotel owners</a>
                @auth
                    <a class="nav-login" href="{{ auth()->user()->isPlatformStaff() ? route('platform.admin.index') : route('dashboard') }}">{{ auth()->user()->isPlatformStaff() ? 'Platform admin' : 'Dashboard' }}</a>
                    <form method="POST" action="{{ route('logout') }}" class="nav-logout">@csrf<button type="submit">Logout</button></form>
                @else
                    <a class="nav-login" href="{{ route('login') }}">Hotel login</a>
                @endauth
                <a class="button button-gold nav-book" href="{{ route('platform.hotels') }}">Find a hotel <span aria-hidden="true">↗</span></a>
            </nav>
        </div>
    </header>

    <main id="main">@yield('content')</main>

    <footer class="site-footer">
        <div class="footer-main wrap">
            <div class="footer-about">
                <a class="brand brand-footer" href="{{ route('platform.home') }}">
                    <span class="brand-mark" aria-hidden="true">{{ $brandInitials }}</span>
                    <span class="brand-text"><strong>{{ $brandTop }}</strong><small>{{ $brandBottom }}</small></span>
                </a>
                <p>Hotels and lodges across Tanzania, in one place. Guests send booking requests straight to the hotel; hotels run their whole operation on {{ $platformName }}.</p>
            </div>
            <div>
                <h2>For guests</h2>
                <a href="{{ route('platform.hotels') }}">Browse hotels</a>
                <a href="{{ route('platform.home') }}#how-it-works">How booking works</a>
            </div>
            <div>
                <h2>For hotels</h2>
                <a href="{{ route('platform.for-hotels') }}">Features &amp; plans</a>
                <a href="{{ route('platform.register') }}">Register your hotel</a>
                <a href="{{ route('login') }}">Hotel login</a>
                @if(config('saas.sales_email'))<a href="mailto:{{ config('saas.sales_email') }}">{{ config('saas.sales_email') }}</a>@endif
            </div>
            <div>
                <h2>{{ $platformName }}</h2>
                <a href="{{ route('platform.sitemap') }}">Sitemap</a>
            </div>
        </div>
        <div class="footer-bottom wrap">
            <span>© {{ now()->year }} {{ $platformName }}</span>
        </div>
    </footer>
</body>
</html>
