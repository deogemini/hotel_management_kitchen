@php
    $platformName = \App\Support\Branding::platformName();
    [$brandTop, $brandBottom] = \App\Support\Branding::lockup($platformName);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Welcome') | {{ $site['name'] }} · {{ $platformName }}</title>
    <meta name="description" content="@yield('description', 'Explore rooms, check availability, and contact '.$site['name'].' on '.$platformName.'.')">
    <meta name="theme-color" content="#171916">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/lodge.css') }}">
    <link rel="stylesheet" href="{{ asset('css/platform.css') }}">
    <script defer src="{{ asset('js/lodge.js') }}"></script>
</head>
<body>
    <a class="skip-link" href="#main">Skip to content</a>
    <header class="site-header">
        <div class="header-inner">
            <a class="brand" href="{{ route('platform.home') }}" aria-label="{{ $platformName }} home">
                <span class="brand-mark" aria-hidden="true">{{ \App\Support\Branding::initials($platformName) }}</span>
                <span class="brand-text"><strong>{{ $brandTop }}</strong><small>{{ $brandBottom }}</small></span>
            </a>
            <button class="menu-toggle" type="button" aria-expanded="false" aria-controls="primary-navigation">
                <span class="sr-only">Open navigation</span><span></span><span></span><span></span>
            </button>
            <nav class="primary-nav" id="primary-navigation" aria-label="{{ $site['name'] }} navigation">
                <a href="{{ route('public.home') }}" @class(['active' => request()->routeIs('public.home')])>Overview</a>
                <a href="{{ route('public.rooms') }}" @class(['active' => request()->routeIs('public.rooms', 'public.room')])>Rooms &amp; Rates</a>
                <a href="{{ route('public.facilities') }}" @class(['active' => request()->routeIs('public.facilities')])>Facilities</a>
                <a href="{{ route('public.gallery') }}" @class(['active' => request()->routeIs('public.gallery')])>Gallery</a>
                <a href="{{ route('public.about') }}" @class(['active' => request()->routeIs('public.about')])>About</a>
                <a href="{{ route('public.contact') }}" @class(['active' => request()->routeIs('public.contact')])>Contact</a>
                @auth
                    <a class="nav-login" href="{{ route('dashboard') }}">Dashboard</a>
                    <form method="POST" action="{{ route('logout') }}" class="nav-logout">@csrf<button type="submit">Logout</button></form>
                @else
                    <a class="nav-login" href="{{ route('login') }}">Login</a>
                @endauth
                <a class="button button-gold nav-book" href="{{ route('public.booking') }}">Book now <span aria-hidden="true">↗</span></a>
            </nav>
        </div>
    </header>

    <div class="hotel-strip">
        <div class="wrap hotel-strip-inner">
            <a class="hotel-strip-back" href="{{ route('platform.hotels') }}"><span aria-hidden="true">←</span> All hotels</a>
            <div class="hotel-strip-name">
                <span class="hotel-badge" aria-hidden="true">{{ $site['initials'] }}</span>
                <div><strong>{{ $site['name'] }}</strong>@if($site['location'])<small>{{ $site['location'] }}</small>@endif</div>
            </div>
        </div>
    </div>

    @if($site['tenant']?->is_demo)
        <div class="demo-notice" role="note"><div class="wrap"><strong>Demo listing.</strong> This sample hotel shows how hotels appear on {{ $platformName }}. It is not a real hotel and does not accept booking requests or messages.</div></div>
    @endif

    @if(session('success'))
        <div class="flash-message" role="status">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="flash-message flash-error" role="alert">Please review the highlighted fields and try again.</div>
    @endif

    <main id="main">@yield('content')</main>

    <footer class="site-footer">
        <div class="footer-main wrap">
            <div class="footer-about">
                <a class="brand brand-footer" href="{{ route('platform.home') }}">
                    <span class="brand-mark" aria-hidden="true">{{ \App\Support\Branding::initials($platformName) }}</span>
                    <span class="brand-text"><strong>{{ $brandTop }}</strong><small>{{ $brandBottom }}</small></span>
                </a>
                <p>{{ $site['name'] }} welcomes guests through {{ $platformName }}. Send a request and the hotel team will confirm your stay.</p>
            </div>
            <div>
                <h2>{{ $site['name'] }}</h2>
                <a href="{{ route('public.rooms') }}">Rooms &amp; rates</a>
                <a href="{{ route('public.facilities') }}">Facilities &amp; services</a>
                <a href="{{ route('public.gallery') }}">Gallery</a>
                <a href="{{ route('public.about') }}">About the hotel</a>
            </div>
            <div>
                <h2>Contact</h2>
                @if($site['email'])<a href="mailto:{{ $site['email'] }}">{{ $site['email'] }}</a>@endif
                @if($site['phone'])<a href="tel:{{ $site['phone'] }}">{{ $site['phone'] }}</a>@endif
                @if($site['settings']->address)<p>{{ $site['settings']->address }}</p>@endif
                <a href="{{ route('public.contact') }}">Send a message</a>
            </div>
            <div>
                <h2>Policies</h2>
                <a href="{{ route('public.policy', 'booking') }}">Booking</a>
                <a href="{{ route('public.policy', 'cancellation') }}">Cancellation</a>
                <a href="{{ route('public.policy', 'payment') }}">Payment</a>
                <a href="{{ route('public.policy', 'privacy') }}">Privacy</a>
            </div>
        </div>
        <div class="footer-bottom wrap">
            <span>© {{ now()->year }} {{ $site['name'] }} · Powered by <a href="{{ route('platform.home') }}">{{ $platformName }}</a></span>
            @if($site['settings']->whatsapp_number)
                @php($whatsappDigits = preg_replace('/\D+/', '', $site['settings']->whatsapp_number))
                @if($whatsappDigits)<a class="whatsapp-link" href="https://wa.me/{{ $whatsappDigits }}" target="_blank" rel="noopener">WhatsApp us ↗</a>@endif
            @endif
            @if(auth()->user()?->tenant_id === $site['tenant']?->id && auth()->user()?->hasPermission('website.manage'))
                <a href="{{ route('website.admin.index') }}">Website management</a>
            @endif
        </div>
    </footer>
</body>
</html>
