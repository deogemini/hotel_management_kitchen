@extends('website.platform.layout')

@section('title', 'Hotels in Tanzania | Compare and book direct')
@section('description', 'Find hotels and lodges across Tanzania on '.\App\Support\Branding::platformName().'. Compare rooms and rates, then send a booking request straight to the hotel.')

@section('content')
    <section class="hero platform-hero">
        <img class="hero-image" src="{{ asset('img/rooms.jpg') }}" alt="" fetchpriority="high">
        <div class="hero-shade"></div>
        <div class="hero-content wrap">
            <p class="eyebrow eyebrow-light"><span></span> {{ \App\Support\Branding::platformName() }}</p>
            <h1>Stay anywhere in Tanzania.</h1>
            <p class="hero-copy">Discover hotels and lodges, compare rooms and rates, and send your booking request straight to the hotel.</p>
            <div class="hero-actions">
                <a class="button button-gold" href="{{ route('platform.hotels') }}">Browse hotels <span aria-hidden="true">↗</span></a>
                <a class="text-link text-link-light" href="{{ route('platform.for-hotels') }}">List your hotel <span aria-hidden="true">→</span></a>
            </div>
        </div>
    </section>

    <section class="search-band" aria-labelledby="search-title">
        <form class="platform-search wrap" action="{{ route('platform.hotels') }}" method="GET">
            <div class="platform-search-intro"><span class="eyebrow">PLAN YOUR STAY</span><strong id="search-title">Find a hotel</strong></div>
            <label class="field field-grow"><span>Hotel or location</span><input type="search" name="q" maxlength="100" placeholder="e.g. Dodoma" list="hotel-locations"></label>
            <label class="field"><span>Check-in</span><input type="date" name="check_in_date" min="{{ now('Africa/Dar_es_Salaam')->toDateString() }}"></label>
            <label class="field"><span>Check-out</span><input type="date" name="check_out_date" min="{{ now('Africa/Dar_es_Salaam')->addDay()->toDateString() }}"></label>
            <button class="button button-dark" type="submit">Search <span aria-hidden="true">→</span></button>
            @if($locations->isNotEmpty())<datalist id="hotel-locations">@foreach($locations as $location)<option value="{{ $location }}">@endforeach</datalist>@endif
        </form>
    </section>

    <section class="section wrap">
        <div class="section-topline">
            <div><p class="eyebrow">WHERE TO STAY</p><h2>Hotels on {{ \App\Support\Branding::platformName() }}</h2></div>
            @if($hotelCount > $hotels->count())<a class="text-link" href="{{ route('platform.hotels') }}">All {{ $hotelCount }} hotels <span aria-hidden="true">→</span></a>@endif
        </div>
        @if($hotels->isNotEmpty())
            <div class="hotel-grid">
                @foreach($hotels as $hotel)
                    @include('website.platform.partials.hotel-card', ['hotel' => $hotel])
                @endforeach
            </div>
        @else
            <div class="empty-panel"><span class="empty-icon">⌂</span><h3>Hotels are joining soon</h3><p>Check back shortly to browse hotels and lodges.</p></div>
        @endif
    </section>

    <section class="section section-muted" id="how-it-works">
        <div class="wrap">
            <div class="section-heading"><p class="eyebrow">HOW BOOKING WORKS</p><h2>Straight to the hotel, no middleman.</h2></div>
            <ol class="steps">
                <li><span class="step-number">01</span><h3>Choose a hotel</h3><p>Browse rooms, rates, facilities and photos published by each hotel.</p></li>
                <li><span class="step-number">02</span><h3>Send a request</h3><p>Pick your dates and room. Your request goes directly to that hotel’s team.</p></li>
                <li><span class="step-number">03</span><h3>The hotel confirms</h3><p>The hotel confirms availability and payment terms with you. Nothing is charged online.</p></li>
            </ol>
        </div>
    </section>

    <section class="owners-band">
        <div class="wrap owners-band-inner">
            <div>
                <p class="eyebrow eyebrow-light">FOR HOTEL OWNERS</p>
                <h2>Run your whole hotel on {{ \App\Support\Branding::platformName() }}.</h2>
                <p>Reservations, front desk, restaurant, stock, invoices, payments and your own booking website, in one system built for Tanzanian hotels.@if($trialDays) Start with a {{ $trialDays }}-day free trial.@endif</p>
                <a class="button button-gold" href="{{ route('platform.for-hotels') }}">See features &amp; plans <span aria-hidden="true">↗</span></a>
            </div>
            @if(! empty($plans))
                <ul class="plan-teaser">
                    @foreach($plans as $plan)
                        <li><span>{{ $plan['name'] }}</span><strong>TZS {{ number_format($plan['price']) }}</strong><small>per month</small></li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>
@endsection
