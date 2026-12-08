@extends('backend.layout.main')

@section('content')
<section class="forms">
    <div class="container-fluid">
        <div class="d-flex align-items-center justify-content-between mt-3 mb-3">
            <h3>Cheque Management</h3>
            <div class="btn-group">
                @can('sale-payment-index')
                    <a class="btn btn-primary" href="{{ route('cheques.list', 'received') }}">Cheques Received</a>
                @endcan
                @can('purchases-index')
                    <a class="btn btn-outline-primary" href="{{ route('cheques.list', 'issued') }}">Cheques Issued</a>
                @endcan
            </div>
        </div>

        <div class="row">
            @foreach (['received' => 'Cheques Received', 'issued' => 'Cheques Issued'] as $direction => $title)
                @if (isset($summary[$direction]))
                    @php
                        $totalCount = $summary[$direction]->sum('cheque_count');
                        $totalAmount = $summary[$direction]->sum('total_amount');
                    @endphp
                    <div class="col-lg-6 mb-3">
                        <div class="card h-100">
                            <div class="card-header"><h4 class="mb-0">{{ $title }}</h4></div>
                            <div class="card-body table-responsive">
                                <table class="table table-sm">
                                    <thead><tr><th>Status</th><th class="text-right">Cheques</th><th class="text-right">Amount</th></tr></thead>
                                    <tbody>
                                        <tr><th>Total</th><th class="text-right">{{ $totalCount }}</th><th class="text-right">{{ number_format($totalAmount, 2) }}</th></tr>
                                        @foreach (\App\Models\PaymentWithCheque::STATUSES as $key => $label)
                                            <tr>
                                                <td>{{ $label }}</td>
                                                <td class="text-right">{{ $summary[$direction]->get($key)?->cheque_count ?? 0 }}</td>
                                                <td class="text-right">{{ number_format($summary[$direction]->get($key)?->total_amount ?? 0, 2) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                @endif
            @endforeach
        </div>

        <div class="row">
            <div class="col-lg-6 mb-3">
                <div class="card h-100">
                    <div class="card-header"><h4 class="mb-0">Upcoming Due Cheques</h4></div>
                    <div class="card-body table-responsive">
                        <table class="table table-sm">
                            <thead><tr><th>Due</th><th class="text-right">Cheques</th><th class="text-right">Amount</th></tr></thead>
                            <tbody>
                                @foreach ($dueSummary as $period => $values)
                                    <tr><td>{{ $period }}</td><td class="text-right">{{ $values['count'] }}</td><td class="text-right">{{ number_format($values['amount'], 2) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                        @if ($upcoming->isEmpty())
                            <p class="text-muted mb-0">No upcoming due cheques.</p>
                        @else
                            <table class="table table-sm mt-3">
                                <thead><tr><th>Cheque</th><th>Party</th><th>Due date</th><th class="text-right">Amount</th></tr></thead>
                                <tbody>
                                    @foreach ($upcoming->take(10) as $cheque)
                                        <tr>
                                            <td>{{ $cheque->cheque_no }}</td>
                                            <td>{{ $cheque->payment->sale?->customer?->name ?? $cheque->payment->purchase?->supplier?->name ?? '—' }}</td>
                                            <td>{{ $cheque->due_date->format('Y-m-d') }}</td>
                                            <td class="text-right">{{ number_format($cheque->payment->amount, 2) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    </div>
                </div>
            </div>
            <div class="col-lg-6 mb-3">
                <div class="card h-100">
                    <div class="card-header"><h4 class="mb-0">Expected Cash Flow</h4></div>
                    <div class="card-body table-responsive">
                        <table class="table table-sm">
                            <thead><tr><th>Period</th><th class="text-right">Incoming</th><th class="text-right">Outgoing</th><th class="text-right">Net</th></tr></thead>
                            <tbody>
                                @foreach ($dueSummary as $period => $values)
                                    <tr>
                                        <td>{{ $period }}</td>
                                        <td class="text-right">{{ number_format($values['incoming'], 2) }}</td>
                                        <td class="text-right">{{ number_format($values['outgoing'], 2) }}</td>
                                        <td class="text-right">{{ number_format($values['incoming'] - $values['outgoing'], 2) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-lg-6 mb-3">
                <div class="card h-100">
                    <div class="card-header"><h4 class="mb-0">Overdue Cheques</h4></div>
                    <div class="card-body table-responsive">
                        @if ($overdue->isEmpty())
                            <p class="text-muted mb-0">No overdue cheques.</p>
                        @else
                            <table class="table table-sm">
                                <thead><tr><th>Cheque</th><th>Due date</th><th class="text-right">Amount</th></tr></thead>
                                <tbody>
                                    @foreach ($overdue as $cheque)
                                        <tr><td>{{ $cheque->cheque_no }}</td><td>{{ $cheque->due_date->format('Y-m-d') }}</td><td class="text-right">{{ number_format($cheque->payment->amount, 2) }}</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    </div>
                </div>
            </div>
            <div class="col-lg-6 mb-3">
                <div class="card h-100">
                    <div class="card-header"><h4 class="mb-0">Recent Cheque Activity</h4></div>
                    <div class="card-body">
                        @forelse ($recent as $change)
                            <p class="mb-2">
                                <strong>{{ $change->cheque?->cheque_no ?? '—' }}</strong>
                                {{ \App\Models\PaymentWithCheque::STATUSES[$change->from_status] ?? $change->from_status }} →
                                {{ \App\Models\PaymentWithCheque::STATUSES[$change->to_status] ?? $change->to_status }}
                                <small class="text-muted">{{ $change->created_at->format('Y-m-d H:i') }} · {{ $change->user?->name ?? '—' }}</small>
                            </p>
                        @empty
                            <p class="text-muted mb-0">No recent status changes.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
@endsection
