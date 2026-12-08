@extends('backend.layout.main')

@section('content')
<x-success-message key="message" />
<section class="container-fluid">
    <div class="mb-3"><a href="{{ route('recurring.index') }}">Recurring Invoices</a> / <strong>{{ $recurring->reference_no }}</strong></div>
    <div class="card mb-3"><div class="card-body">
        <div class="d-flex justify-content-between align-items-start"><div><h3>{{ $recurring->description }}</h3><p class="text-muted">{{ $recurring->customer?->name }} · {{ $recurring->warehouse?->name }}</p></div><span class="badge badge-{{ $recurring->status === 'active' ? 'success' : 'secondary' }}">{{ ucfirst($recurring->status) }}</span></div>
        <div class="row mt-3">
            <div class="col-md-3"><small class="text-muted">Next invoice</small><p>{{ $recurring->next_invoice_date?->format('Y-m-d') ?? '—' }}</p></div>
            <div class="col-md-3"><small class="text-muted">Frequency</small><p>{{ ucfirst($recurring->frequency) }} every {{ $recurring->interval_count }} period(s)</p></div>
            <div class="col-md-3"><small class="text-muted">Estimated amount</small><p>{{ $recurring->currency?->code }} {{ number_format((float) $recurring->estimated_amount, 2) }}</p></div>
            <div class="col-md-3"><small class="text-muted">Generated</small><p>{{ $recurring->generated_count }}</p></div>
        </div>
        <div class="d-flex flex-wrap align-items-center">
            @can('recurring-edit')@if(in_array($recurring->status, ['draft','active','paused']))<a class="btn btn-outline-primary mr-2 mb-2" href="{{ route('recurring.edit', $recurring) }}">Edit future settings</a>@endif @endcan
            @can('recurring-control')
                @foreach(['draft'=>'activate','active'=>'pause','paused'=>'resume'] as $from => $action)
                    @if($recurring->status === $from)<form method="post" action="{{ route('recurring.control', $recurring) }}" class="mr-2 mb-2">@csrf<input type="hidden" name="action" value="{{ $action }}"><button class="btn btn-outline-primary">{{ ucfirst($action) }}</button></form>@endif
                @endforeach
                @if(in_array($recurring->status, ['draft','active','paused']))<form method="post" action="{{ route('recurring.control', $recurring) }}" class="mr-2 mb-2" onsubmit="return confirm('Cancel all future invoices?')">@csrf<input type="hidden" name="action" value="cancel"><button class="btn btn-outline-danger">Cancel schedule</button></form>@endif
            @endcan
            @can('recurring-create')<form method="post" action="{{ route('recurring.duplicate', $recurring) }}" class="mb-2">@csrf<button class="btn btn-light">Duplicate draft</button></form>@endcan
            @can('recurring-control')@can('recurring-create')@can('sales-add')
                @if($recurring->status === 'active' && !$recurring->automatic && $next && $next->lessThanOrEqualTo($businessToday))
                    <form method="post" action="{{ route('recurring.generate-due', $recurring) }}" class="ml-2 mb-2">@csrf<button class="btn btn-primary">Generate due invoice</button></form>
                @endif
            @endcan @endcan @endcan
        </div>
    </div></div>
    <div class="row"><div class="col-lg-6"><div class="card mb-3"><div class="card-header"><h5 class="mb-0">Next invoice preview</h5></div><div class="card-body">
        <p><strong>Invoice date:</strong> {{ $next?->format('Y-m-d') ?? 'Schedule complete' }}<br><strong>Due date:</strong> {{ $next ? ($recurring->installmentRules->isNotEmpty() ? app(\App\Services\RecurringInstallmentService::class)->dueDate($next, $recurring->installmentRules->last())->format('Y-m-d') : $next->addDays($recurring->due_days)->format('Y-m-d')) : '—' }}<br><strong>Automatic:</strong> {{ $recurring->automatic ? 'Yes' : 'No' }}<br><strong>Business timezone:</strong> {{ $businessTimezone }}<br><strong>Exchange rate:</strong> {{ $recurring->exchange_rate_mode === 'current' ? 'Current at generation' : 'Fixed ' . $recurring->exchange_rate }}</p>
        @if($recurring->installmentRules->isNotEmpty())<h6>Next invoice installments</h6><ul>@foreach($recurring->installmentRules as $rule)<li>{{ $next ? app(\App\Services\RecurringInstallmentService::class)->dueDate($next, $rule)->format('Y-m-d') : '—' }} · {{ $rule->amount_value }} {{ $rule->amount_type === 'percent' ? '%' : $recurring->currency?->code }}</li>@endforeach</ul>@endif
        <table class="table table-sm"><thead><tr><th>Service</th><th>Quantity</th><th>Unit price</th><th>Discount</th></tr></thead><tbody>@foreach($recurring->items as $item)<tr><td>{{ $item->product?->name }}</td><td>{{ $item->quantity }}</td><td>{{ $item->unit_price }}</td><td>{{ $item->discount }}</td></tr>@endforeach</tbody></table>
        @if($recurring->notes)<p class="text-muted">{{ $recurring->notes }}</p>@endif
        <small class="text-muted">Actual tax and total are recalculated by SalePro when the invoice is generated.</small>
    </div></div></div>
    <div class="col-lg-6"><div class="card mb-3"><div class="card-header"><h5 class="mb-0">Generated history and failures</h5></div><div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Billing date</th><th>Invoice</th><th>Status</th></tr></thead><tbody>
        @forelse($history as $occurrence)<tr><td>{{ $occurrence->billing_date->format('Y-m-d') }}</td><td>@if($occurrence->sale)@can('sales-index')<a href="{{ route('sale.invoice', $occurrence->sale) }}">{{ $occurrence->sale->reference_no }}</a>@if($occurrence->sale->installmentPlan)<br><a href="{{ route('installmentplan.show', $occurrence->sale->installmentPlan) }}">Installments</a>@endif @else {{ $occurrence->sale->reference_no }} @endcan @else — @endif</td><td>{{ ucfirst($occurrence->status) }}@if($occurrence->generator)<br><small>Generated by {{ $occurrence->generator->name }}</small>@endif @if($occurrence->error)<br><small class="text-danger">{{ $occurrence->error }}</small>@endif</td></tr>
        @empty<tr><td colspan="3" class="text-muted">No occurrences yet.</td></tr>@endforelse
    </tbody></table></div><div class="card-footer">{{ $history->links() }}</div></div></div></div>
</section>
@endsection
