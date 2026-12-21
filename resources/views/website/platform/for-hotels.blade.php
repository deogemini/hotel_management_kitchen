@extends('website.platform.layout')

@php($platformName = \App\Support\Branding::platformName())
@section('title', 'For hotel owners')
@section('description', 'Run reservations, front desk, restaurant, stock, invoicing and your booking website on '.$platformName.'. Plans from TZS 50,000 per month.')

@section('content')
    <section class="page-hero page-hero-compact"><div class="wrap"><p class="eyebrow eyebrow-light">FOR HOTEL OWNERS</p><h1>One system for your whole hotel.</h1><p>{{ $platformName }} runs reservations, the front desk, restaurant, stock and payments, and publishes your own booking website, for hotels and lodges of every size.</p></div></section>

    <section class="section wrap">
        <div class="section-heading"><p class="eyebrow">WHAT YOU GET</p><h2>Everything a Tanzanian hotel needs, day to day.</h2></div>
        <div class="module-grid">
            <article><h3>Reservations &amp; front desk</h3><p>Bookings, check-in and check-out, guest and company records, room status.</p></article>
            <article><h3>Restaurant &amp; bar</h3><p>Orders, kitchen display, menu and pricing, charges posted to the guest bill.</p></article>
            <article><h3>Stock &amp; purchases</h3><p>Suppliers, purchases and stock movements that follow every sale.</p></article>
            <article><h3>Invoices &amp; payments</h3><p>Invoices with your TIN and payment details, receipts, and payments by cash, card, mobile money or Lipa Namba.</p></article>
            <article><h3>Your booking website</h3><p>A page on {{ $platformName }} with your rooms, rates, gallery and policies. Booking requests land in your system.</p></article>
            <article><h3>Reports &amp; control</h3><p>Hotel reports with Excel export, staff roles and permissions, and a full audit trail.</p></article>
        </div>
        <p class="fine-print">Each hotel’s data is kept separate from every other hotel’s on the platform.</p>
    </section>

    <section class="section section-muted" id="plans">
        <div class="wrap">
            <div class="section-heading"><p class="eyebrow">PLANS</p><h2>Simple monthly pricing.</h2>@if($trialDays)<p>Every plan starts with a {{ $trialDays }}-day free trial.</p>@endif</div>
            <div class="plan-grid">
                @foreach($plans as $key => $plan)
                    <article @class(['plan-card', 'plan-card-highlight' => $plan['highlight'] ?? false])>
                        @if($plan['highlight'] ?? false)<span class="plan-flag">Most popular</span>@endif
                        <h3>{{ $plan['name'] }}</h3>
                        <p class="plan-price"><small>TZS</small> {{ number_format($plan['price']) }}<span>/ month</span></p>
                        <dl class="plan-limits">
                            <div><dt>Hotels</dt><dd>{{ $plan['hotels'] ?? 'Unlimited' }}</dd></div>
                            <div><dt>Rooms</dt><dd>{{ $plan['rooms'] ?? 'Unlimited' }}</dd></div>
                            <div><dt>Users</dt><dd>{{ $plan['users'] ?? 'Unlimited' }}</dd></div>
                        </dl>
                        <ul class="plan-features">@foreach($plan['features'] as $feature)<li>{{ $feature }}</li>@endforeach</ul>
                        <a @class(['button', 'button-full', 'button-gold' => $plan['highlight'] ?? false, 'button-outline' => ! ($plan['highlight'] ?? false)]) href="{{ route('platform.register', ['plan' => $key]) }}">Start free trial <span aria-hidden="true">↗</span></a>
                    </article>
                @endforeach
            </div>
            <p class="fine-print">Prices in Tanzanian shillings per month.</p>
        </div>
    </section>

    <section class="contact-cta">
        <div class="wrap contact-cta-inner">
            <div><p class="eyebrow eyebrow-light">GET STARTED</p><h2>Bring your hotel to {{ $platformName }}.</h2><p>Register your hotel in a few minutes. The {{ $platformName }} team reviews each registration, and your free trial starts once it’s approved.</p></div>
            <div class="cta-actions">
                <a class="button button-gold" href="{{ route('platform.register') }}">Register your hotel <span aria-hidden="true">↗</span></a>
                @if($salesEmail)<a class="text-link text-link-light" href="mailto:{{ $salesEmail }}">Questions? {{ $salesEmail }} <span aria-hidden="true">→</span></a>@endif
                <a class="text-link text-link-light" href="{{ route('login') }}">Already a customer? Log in <span aria-hidden="true">→</span></a>
            </div>
        </div>
    </section>
@endsection
