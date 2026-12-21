@php
    $hotelUrl = route('public.home', ['hotel' => $hotel->slug]);
    $place = collect([$hotel->location, $hotel->region && ! \Illuminate\Support\Str::contains((string) $hotel->location, $hotel->region) ? $hotel->region.' Region' : null])->filter()->implode(' · ');
@endphp
<article class="hotel-card">
    <a class="hotel-card-photo" href="{{ $hotelUrl }}" tabindex="-1" aria-hidden="true">
        @if($hotel->is_demo)<span class="demo-badge">Demo listing</span>@endif
        @if($hotel->image_url)
            <img src="{{ $hotel->image_url }}" alt="" loading="lazy">
        @else
            <span class="hotel-card-placeholder"><span>{{ $hotel->initials }}</span></span>
        @endif
    </a>
    <div class="hotel-card-body">
        @if($place)<p class="eyebrow">{{ $place }}</p>@endif
        <h3><a href="{{ $hotelUrl }}">{{ $hotel->name }}</a></h3>
        @if($hotel->tagline)<p class="hotel-card-tagline">{{ $hotel->tagline }}</p>@endif
        <div class="hotel-card-meta">
            @if($hotel->min_rate !== null)
                <span class="hotel-card-rate">From <strong>{{ number_format($hotel->min_rate, 0) }}</strong> {{ $hotel->currency }} / night</span>
            @else
                <span class="hotel-card-rate">Rates on request</span>
            @endif
            @if($hotel->room_types)<span>{{ $hotel->room_types }} room {{ \Illuminate\Support\Str::plural('category', $hotel->room_types) }}</span>@endif
        </div>
        <div class="hotel-card-actions">
            <a class="text-link" href="{{ $hotelUrl }}">View hotel <span aria-hidden="true">→</span></a>
            <a class="text-link" href="{{ route('public.rooms', ['hotel' => $hotel->slug] + ($dates ?? [])) }}">{{ empty($dates) ? 'Rooms & rates' : 'Check these dates' }} <span aria-hidden="true">→</span></a>
        </div>
    </div>
</article>
