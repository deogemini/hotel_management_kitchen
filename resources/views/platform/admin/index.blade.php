@extends('platform.admin.layout')
@section('title', 'Hotels')

@section('content')
    <div class="pa-head">
        <div><h1>Hotels</h1><p>{{ $total }} organizations on {{ \App\Support\Branding::platformName() }}.@if($statusCounts['pending'] ?? 0) <strong>{{ $statusCounts['pending'] }} waiting for approval.</strong>@endif</p></div>
        <form class="pa-search" method="GET" action="{{ route('platform.admin.index') }}">
            <input type="hidden" name="status" value="{{ $status }}">
            <input type="search" name="q" value="{{ $q }}" placeholder="Search name, region, e-mail" aria-label="Search hotels">
            <button type="submit">Search</button>
        </form>
    </div>

    <nav class="pa-tabs" aria-label="Filter by status">
        @foreach(['pending' => 'Requests', 'all' => 'All', 'trial' => 'Trial', 'active' => 'Active', 'past_due' => 'Past due', 'suspended' => 'Suspended', 'cancelled' => 'Rejected'] as $key => $label)
            <a href="{{ route('platform.admin.index', array_filter(['status' => $key, 'q' => $q])) }}" @class(['active' => $status === $key])>{{ $label }} <span>{{ $key === 'all' ? $total : ($statusCounts[$key] ?? 0) }}</span></a>
        @endforeach
    </nav>

    @if($tenants->isEmpty())
        <div class="pa-empty">{{ $status === 'pending' ? 'No registration requests waiting.' : 'No hotels match.' }}</div>
    @else
        <div class="pa-table-wrap">
            <table class="pa-table">
                <thead><tr><th>Hotel</th><th>Region</th><th>Plan</th><th>Contact</th><th>Rooms / users</th><th>Status</th><th>Registered</th><th class="pa-actions-col">Actions</th></tr></thead>
                <tbody>
                @foreach($tenants as $tenant)
                    <tr>
                        <td><a class="pa-strong" href="{{ route('platform.admin.hotels.edit', $tenant) }}">{{ $tenant->name }}</a>@if($tenant->is_demo) <span class="pa-tag">Demo</span>@endif<small>{{ $tenant->slug }}</small></td>
                        <td>{{ $tenant->region ?: '—' }}<small>{{ $tenant->address }}</small></td>
                        <td>{{ config("saas.plans.{$tenant->plan}.name") ?? '—' }}</td>
                        <td>{{ $tenant->email ?: '—' }}<small>{{ $tenant->phone }}</small></td>
                        <td>{{ $counts['rooms'][$tenant->id] ?? 0 }} / {{ $counts['users'][$tenant->id] ?? 0 }}</td>
                        <td>@include('platform.admin.partials.status', ['status' => $tenant->status])@if($tenant->status === 'trial' && $tenant->trial_ends_at)<small>until {{ $tenant->trial_ends_at->format('j M Y') }}</small>@endif @if($tenant->status === 'active' && $tenant->subscription_ends_at) <small>paid until {{ $tenant->localDate($tenant->subscription_ends_at) }}</small>@endif @if($tenant->isOperational() && $tenant->periodEnded()) <span class="pa-status pa-status-past_due">Payment due</span>@endif</td>
                        <td>{{ $tenant->created_at?->format('j M Y') }}</td>
                        <td class="pa-actions">
                            @if($tenant->status === 'pending')
                                <form method="POST" action="{{ route('platform.admin.hotels.approve', $tenant) }}">@csrf<button class="pa-btn pa-btn-primary" type="submit">Approve</button></form>
                                <form method="POST" action="{{ route('platform.admin.hotels.reject', $tenant) }}" onsubmit="return confirm('Reject {{ e($tenant->name) }}? Its data is kept.')">@csrf<button class="pa-btn pa-btn-danger" type="submit">Reject</button></form>
                            @endif
                            <a class="pa-btn" href="{{ route('platform.admin.hotels.edit', $tenant) }}">Edit</a>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        {{ $tenants->links('pagination::default') }}
    @endif
@endsection
