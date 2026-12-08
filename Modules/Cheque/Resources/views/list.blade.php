@extends('backend.layout.main')

@section('content')
<section class="forms">
    <div class="container-fluid">
        <div class="d-flex align-items-center justify-content-between mt-3 mb-3">
            <h3>Cheques {{ $direction === 'received' ? 'Received' : 'Issued' }}</h3>
            <div class="btn-group">
                <a class="btn btn-outline-primary" href="{{ route('cheques.dashboard') }}">Dashboard</a>
                @can('sale-payment-index')
                    <a class="btn {{ $direction === 'received' ? 'btn-primary' : 'btn-outline-primary' }}" href="{{ route('cheques.list', 'received') }}">Received</a>
                @endcan
                @can('purchases-index')
                    <a class="btn {{ $direction === 'issued' ? 'btn-primary' : 'btn-outline-primary' }}" href="{{ route('cheques.list', 'issued') }}">Issued</a>
                @endcan
            </div>
        </div>

        <div class="card mb-3"><div class="card-body">
            <form method="GET" action="{{ route('cheques.list', $direction) }}">
                <div class="row">
                    <div class="col-md-2 form-group">
                        <label>Status</label>
                        <select name="status" class="form-control">
                            <option value="">All</option>
                            @foreach (\App\Models\PaymentWithCheque::STATUSES as $key => $label)
                                <option value="{{ $key }}" @selected(($filters['status'] ?? '') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2 form-group">
                        <label>{{ $direction === 'received' ? 'Customer' : 'Supplier' }}</label>
                        <select name="party_id" class="form-control">
                            <option value="">All</option>
                            @foreach ($parties as $party)
                                <option value="{{ $party->id }}" @selected((string)($filters['party_id'] ?? '') === (string)$party->id)>{{ $party->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2 form-group">
                        <label>Assigned To</label>
                        <select name="assigned_to" class="form-control">
                            <option value="">All</option>
                            @foreach ($users as $user)
                                <option value="{{ $user->id }}" @selected((string)($filters['assigned_to'] ?? '') === (string)$user->id)>{{ $user->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2 form-group">
                        <label>Cheque Number</label>
                        <input class="form-control" name="cheque_no" value="{{ $filters['cheque_no'] ?? '' }}">
                    </div>
                    <div class="col-md-2 form-group">
                        <label>Date Type</label>
                        <select name="date_type" class="form-control">
                            <option value="payment" @selected($filters['date_type'] === 'payment')>Payment date</option>
                            <option value="due" @selected($filters['date_type'] === 'due')>Due date</option>
                        </select>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-4 form-group">
                        <label>Date Range</label>
                        <input type="text" class="daterangepicker-field form-control" value="{{ $starting_date }} To {{ $ending_date }}" readonly>
                        <input type="hidden" name="start_date" value="{{ $starting_date }}">
                        <input type="hidden" name="end_date" value="{{ $ending_date }}">
                    </div>
                </div>
                <button class="btn btn-primary" type="submit">Filter</button>
                <a class="btn btn-outline-secondary" href="{{ route('cheques.list', $direction) }}">Reset</a>
            </form>
        </div></div>

        <div class="card"><div class="card-body table-responsive">
            <table class="table table-striped table-bordered">
                <thead><tr><th>Cheque Number</th><th>{{ $direction === 'received' ? 'Received On' : 'Paid On' }}</th><th>Reference No</th><th>{{ $direction === 'received' ? 'Customer' : 'Supplier' }}</th><th class="text-right">Amount</th><th>Status</th><th>Assigned To</th><th>Due Date</th><th>Cleared Date</th><th>User</th><th>Actions</th></tr></thead>
                <tbody>
                    @forelse ($cheques as $cheque)
                        @php
                            $payment = $cheque->payment;
                            $parent = $direction === 'received' ? $payment->sale : $payment->purchase;
                            $party = $direction === 'received' ? $parent?->customer : $parent?->supplier;
                            $amount = $cheque->original_amount ?? $payment->amount;
                            $canEdit = auth()->user()->can($direction === 'received' ? 'sale-payment-edit' : 'purchase-payment-edit');
                        @endphp
                        <tr>
                            <td>{{ $cheque->cheque_no }}</td>
                            <td>{{ ($payment->payment_at ?? $payment->created_at)?->format('Y-m-d H:i') ?? '—' }}</td>
                            <td>{{ $parent?->reference_no ?? '—' }}</td>
                            <td>{{ $party?->name ?? '—' }}</td>
                            <td class="text-right">{{ number_format($amount, 2) }}</td>
                            <td>{{ \App\Models\PaymentWithCheque::STATUSES[$cheque->status] ?? $cheque->status }}</td>
                            <td>{{ $cheque->assignee?->name ?? '—' }}</td>
                            <td>{{ $cheque->due_date?->format('Y-m-d') ?? '—' }}</td>
                            <td>{{ $cheque->cleared_at?->format('Y-m-d H:i') ?? '—' }}</td>
                            <td>{{ $payment->user?->name ?? '—' }}</td>
                            <td class="text-nowrap">
                                <button class="btn btn-sm btn-outline-secondary" data-toggle="modal" data-target="#view-cheque-{{ $cheque->id }}">View</button>
                                @if ($canEdit)
                                    @unless (in_array($cheque->status, ['bounced', 'cancelled'], true))
                                        <button class="btn btn-sm btn-outline-primary" data-toggle="modal" data-target="#edit-cheque-{{ $cheque->id }}">Edit</button>
                                    @endunless
                                    <button class="btn btn-sm btn-outline-primary" data-toggle="modal" data-target="#assign-cheque-{{ $cheque->id }}">Assign</button>
                                    @unless (in_array($cheque->status, ['bounced', 'cancelled'], true))
                                        <button class="btn btn-sm btn-primary" data-toggle="modal" data-target="#status-cheque-{{ $cheque->id }}">Update Status</button>
                                    @endunless
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="11" class="text-center text-muted">No cheques found.</td></tr>
                    @endforelse
                </tbody>
            </table>
            {{ $cheques->links() }}
        </div></div>

        @foreach ($cheques as $cheque)
            @php
                $payment = $cheque->payment;
                $parent = $direction === 'received' ? $payment->sale : $payment->purchase;
                $party = $direction === 'received' ? $parent?->customer : $parent?->supplier;
                $amount = $cheque->original_amount ?? $payment->amount;
                $canEdit = auth()->user()->can($direction === 'received' ? 'sale-payment-edit' : 'purchase-payment-edit');
            @endphp
            <div class="modal fade" id="view-cheque-{{ $cheque->id }}" tabindex="-1" role="dialog">
                <div class="modal-dialog" role="document"><div class="modal-content">
                    <div class="modal-header"><h4 class="modal-title">Cheque {{ $cheque->cheque_no }}</h4><button type="button" class="close" data-dismiss="modal">&times;</button></div>
                    <div class="modal-body">
                        <p><strong>{{ $direction === 'received' ? 'Customer' : 'Supplier' }}:</strong> {{ $party?->name ?? '—' }}</p>
                        <p><strong>Reference:</strong> {{ $parent?->reference_no ?? '—' }} · <strong>Payment:</strong> {{ $payment->payment_reference }}</p>
                        <p><strong>Amount:</strong> {{ number_format($amount, 2) }} · <strong>Paid on:</strong> {{ ($payment->payment_at ?? $payment->created_at)?->format('Y-m-d H:i') ?? '—' }}</p>
                        @if (in_array($cheque->status, ['bounced', 'cancelled'], true))<p class="text-danger">Payment reversed; the invoice balance is open again.</p>@endif
                        <p><strong>Due date:</strong> {{ $cheque->due_date?->format('Y-m-d') ?? '—' }} · <strong>Status:</strong> {{ \App\Models\PaymentWithCheque::STATUSES[$cheque->status] ?? $cheque->status }}</p>
                        @if ($cheque->bounce_reason)<p><strong>Bounce reason:</strong> {{ $cheque->bounce_reason }}</p>@endif
                        <h5>Status History</h5>
                        @forelse ($cheque->statusHistory as $change)
                            <p>{{ $change->created_at->format('Y-m-d H:i') }}: {{ \App\Models\PaymentWithCheque::STATUSES[$change->from_status] ?? $change->from_status }} → {{ \App\Models\PaymentWithCheque::STATUSES[$change->to_status] ?? $change->to_status }} by {{ $change->user?->name ?? '—' }}@if ($change->note) — {{ $change->note }}@endif</p>
                        @empty
                            <p class="text-muted">No status changes yet.</p>
                        @endforelse
                    </div>
                </div></div>
            </div>
            @if ($canEdit)
                <div class="modal fade" id="edit-cheque-{{ $cheque->id }}" tabindex="-1" role="dialog">
                    <div class="modal-dialog" role="document"><div class="modal-content">
                        <form method="POST" action="{{ route('cheques.details', [$direction, $cheque->id]) }}">@csrf @method('PATCH')
                            <div class="modal-header"><h4 class="modal-title">Edit Cheque</h4><button type="button" class="close" data-dismiss="modal">&times;</button></div>
                            <div class="modal-body">
                                <div class="form-group"><label>Cheque Number *</label><input class="form-control" name="cheque_no" value="{{ $cheque->cheque_no }}" required maxlength="255"></div>
                                <div class="form-group"><label>Due Date</label><input type="text" class="form-control cheque-date" name="due_date" value="{{ $cheque->due_date?->format('Y-m-d') }}" placeholder="YYYY-MM-DD" autocomplete="off"></div>
                            </div>
                            <div class="modal-footer"><button class="btn btn-primary" type="submit">Save</button><button class="btn btn-secondary" type="button" data-dismiss="modal">Close</button></div>
                        </form>
                    </div></div>
                </div>
                <div class="modal fade" id="assign-cheque-{{ $cheque->id }}" tabindex="-1" role="dialog">
                    <div class="modal-dialog" role="document"><div class="modal-content">
                        <form method="POST" action="{{ route('cheques.assignee', [$direction, $cheque->id]) }}">@csrf @method('PATCH')
                            <div class="modal-header"><h4 class="modal-title">Reassign Cheque</h4><button type="button" class="close" data-dismiss="modal">&times;</button></div>
                            <div class="modal-body"><div class="form-group"><label>Assignee</label><select name="assigned_to" class="form-control"><option value="">None</option>@foreach ($users as $user)<option value="{{ $user->id }}" @selected($cheque->assigned_to === $user->id)>{{ $user->name }}</option>@endforeach</select></div></div>
                            <div class="modal-footer"><button class="btn btn-primary" type="submit">Save</button><button class="btn btn-secondary" type="button" data-dismiss="modal">Close</button></div>
                        </form>
                    </div></div>
                </div>
                <div class="modal fade" id="status-cheque-{{ $cheque->id }}" tabindex="-1" role="dialog">
                    <div class="modal-dialog" role="document"><div class="modal-content">
                        <form method="POST" action="{{ route('cheques.status', [$direction, $cheque->id]) }}">@csrf @method('PATCH')
                            <div class="modal-header"><h4 class="modal-title">Update Status · {{ $cheque->cheque_no }}</h4><button type="button" class="close" data-dismiss="modal">&times;</button></div>
                            <div class="modal-body">
                                <p><strong>Current Status:</strong> {{ \App\Models\PaymentWithCheque::STATUSES[$cheque->status] ?? $cheque->status }}</p>
                                <div class="form-group"><label>New Status *</label><select name="status" class="form-control cheque-status-select" required>@foreach (\App\Models\PaymentWithCheque::STATUSES as $key => $label)<option value="{{ $key }}" @selected($cheque->status === $key)>{{ $label }}</option>@endforeach</select></div>
                                <div class="form-group cheque-bounce-reason" style="display:none"><label>Bounce Reason *</label><textarea name="bounce_reason" class="form-control" maxlength="2000"></textarea></div>
                                <p class="text-muted">Bounced or Cancelled reverses this payment and reopens the balance. Record a new payment for a replacement cheque.</p>
                                <div class="form-group"><label>Note</label><textarea name="note" class="form-control" maxlength="2000"></textarea></div>
                                <h5>Status History</h5>
                                @forelse ($cheque->statusHistory as $change)
                                    <p>{{ $change->created_at->format('Y-m-d H:i') }}: {{ \App\Models\PaymentWithCheque::STATUSES[$change->from_status] ?? $change->from_status }} → {{ \App\Models\PaymentWithCheque::STATUSES[$change->to_status] ?? $change->to_status }}@if ($change->note) — {{ $change->note }}@endif</p>
                                @empty<p class="text-muted">No status changes yet.</p>@endforelse
                            </div>
                            <div class="modal-footer"><button class="btn btn-primary" type="submit">Save</button><button class="btn btn-secondary" type="button" data-dismiss="modal">Close</button></div>
                        </form>
                    </div></div>
                </div>
            @endif
        @endforeach
    </div>
</section>
@endsection

@push('scripts')
<script>
    $('.cheque-status-select').on('change', function () {
        var bounced = $(this).val() === 'bounced';
        var field = $(this).closest('.modal-body').find('.cheque-bounce-reason');
        field.toggle(bounced);
        field.find('textarea').prop('required', bounced);
    }).trigger('change');
</script>
@endpush
