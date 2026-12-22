@extends('platform.admin.layout')
@section('title', $tenant->name)

@section('content')
    <a class="pa-back" href="{{ route('platform.admin.index') }}">← All hotels</a>
    <div class="pa-head">
        <div>
            <h1>{{ $tenant->name }}@if($tenant->is_demo) <span class="pa-tag">Demo</span>@endif</h1>
            <p>@include('platform.admin.partials.status', ['status' => $tenant->status])
                Registered {{ $tenant->created_at?->format('j M Y, H:i') }}
                @if($tenant->approved_at) · approved {{ $tenant->approved_at->format('j M Y') }}@endif
                @if($tenant->status === 'trial' && $tenant->trial_ends_at) · trial until {{ $tenant->trial_ends_at->format('j M Y') }}@endif
                @if($tenant->subscription_ends_at) · paid until {{ $tenant->localDate($tenant->subscription_ends_at) }}@endif
                @if($tenant->isOperational() && $tenant->periodEnded()) · <strong>payment due</strong>@endif
                @if($tenant->suspended_at) · suspended {{ $tenant->suspended_at->format('j M Y') }}@endif
            </p>
        </div>
        @if($tenant->isOperational())<a class="pa-btn" href="{{ route('public.home', ['hotel' => $tenant->slug]) }}" target="_blank" rel="noopener">Hotel website ↗</a>@endif
    </div>

    <div class="pa-grid">
        <section class="pa-card">
            <h2>Hotel details</h2>
            <form method="POST" action="{{ route('platform.admin.hotels.update', $tenant) }}" class="pa-form">
                @csrf @method('PUT')
                <label>Hotel name<input name="name" required maxlength="120" value="{{ old('name', $tenant->name) }}"></label>
                <label>Web address<input value="/hotels/{{ $tenant->slug }}" disabled></label>
                <label>E-mail<input type="email" name="email" maxlength="255" value="{{ old('email', $tenant->email) }}"></label>
                <label>Phone<input name="phone" maxlength="30" value="{{ old('phone', $tenant->phone) }}"></label>
                <label>Region<select name="region"><option value="">—</option>@foreach(array_unique([...$regions, ...array_filter([$tenant->region])]) as $region)<option @selected(old('region', $tenant->region) === $region)>{{ $region }}</option>@endforeach</select></label>
                <label>Address<input name="address" maxlength="255" value="{{ old('address', $tenant->address) }}"></label>
                <label>Plan<select name="plan"><option value="">—</option>@foreach($plans as $key => $plan)<option value="{{ $key }}" @selected(old('plan', $tenant->plan) === $key)>{{ $plan['name'] }} · TZS {{ number_format($plan['price']) }}</option>@endforeach</select></label>
                <label>Free until <small>(extend to give more free days)</small><input type="date" name="trial_ends_at" value="{{ old('trial_ends_at', $tenant->trial_ends_at?->toDateString()) }}"></label>
                <label class="pa-wide">Internal note<textarea name="review_note" rows="3" maxlength="2000">{{ old('review_note', $tenant->review_note) }}</textarea></label>
                <div class="pa-wide"><button class="pa-btn pa-btn-primary" type="submit">Save details</button></div>
            </form>
        </section>

        <div class="pa-side">
            <section class="pa-card">
                <h2>Status</h2>
                @if($tenant->status === 'pending')
                    <p>This hotel registered itself and is waiting for your decision. Approving starts its {{ config('saas.trial_days') }}-day free trial and lets its owner sign in.</p>
                    <form method="POST" action="{{ route('platform.admin.hotels.approve', $tenant) }}" class="pa-form-inline">@csrf<input name="note" placeholder="Note (optional)" maxlength="2000"><button class="pa-btn pa-btn-primary" type="submit">Approve</button></form>
                    <form method="POST" action="{{ route('platform.admin.hotels.reject', $tenant) }}" class="pa-form-inline" onsubmit="return confirm('Reject this registration? Its data is kept.')">@csrf<input name="note" placeholder="Reason (optional)" maxlength="2000"><button class="pa-btn pa-btn-danger" type="submit">Reject</button></form>
                @elseif($tenant->isOperational())
                    <p>Suspending blocks staff sign-in and hides the hotel from the website. No data is deleted.</p>
                    <form method="POST" action="{{ route('platform.admin.hotels.suspend', $tenant) }}" class="pa-form-inline" onsubmit="return confirm('Suspend {{ e($tenant->name) }}?')">@csrf<input name="note" placeholder="Reason (optional)" maxlength="2000"><button class="pa-btn pa-btn-danger" type="submit">Suspend</button></form>
                @else
                    @if($tenant->suspension_reason)<p>Reason: {{ $tenant->suspension_reason }}</p>@endif
                    @if($tenant->status === 'cancelled')
                        <form method="POST" action="{{ route('platform.admin.hotels.approve', $tenant) }}" class="pa-form-inline">@csrf<button class="pa-btn pa-btn-primary" type="submit">Approve after all</button></form>
                    @else
                        <form method="POST" action="{{ route('platform.admin.hotels.reactivate', $tenant) }}" class="pa-form-inline">@csrf<button class="pa-btn pa-btn-primary" type="submit">Reactivate</button></form>
                    @endif
                @endif
            </section>

            <section class="pa-card">
                <h2>Properties</h2>
                <ul class="pa-list">@forelse($lodges as $lodge)<li><strong>{{ $lodge->name }}</strong><span>{{ $lodge->location }}</span></li>@empty<li>None yet</li>@endforelse</ul>
                <p class="pa-muted">{{ $roomCount }} rooms</p>
            </section>

            <section class="pa-card">
                <h2>Subscription payments</h2>
                <ul class="pa-list">@forelse($payments as $payment)<li><strong>TZS {{ number_format($payment->amount) }} · {{ $payment->planName() }}</strong><span>{{ $tenant->localDate($payment->created_at) }} · @include('billing.payment-status')</span></li>@empty<li>None yet</li>@endforelse</ul>
                @unless($tenant->accessEndsAt())<p class="pa-muted">This hotel is not billed. Set “Free until” to start billing it after that date.</p>@endunless
            </section>

            <section class="pa-card">
                <h2>Staff accounts</h2>
                <ul class="pa-list">@forelse($users as $user)<li><strong>{{ $user->name }}</strong><span>{{ $user->email }}@if($user->phone) · {{ $user->phone }}@endif · {{ $user->role }}</span></li>@empty<li>None</li>@endforelse</ul>
                <p class="pa-muted">Passwords are never shown. Staff reset their own password from the sign-in page.</p>
            </section>
        </div>
    </div>
@endsection
