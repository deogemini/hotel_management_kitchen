@php
    $platformName = \App\Support\Branding::platformName();
    $pageTitle = trim($__env->yieldContent('title', 'Hotel in '.($site['location'] ?: 'Tanzania')));
    $fullTitle = str_contains($pageTitle, $site['name']) ? $pageTitle : $pageTitle.' | '.$site['name'];
    $pageDescription = trim($__env->yieldContent('description', 'Explore rooms, check availability, and contact '.$site['name'].' on '.$platformName.'.'));
    $defaultRobots = request()->routeIs('public.booking', 'public.confirmation')
        ? 'noindex,nofollow'
        : (request()->routeIs('public.rooms', 'public.room') && (request()->filled('check_in_date') || request()->filled('check_out_date'))
            ? 'noindex,follow'
            : 'index,follow');
    $pageRobots = trim($__env->yieldContent('robots', $defaultRobots));
    $canonicalUrl = url()->current();
    $socialImage = $site['settings']->hero_image_path
        ? url(\Illuminate\Support\Facades\Storage::disk('public')->url($site['settings']->hero_image_path))
        : null;
    $hotelSchema = array_filter([
        '@context' => 'https://schema.org',
        '@type' => 'Hotel',
        '@id' => route('public.home').'#hotel',
        'name' => $site['name'],
        'url' => route('public.home'),
        'description' => $pageDescription,
        'image' => $socialImage,
        'telephone' => $site['phone'],
        'email' => $site['email'],
        'address' => $site['settings']->address ?: $site['location'],
        'checkinTime' => $site['settings']->check_in_time,
        'checkoutTime' => $site['settings']->check_out_time,
    ], fn ($value) => $value !== null && $value !== '');
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $fullTitle }} | {{ $platformName }}</title>
    <meta name="description" content="{{ $pageDescription }}">
    <meta name="robots" content="{{ $pageRobots }}">
    <link rel="canonical" href="{{ $canonicalUrl }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ $platformName }}">
    <meta property="og:title" content="{{ $fullTitle }}">
    <meta property="og:description" content="{{ $pageDescription }}">
    <meta property="og:url" content="{{ $canonicalUrl }}">
    @if($socialImage)<meta property="og:image" content="{{ $socialImage }}">@endif
    <meta name="twitter:card" content="{{ $socialImage ? 'summary_large_image' : 'summary' }}">
    <meta name="twitter:title" content="{{ $fullTitle }}">
    <meta name="twitter:description" content="{{ $pageDescription }}">
    @if($socialImage)<meta name="twitter:image" content="{{ $socialImage }}">@endif
    <script type="application/ld+json">@json($hotelSchema, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)</script>
    <meta name="theme-color" content="#171916">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="apple-touch-icon" href="{{ asset('icons/hotel-180.png') }}">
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
                <img src="{{ asset('brand/logo.svg') }}" alt="{{ \App\Support\Branding::platformName() }}" class="brand-logo" width="150" height="50">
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
                    <img src="{{ asset('brand/logo-light.svg') }}" alt="{{ \App\Support\Branding::platformName() }}" class="brand-logo" width="174" height="58">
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
            @php
                $visitorTenant = $site['tenant'];
                $visitorNow = now($visitorTenant?->timezone ?: 'Africa/Dar_es_Salaam');
                $visitorsToday = $visitorTenant?->website_visitors_today_date?->toDateString() === $visitorNow->toDateString()
                    ? $visitorTenant->website_visitors_today
                    : 0;
                $visitorsThisWeek = $visitorTenant?->website_visitors_week_start?->toDateString() === $visitorNow->copy()->startOfWeek(\Carbon\Carbon::MONDAY)->toDateString()
                    ? $visitorTenant->website_visitors_this_week
                    : 0;
                $visitorsThisMonth = $visitorTenant?->website_visitors_month_start?->toDateString() === $visitorNow->copy()->startOfMonth()->toDateString()
                    ? $visitorTenant->website_visitors_this_month
                    : 0;
            @endphp
            <span class="visitor-count" aria-label="Website visitors">
                Visitors: {{ number_format($visitorTenant?->website_visitors ?? 1000) }}
                · Today: {{ number_format($visitorsToday) }}
                · This week: {{ number_format($visitorsThisWeek) }}
                · This month: {{ number_format($visitorsThisMonth) }}
            </span>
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
