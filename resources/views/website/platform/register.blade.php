@extends('website.platform.layout')
@php($platformName = \App\Support\Branding::platformName())
@section('title', 'Register your hotel')
@section('description', 'Register your hotel or lodge on '.$platformName.'. Your free trial starts once the registration is approved.')
@section('robots', 'noindex,nofollow')

@section('content')
    <section class="page-hero page-hero-compact"><div class="wrap"><p class="eyebrow eyebrow-light">REGISTER YOUR HOTEL</p><h1>Bring your hotel to {{ $platformName }}.</h1><p>Fill in your hotel and owner details. Our team reviews every registration{{ $trialDays ? ', and your '.$trialDays.'-day free trial starts once it’s approved' : '' }}.</p></div></section>

    <section class="section wrap booking-layout">
        <form class="booking-form" method="POST" action="{{ route('platform.register.store') }}">
            @csrf
            <div class="honeypot" aria-hidden="true"><label for="website">Leave this field empty</label><input id="website" name="website" tabindex="-1" autocomplete="off"></div>

            <section class="form-section" aria-labelledby="hotel-heading"><span class="step-number">01</span><div class="form-section-heading"><p class="eyebrow">YOUR HOTEL</p><h2 id="hotel-heading">Tell us about the hotel</h2></div>
                <div class="form-grid">
                    <label class="form-field form-field-wide"><span>Hotel name <b>*</b></span><input type="text" name="hotel_name" maxlength="120" required value="{{ old('hotel_name') }}" autocomplete="organization">@error('hotel_name')<small class="field-error">{{ $message }}</small>@enderror</label>
                    <label class="form-field"><span>Region <b>*</b></span><select name="region" required><option value="">Choose a region</option>@foreach($regions as $region)<option value="{{ $region }}" @selected(old('region') === $region)>{{ $region }}</option>@endforeach</select>@error('region')<small class="field-error">{{ $message }}</small>@enderror</label>
                    <label class="form-field"><span>City or town <b>*</b></span><input type="text" name="city" maxlength="80" required value="{{ old('city') }}" autocomplete="address-level2">@error('city')<small class="field-error">{{ $message }}</small>@enderror</label>
                    <label class="form-field form-field-wide"><span>Street or area <small>(optional)</small></span><input type="text" name="address" maxlength="160" value="{{ old('address') }}" autocomplete="street-address">@error('address')<small class="field-error">{{ $message }}</small>@enderror</label>
                    <label class="form-field form-field-wide"><span>Plan <b>*</b></span><select name="plan" required>@foreach($plans as $key => $plan)<option value="{{ $key }}" @selected(old('plan', $selectedPlan) === $key)>{{ $plan['name'] }} · TZS {{ number_format($plan['price']) }} / month</option>@endforeach</select>@error('plan')<small class="field-error">{{ $message }}</small>@enderror</label>
                </div>
            </section>

            <section class="form-section" aria-labelledby="owner-heading"><span class="step-number">02</span><div class="form-section-heading"><p class="eyebrow">OWNER ACCOUNT</p><h2 id="owner-heading">Who will manage it?</h2></div>
                <div class="form-grid">
                    <label class="form-field form-field-wide"><span>Your full name <b>*</b></span><input type="text" name="owner_name" maxlength="120" required value="{{ old('owner_name') }}" autocomplete="name">@error('owner_name')<small class="field-error">{{ $message }}</small>@enderror</label>
                    <label class="form-field"><span>Email <b>*</b></span><input type="email" name="email" maxlength="255" required value="{{ old('email') }}" autocomplete="email">@error('email')<small class="field-error">{{ $message }}</small>@enderror</label>
                    <label class="form-field"><span>Phone <b>*</b></span><input type="tel" name="phone" maxlength="30" required value="{{ old('phone') }}" autocomplete="tel" placeholder="e.g. 0712 345 678">@error('phone')<small class="field-error">{{ $message }}</small>@enderror</label>
                    <label class="form-field"><span>Password <b>*</b></span><input type="password" name="password" minlength="8" required autocomplete="new-password">@error('password')<small class="field-error">{{ $message }}</small>@enderror</label>
                    <label class="form-field"><span>Confirm password <b>*</b></span><input type="password" name="password_confirmation" minlength="8" required autocomplete="new-password"></label>
                </div>
                <p class="fine-print">At least 8 characters, with letters and numbers. You’ll sign in with this e-mail or phone once the hotel is approved.</p>
            </section>

            <label class="form-check"><input type="checkbox" name="accept" value="1" required @checked(old('accept'))> <span>I confirm these details are correct and I’m authorised to register this hotel.</span></label>
            @error('accept')<small class="field-error">{{ $message }}</small>@enderror
            <button class="button button-gold button-submit" type="submit">Send registration <span aria-hidden="true">↗</span></button>
            <p class="fine-print">No payment is taken now. Already registered? <a href="{{ route('login') }}">Sign in</a>.</p>
        </form>

        <aside class="booking-aside">
            <div class="booking-aside-card">
                <p class="eyebrow">WHAT HAPPENS NEXT</p><h2>Three steps</h2>
                <ol class="register-steps">
                    <li><strong>We review</strong><span>The {{ $platformName }} team checks your registration.</span></li>
                    <li><strong>Trial starts</strong><span>Once approved, your @if($trialDays){{ $trialDays }}-day @endif free trial begins and you can sign in.</span></li>
                    <li><strong>Go live</strong><span>Add rooms and rates; your hotel then appears on {{ $platformName }}.</span></li>
                </ol>
            </div>
            <div class="booking-aside-contact"><h3>Compare plans</h3><p>See what each plan includes.</p><a href="{{ route('platform.for-hotels') }}#plans">Features &amp; plans</a></div>
        </aside>
    </section>
@endsection
