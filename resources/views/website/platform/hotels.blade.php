@extends('website.platform.layout')

@section('title', $search !== '' ? 'Hotels matching “'.$search.'”' : 'Hotels')
@section('description', 'Browse hotels and lodges on '.\App\Support\Branding::platformName().' and send a booking request directly to the hotel.')
@section('robots', ($search !== '' || $dates !== []) ? 'noindex,follow' : 'index,follow')

@section('content')
    <section class="page-hero page-hero-compact"><div class="wrap"><p class="eyebrow eyebrow-light">FIND YOUR STAY</p><h1>Hotels</h1><p>Every hotel here manages its own rooms, rates and bookings on {{ \App\Support\Branding::platformName() }}.</p></div></section>

    <section class="section wrap">
        <form class="platform-search platform-search-page" action="{{ route('platform.hotels') }}" method="GET">
            <div class="platform-search-intro"><span class="eyebrow">SEARCH</span><strong>Find a hotel</strong></div>
            <label class="field field-grow"><span>Hotel or location</span><input type="search" name="q" maxlength="100" value="{{ $search }}" placeholder="e.g. Dodoma"></label>
            <label class="field"><span>Check-in</span><input type="date" name="check_in_date" min="{{ now('Africa/Dar_es_Salaam')->toDateString() }}" value="{{ $dates['check_in_date'] ?? '' }}">@error('check_in_date')<small class="field-error">{{ $message }}</small>@enderror</label>
            <label class="field"><span>Check-out</span><input type="date" name="check_out_date" min="{{ now('Africa/Dar_es_Salaam')->addDay()->toDateString() }}" value="{{ $dates['check_out_date'] ?? '' }}">@error('check_out_date')<small class="field-error">{{ $message }}</small>@enderror</label>
            <button class="button button-dark" type="submit">Search <span aria-hidden="true">→</span></button>
        </form>

        <p class="results-count" role="status">
            {{ $hotels->count() }} {{ \Illuminate\Support\Str::plural('hotel', $hotels->count()) }}@if($search !== '') matching “{{ $search }}”@endif
            @if($search !== '' || $dates) · <a href="{{ route('platform.hotels') }}">Clear search</a>@endif
        </p>

        @if($hotels->isNotEmpty())
            <div class="hotel-grid">
                @foreach($hotels as $hotel)
                    @include('website.platform.partials.hotel-card', ['hotel' => $hotel, 'dates' => $dates])
                @endforeach
            </div>
            @if($dates)<p class="fine-print">Availability for your dates is shown on each hotel’s rooms page. Final availability and rates are confirmed by the hotel.</p>@endif
        @else
            <div class="empty-panel"><span class="empty-icon">⌂</span><h2>No hotels found</h2><p>Try another hotel name or location.</p><a class="button button-dark" href="{{ route('platform.hotels') }}">Show all hotels</a></div>
        @endif
    </section>
@endsection
