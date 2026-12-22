@extends('layouts.admin')

@section('content')
<div class="row">
    <div class="col-12 col-md-8 mx-auto">
        <div class="card">
            <div class="card-body text-center py-5">
                <h1 class="display-5 mb-3">Samahani, kuna hitilafu upande wetu</h1>
                <p class="text-muted mb-4">Kuna tatizo la ndani ya mfumo (500). Timu yetu inafanya kazi kulitatua. Tafadhali jaribu tena baadae.</p>
                <div class="mb-4">
                    <a href="{{ route('dashboard') }}" class="btn btn-primary me-2">Rudi Dashboard</a>
                    @if($support = \App\Support\Branding::supportWhatsappUrl())<a href="{{ $support }}" class="btn btn-success me-2" target="_blank" rel="noopener">Wasiliana WhatsApp: {{ config('saas.support_whatsapp') }}</a>@endif
                    <a href="mailto:eportsolution@gmail.com" class="btn btn-outline-secondary">Tutumie Barua Pepe: eportsolution@gmail.com</a>
                </div>
                <div class="text-muted">
                    {{ config('app.name', 'HOTEL TANZANIA') }}
                </div>
            </div>
        </div>
    </div>
@endsection
