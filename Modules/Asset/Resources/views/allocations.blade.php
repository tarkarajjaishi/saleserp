@extends('backend.layout.main')

@section('content')
<section class="forms"><div class="container-fluid mt-3">
    <h3>Asset Allocations</h3>
    @include('asset::partials.nav')
    <x-success-message key="message" />
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    @can('asset-allocation-create')
    <div class="card mb-3"><div class="card-body"><h5>Allocate Asset</h5><form method="POST" action="{{ route('assets.allocations.store') }}">@csrf
        <input type="hidden" name="request_key" value="{{ old('request_key', (string) \Illuminate\Support\Str::uuid()) }}">
        <div class="row">
            <div class="col-md-4 form-group"><label>Asset *</label><select class="form-control" name="asset_id" required><option value="">Select asset</option>@foreach($assets as $asset)<option value="{{ $asset->id }}">{{ $asset->code }} — {{ $asset->name }}</option>@endforeach</select></div>
            <div class="col-md-4 form-group"><label>Custodian *</label><select class="form-control" name="user_id" required><option value="">Select user</option>@foreach($users as $user)<option value="{{ $user->id }}">{{ $user->name }}</option>@endforeach</select></div>
            <div class="col-md-4 form-group"><label>Quantity *</label><input type="number" class="form-control" name="quantity" min="1" value="1" required></div>
            <div class="col-md-4 form-group"><label>Allocated From *</label><input type="text" class="form-control asset-date" name="allocated_from" value="{{ now()->toDateString() }}" placeholder="YYYY-MM-DD" autocomplete="off" required></div>
            <div class="col-md-4 form-group"><label>Allocated Until</label><input type="text" class="form-control asset-date" name="allocated_until" placeholder="YYYY-MM-DD" autocomplete="off"></div>
            <div class="col-md-4 form-group"><label>Reason</label><input class="form-control" name="reason"></div>
        </div><button class="btn btn-primary" type="submit">Allocate</button>
    </form></div></div>
    @endcan
    <div class="card"><div class="card-body table-responsive"><table class="table table-striped table-bordered"><thead><tr><th>Code</th><th>Asset</th><th>Custodian</th><th>Quantity</th><th>Remaining</th><th>From</th><th>Until</th><th>Allocated By</th><th>Reason</th><th>Action</th></tr></thead><tbody>
        @forelse($allocations as $allocation)
            @php
                $remaining = $allocation->quantity - $allocation->revocations->sum('quantity');
            @endphp
            <tr><td>{{ $allocation->code }}</td><td>{{ $allocation->asset?->name ?? '—' }}</td><td>{{ $allocation->user?->name ?? '—' }}</td><td>{{ $allocation->quantity }}</td><td>{{ $remaining }}</td><td>{{ $allocation->allocated_from->format('Y-m-d') }}</td><td>{{ $allocation->allocated_until?->format('Y-m-d') ?? '—' }}</td><td>{{ $allocation->allocatedBy?->name ?? '—' }}</td><td>{{ $allocation->reason }}</td><td>
                @can('asset-allocation-revoke')
                    @if($remaining > 0)<form method="POST" action="{{ route('assets.allocations.revoke', $allocation) }}">@csrf
                        <input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                        <input type="number" class="form-control form-control-sm mb-1" name="quantity" min="1" max="{{ $remaining }}" value="{{ $remaining }}" aria-label="Revoke quantity" required>
                        <input type="text" class="form-control form-control-sm asset-date mb-1" name="revoked_at" value="{{ now()->toDateString() }}" placeholder="YYYY-MM-DD" autocomplete="off" aria-label="Revoked at" required>
                        <input class="form-control form-control-sm mb-1" name="reason" placeholder="Reason" required>
                        <button class="btn btn-sm btn-outline-danger" type="submit">Revoke</button>
                    </form>@endif
                @endcan
            </td></tr>
        @empty<tr><td colspan="10" class="text-center text-muted">No allocations.</td></tr>@endforelse
    </tbody></table>{{ $allocations->links() }}</div></div>
</div></section>
@endsection

@push('scripts')<script>$(function () { $('.asset-date').datepicker({format: 'yyyy-mm-dd', autoclose: true, todayHighlight: true}); });</script>@endpush
