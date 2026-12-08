@extends('backend.layout.main')

@section('content')
<section class="forms"><div class="container-fluid mt-3">
    <div class="d-flex justify-content-between align-items-center"><h3>{{ $asset->name }} <small class="text-muted">{{ $asset->code }}</small></h3>@can('asset-edit')<a class="btn btn-outline-primary" href="{{ route('assets.edit', $asset) }}">Edit Asset</a>@endcan</div>
    @include('asset::partials.nav')
    <div class="card mb-3"><div class="card-body"><div class="row">
        <div class="col-md-4"><strong>Location:</strong> {{ $asset->warehouse?->name }}</div>
        <div class="col-md-4"><strong>Category:</strong> {{ $asset->category?->name ?? '—' }}</div>
        <div class="col-md-4"><strong>Quantity:</strong> {{ $asset->quantity }} ({{ $asset->availableQuantity() }} available)</div>
        <div class="col-md-4"><strong>Ownership:</strong> {{ ucfirst($asset->ownership_type ?? '—') }}</div>
        <div class="col-md-4"><strong>Unit Cost:</strong> {{ number_format($asset->unit_cost, 2) }}</div>
        <div class="col-md-4"><strong>Purchase Date:</strong> {{ $asset->purchase_date?->format('Y-m-d') ?? '—' }}</div>
        <div class="col-md-4"><strong>Model:</strong> {{ $asset->model ?? '—' }}</div>
        <div class="col-md-4"><strong>Serial:</strong> {{ $asset->serial_no ?? '—' }}</div>
        <div class="col-md-4"><strong>Allocatable:</strong> {{ $asset->is_allocatable ? 'Yes' : 'No' }}</div>
        @if($asset->description)<div class="col-md-12 mt-2">{{ $asset->description }}</div>@endif
        @if($asset->image)<div class="col-md-12 mt-2"><img src="{{ route('assets.image', $asset) }}" alt="Asset image" style="max-width:240px;max-height:180px"></div>@endif
    </div></div></div>
    <div class="card mb-3"><div class="card-body"><h5>Warranties</h5><div class="table-responsive"><table class="table table-striped"><thead><tr><th>Start</th><th>Expiry</th><th>Months</th><th>Additional Cost</th><th>Notes</th></tr></thead><tbody>
        @forelse($asset->warranties as $warranty)
            <tr><td>{{ $warranty->starts_on->format('Y-m-d') }}</td><td>{{ $warranty->expires_on->format('Y-m-d') }}</td><td>{{ $warranty->months }}</td><td>{{ number_format($warranty->additional_cost, 2) }}</td><td>{{ $warranty->notes }}</td></tr>
        @empty<tr><td colspan="5" class="text-muted">No warranties recorded.</td></tr>@endforelse
    </tbody></table></div></div></div>
    <div class="card mb-3"><div class="card-body"><h5>Allocations</h5><div class="table-responsive"><table class="table table-striped"><thead><tr><th>Code</th><th>Custodian</th><th>Quantity</th><th>Remaining</th><th>From</th><th>Until</th></tr></thead><tbody>
        @forelse($asset->allocations as $allocation)
            <tr><td>{{ $allocation->code }}</td><td>{{ $allocation->user?->name ?? '—' }}</td><td>{{ $allocation->quantity }}</td><td>{{ $allocation->quantity - $allocation->revocations->sum('quantity') }}</td><td>{{ $allocation->allocated_from->format('Y-m-d') }}</td><td>{{ $allocation->allocated_until?->format('Y-m-d') ?? '—' }}</td></tr>
        @empty<tr><td colspan="6" class="text-muted">No allocations.</td></tr>@endforelse
    </tbody></table></div></div></div>
    <div class="card"><div class="card-body"><h5>History</h5><div class="table-responsive"><table class="table table-striped"><thead><tr><th>When</th><th>Event</th><th>Quantity</th><th>By</th><th>Details</th></tr></thead><tbody>
        @forelse($asset->events as $event)
            <tr><td>{{ $event->created_at->format('Y-m-d H:i') }}</td><td>{{ str_replace('_', ' ', ucfirst($event->event_type)) }}</td><td>{{ $event->quantity }}</td><td>{{ $event->actor?->name ?? '—' }}</td><td>{{ $event->details }}</td></tr>
        @empty<tr><td colspan="5" class="text-muted">No history.</td></tr>@endforelse
    </tbody></table></div></div></div>
</div></section>
@endsection
