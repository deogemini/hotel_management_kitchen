@extends('website.platform.layout')
@php($platformName = \App\Support\Branding::platformName())
@section('title', 'Registration received')
@section('robots', 'noindex,nofollow')

@section('content')
    <section class="page-hero page-hero-compact"><div class="wrap"><p class="eyebrow eyebrow-light">REGISTRATION RECEIVED</p><h1>{{ $hotel ? 'Thank you, '.$hotel.'.' : 'Thank you.' }}</h1><p>Your registration is waiting for review by the {{ $platformName }} team. Once it’s approved you can sign in with the e-mail or phone and password you chose.</p></div></section>
    <section class="section wrap">
        @if($support = \App\Support\Branding::supportWhatsappUrl('Hello, I have registered '.($hotel ?: 'my hotel').' on '.$platformName.'.'))
            <p>Questions? <a class="text-link" href="{{ $support }}" target="_blank" rel="noopener">WhatsApp us on {{ config('saas.support_whatsapp') }}</a></p>
        @endif
        <div class="cta-actions">
            <a class="button button-gold" href="{{ route('platform.home') }}">Back to {{ $platformName }} <span aria-hidden="true">↗</span></a>
            <a class="text-link" href="{{ route('login') }}">Sign in <span aria-hidden="true">→</span></a>
        </div>
    </section>
@endsection
