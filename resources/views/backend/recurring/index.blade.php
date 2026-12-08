@extends('backend.layout.main')

@section('content')
<x-success-message key="message" />
<section class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div><h3>Recurring Invoices</h3><p class="text-muted mb-0">Service invoices scheduled for automatic billing.</p></div>
        @can('recurring-create')<a class="btn btn-primary" href="{{ route('recurring.create') }}">Add recurring invoice</a>@endcan
    </div>
    <div class="row mb-3">
        <div class="col-md-4"><div class="card"><div class="card-body"><small class="text-muted">Active schedules</small><h4 class="mb-0">{{ $activeCount }}</h4></div></div></div>
        <div class="col-md-4"><div class="card"><div class="card-body"><small class="text-muted">Next 30 days</small><h4 class="mb-0">{{ $upcomingCount }}</h4></div></div></div>
        <div class="col-md-4"><div class="card"><div class="card-body"><small class="text-muted">Failed attempts</small><h4 class="mb-0">{{ $failedCount }}</h4></div></div></div>
    </div>
    <div class="card mb-3"><div class="card-body">
        <form method="get" class="form-row align-items-end">
            <div class="col-md-5"><label>Search</label><input class="form-control" type="search" name="search" value="{{ request('search') }}" placeholder="Reference, customer or description"></div>
            <div class="col-md-3"><label>Status</label><select name="status" class="form-control"><option value="">All statuses</option>@foreach(['draft','active','paused','completed','cancelled'] as $status)<option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>@endforeach</select></div>
            <div class="col-md-2"><button class="btn btn-outline-primary" type="submit">Filter</button></div>
        </form>
    </div></div>
    <div class="card"><div class="table-responsive"><table class="table table-hover mb-0">
        <thead><tr><th>Reference</th><th>Customer</th><th>Description</th><th>Amount</th><th>Frequency</th><th>Start</th><th>Next invoice</th><th>Last invoice</th><th>Status</th><th></th></tr></thead>
        <tbody>@forelse($templates as $template)
            <tr>
                <td>{{ $template->reference_no }}</td><td>{{ $template->customer?->name }}</td><td>{{ $template->description }}</td>
                <td>{{ number_format((float) $template->estimated_amount, 2) }}</td><td>{{ ucfirst($template->frequency) }}@if($template->interval_count > 1) / {{ $template->interval_count }}@endif</td>
                <td>{{ $template->start_date?->format('Y-m-d') }}</td><td>{{ $template->next_invoice_date?->format('Y-m-d') ?? '—' }}</td>
                <td>@if($template->occurrences->first()?->sale_id)@can('sales-index')<a href="{{ route('sale.invoice', $template->occurrences->first()->sale_id) }}">{{ $template->occurrences->first()->sale?->reference_no ?? 'View' }}</a>@else #{{ $template->occurrences->first()->sale_id }} @endcan @else — @endif</td>
                <td><span class="badge badge-{{ $template->status === 'active' ? 'success' : ($template->status === 'paused' ? 'warning' : 'secondary') }}">{{ ucfirst($template->status) }}</span></td>
                <td>@can('recurring-history')<a href="{{ route('recurring.show', $template) }}">View</a>@endcan</td>
            </tr>
        @empty<tr><td colspan="10" class="text-center py-4">No recurring invoices found.</td></tr>@endforelse</tbody>
    </table></div><div class="card-footer">{{ $templates->links() }}</div></div>
    @if($customerAmounts->isNotEmpty())<div class="card mt-3"><div class="card-header">Active scheduled amount by customer</div><div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Customer</th><th>Estimated amount</th></tr></thead><tbody>@foreach($customerAmounts as $amount)<tr><td>{{ $amount->customer?->name }}</td><td>{{ $amount->currency?->code }} {{ number_format((float) $amount->amount, 2) }}</td></tr>@endforeach</tbody></table></div></div>@endif
</section>
@endsection
