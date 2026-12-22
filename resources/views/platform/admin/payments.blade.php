@extends('platform.admin.layout')
@section('title', 'Payments')

@section('content')
    <div class="pa-head"><div><h1>Subscription payments</h1><p>Received this month: <strong>TZS {{ number_format($monthTotal) }}</strong> · all time: <strong>TZS {{ number_format($total) }}</strong></p></div></div>
    @unless($configured)<div class="pa-flash pa-flash-error">Online payment is off: add SNIPPE_API_KEY and SNIPPE_WEBHOOK_SECRET to .env. Until then hotels are not locked when their trial ends.</div>@endunless
    @if($payments->isEmpty())
        <div class="pa-empty">No payments yet.</div>
    @else
        <div class="pa-table-wrap"><table class="pa-table">
            <thead><tr><th>Date</th><th>Hotel</th><th>Plan</th><th>Amount</th><th>Phone</th><th>Status</th><th>Paid until</th><th>Receipt</th></tr></thead>
            <tbody>
            @foreach($payments as $payment)
                <tr><td>{{ $payment->tenant->localDate($payment->created_at) }}</td><td><a class="pa-strong" href="{{ route('platform.admin.hotels.edit', $payment->tenant) }}">{{ $payment->tenant->name }}</a></td><td>{{ $payment->planName() }}<small>{{ $payment->months }} {{ $payment->months === 1 ? 'month' : 'months' }}</small></td><td>TZS {{ number_format($payment->amount) }}</td><td>+{{ $payment->phone }}</td><td>@include('billing.payment-status')</td><td>{{ $payment->tenant->localDate($payment->period_end) ?: '—' }}</td><td>{{ $payment->receipt ?: '—' }}<small>{{ $payment->channel }}</small></td></tr>
            @endforeach
            </tbody>
        </table></div>
        {{ $payments->links('pagination::default') }}
    @endif
@endsection
