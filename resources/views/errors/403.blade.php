@extends('layouts.admin')

@section('content')
<div class="row">
    <div class="col-12 col-md-8 mx-auto">
        <div class="card">
            <div class="card-body text-center py-5">
                <h1 class="display-5 mb-3">Samahani, hauna ruhusa</h1>
                <p class="text-muted mb-4">Huenda huna ruhusa ya kufikia ukurasa huu (403). Tafadhali wasiliana nasi ikiwa unadhani hii ni kosa.</p>
                @if(isset($exception) && $exception->getMessage() !== '')
                    <div class="alert alert-warning mb-4">{{ $exception->getMessage() }}</div>
                @endif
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
