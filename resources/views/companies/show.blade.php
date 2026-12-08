@extends('layouts.admin')
@section('content')
<div class="d-flex justify-content-between align-items-start mb-3">
    <div><h1 class="h3 mb-1">{{ $company->name }}</h1><p class="text-muted mb-0">Company / Organization</p></div>
    <div class="d-flex gap-2"><a class="btn btn-success" href="{{ route('companies.invoices.create', $company) }}">Create Invoice</a><a class="btn btn-secondary" href="{{ route('companies.index') }}">Back to Companies</a></div>
</div>
<div class="card mb-3"><div class="card-body">
    <div class="row"><div class="col-md-6"><p><strong>TIN:</strong> {{ $company->tin ?: '-' }}</p><p><strong>Phone:</strong> {{ $company->phone ?: '-' }}</p><p><strong>Email:</strong> {{ $company->email ?: '-' }}</p></div><div class="col-md-6"><p><strong>Address:</strong></p><p>{{ $company->address ?: '-' }}</p></div></div>
</div></div>
<div class="card"><div class="card-header"><h2 class="h5 mb-0">Invoices</h2></div><div class="card-body table-responsive"><table class="table"><thead><tr><th>Invoice</th><th>Date</th><th>Total</th><th>Paid</th><th>Balance</th><th>Status</th><th>Last action by</th><th></th></tr></thead><tbody>
@forelse($company->invoices as $invoice)
<tr><td>{{ $invoice->invoice_number }}</td><td>{{ $invoice->issued_at?->format('Y-m-d') }}</td><td>{{ number_format($invoice->subtotal, 2) }}</td><td>{{ number_format($invoice->paid_amount, 2) }}</td><td>{{ number_format($invoice->balance_amount, 2) }}</td><td>{{ $invoice->status }}</td>@include('partials.performed_by_cell', ['record' => $invoice])<td><a class="btn btn-sm btn-secondary" href="{{ route('invoices.show', $invoice) }}">Open Invoice</a></td></tr>
@empty <tr><td colspan="8">No invoices created for this company.</td></tr> @endforelse
</tbody></table></div></div>
@endsection
