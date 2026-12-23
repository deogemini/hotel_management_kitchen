@php
    $platformName = \App\Support\Branding::platformName();
    $pageTitle = trim($__env->yieldContent('title', 'Hotels in Tanzania | Book direct'));
    $pageDescription = trim($__env->yieldContent('description', 'Find hotels and lodges across Tanzania, compare rooms and rates, and send booking requests directly to the hotel on '.$platformName.'.'));
    $pageRobots = trim($__env->yieldContent('robots', 'index,follow'));
    $canonicalUrl = url()->current();
    $socialImage = asset('img/rooms.jpg');
    $platformSchema = [
        '@context' => 'https://schema.org',
        '@graph' => [
            [
                '@type' => 'Organization',
                '@id' => route('platform.home').'#organization',
                'name' => $platformName,
                'url' => route('platform.home'),
                'logo' => asset('brand/logo.svg'),
            ],
            [
                '@type' => 'WebSite',
                '@id' => route('platform.home').'#website',
                'name' => $platformName,
                'url' => route('platform.home'),
                'publisher' => ['@id' => route('platform.home').'#organization'],
            ],
        ],
    ];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $pageTitle }} | {{ $platformName }}</title>
    <meta name="description" content="{{ $pageDescription }}">
    <meta name="robots" content="{{ $pageRobots }}">
    <link rel="canonical" href="{{ $canonicalUrl }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ $platformName }}">
    <meta property="og:title" content="{{ $pageTitle }}">
    <meta property="og:description" content="{{ $pageDescription }}">
    <meta property="og:url" content="{{ $canonicalUrl }}">
    <meta property="og:image" content="{{ $socialImage }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $pageTitle }}">
    <meta name="twitter:description" content="{{ $pageDescription }}">
    <meta name="twitter:image" content="{{ $socialImage }}">
    <script type="application/ld+json">@json($platformSchema, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)</script>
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
<body class="platform">
    <a class="skip-link" href="#main">Skip to content</a>
    <header class="site-header">
        <div class="header-inner">
            <a class="brand" href="{{ route('platform.home') }}" aria-label="{{ $platformName }} home">
                <img src="{{ asset('brand/logo.svg') }}" alt="{{ \App\Support\Branding::platformName() }}" class="brand-logo" width="150" height="50">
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
                    <img src="{{ asset('brand/logo-light.svg') }}" alt="{{ \App\Support\Branding::platformName() }}" class="brand-logo" width="174" height="58">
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
                @if($support = \App\Support\Branding::supportWhatsappUrl())<a href="{{ $support }}" target="_blank" rel="noopener">WhatsApp {{ config('saas.support_whatsapp') }}</a>@endif
                @if(config('saas.sales_email'))<a href="mailto:{{ config('saas.sales_email') }}">{{ config('saas.sales_email') }}</a>@endif
            </div>
            <div>
                <h2>{{ $platformName }}</h2>
                <a href="{{ route('platform.sitemap') }}">Sitemap</a>
            </div>
        </div>
        <div class="footer-bottom wrap">
            <span>© {{ now()->year }} {{ $platformName }}</span>
            @php
                $visitorStats = \App\Models\PlatformWebsiteStats::query()->find(1);
                $visitorNow = now('Africa/Dar_es_Salaam');
                $visitorsToday = $visitorStats?->website_visitors_today_date?->toDateString() === $visitorNow->toDateString()
                    ? $visitorStats->website_visitors_today
                    : 0;
                $visitorsThisWeek = $visitorStats?->website_visitors_week_start?->toDateString() === $visitorNow->copy()->startOfWeek(\Carbon\Carbon::MONDAY)->toDateString()
                    ? $visitorStats->website_visitors_this_week
                    : 0;
                $visitorsThisMonth = $visitorStats?->website_visitors_month_start?->toDateString() === $visitorNow->copy()->startOfMonth()->toDateString()
                    ? $visitorStats->website_visitors_this_month
                    : 0;
            @endphp
            <span class="visitor-count" aria-label="Website visitors">
                Visitors: {{ number_format($visitorStats?->website_visitors ?? 1000) }}
                · Today: {{ number_format($visitorsToday) }}
                · This week: {{ number_format($visitorsThisWeek) }}
                · This month: {{ number_format($visitorsThisMonth) }}
            </span>
        </div>
    </footer>
</body>
</html>
