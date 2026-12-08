@extends('backend.layout.main')

@section('content')
<section class="forms"><div class="container-fluid mt-3">
    <h3>Asset Maintenance</h3>
    @include('asset::partials.nav')
    <x-success-message key="message" />
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    @can('asset-maintenance-create')
    <div class="card mb-3"><div class="card-body"><h5>Request Maintenance</h5>
        <form method="POST" action="{{ route('assets.maintenance.store') }}" enctype="multipart/form-data">@csrf
            <input type="hidden" name="request_key" value="{{ old('request_key', (string) \Illuminate\Support\Str::uuid()) }}">
            <div class="row">
                <div class="col-md-4 form-group"><label>Asset *</label><select class="form-control" name="asset_id" required><option value="">Select asset</option>@foreach($assets as $asset)<option value="{{ $asset->id }}">{{ $asset->code }} — {{ $asset->name }}</option>@endforeach</select></div>
                <div class="col-md-4 form-group"><label>Allocation</label><select class="form-control" name="allocation_id">@can('asset-maintenance-manage')<option value="">Unallocated asset</option>@else<option value="">Select allocation</option>@endcan @foreach($allocations as $allocation)<option value="{{ $allocation->id }}">{{ $allocation->code }} — {{ $allocation->asset?->name ?? '—' }}</option>@endforeach</select></div>
                <div class="col-md-4 form-group"><label>Quantity *</label><input type="number" class="form-control" name="quantity" min="1" value="1" required></div>
                <div class="col-md-4 form-group"><label>Priority *</label><select class="form-control" name="priority" required><option value="low">Low</option><option value="medium" selected>Medium</option><option value="high">High</option></select></div>
                <div class="col-md-4 form-group"><label>Assigned To</label><select class="form-control" name="assigned_to"><option value="">Unassigned</option>@foreach($users as $user)<option value="{{ $user->id }}">{{ $user->name }}</option>@endforeach</select></div>
                <div class="col-md-4 form-group"><label>Attachment</label><input type="file" class="form-control" name="attachment" accept=".pdf,.jpg,.jpeg,.png"><small>PDF or image, up to 5 MB.</small></div>
                <div class="col-md-12 form-group"><label>Details *</label><textarea class="form-control" name="details" required></textarea></div>
            </div><button class="btn btn-primary" type="submit">Request Maintenance</button>
        </form>
    </div></div>
    @endcan
    <div class="card mb-3"><div class="card-body"><form method="GET" action="{{ route('assets.maintenance') }}"><div class="row">
        <div class="col-md-3 form-group"><label>Status</label><select class="form-control" name="status"><option value="">All</option>@foreach(['new' => 'New', 'in_progress' => 'In Progress', 'completed' => 'Completed', 'cancelled' => 'Cancelled'] as $value => $label)<option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>@endforeach</select></div>
        <div class="col-md-3 form-group"><label>Priority</label><select class="form-control" name="priority"><option value="">All</option>@foreach(['low' => 'Low', 'medium' => 'Medium', 'high' => 'High'] as $value => $label)<option value="{{ $value }}" @selected(($filters['priority'] ?? '') === $value)>{{ $label }}</option>@endforeach</select></div>
    </div><button class="btn btn-primary" type="submit">Filter</button> <a class="btn btn-outline-secondary" href="{{ route('assets.maintenance') }}">Reset</a></form></div></div>
    <div class="card"><div class="card-body table-responsive"><table class="table table-striped table-bordered"><thead><tr><th>Code</th><th>Asset</th><th>Quantity</th><th>Status</th><th>Priority</th><th>Details</th><th>Assigned To</th><th>Requested By</th><th>Attachment</th><th>Action</th></tr></thead><tbody>
        @forelse($maintenances as $maintenance)
            <tr><td>{{ $maintenance->code }}</td><td>{{ $maintenance->asset?->name ?? '—' }}</td><td>{{ $maintenance->quantity }}</td><td>{{ str_replace('_', ' ', ucfirst($maintenance->status)) }}</td><td>{{ ucfirst($maintenance->priority) }}</td><td>{{ $maintenance->details }}@if($maintenance->resolution)<hr>{{ $maintenance->resolution }}@endif</td><td>{{ $maintenance->assignee?->name ?? '—' }}</td><td>{{ $maintenance->requester?->name ?? '—' }}</td><td>@if($maintenance->attachment)<a href="{{ route('assets.maintenance.attachment', $maintenance) }}">Download</a>@else — @endif</td><td>
                @can('asset-maintenance-manage')
                    @unless(in_array($maintenance->status, ['completed', 'cancelled'], true))
                        <form method="POST" action="{{ route('assets.maintenance.update', $maintenance) }}">@csrf @method('PATCH')
                            <select class="form-control form-control-sm mb-1" name="status" aria-label="Maintenance status">
                                @foreach(['new' => 'New', 'in_progress' => 'In Progress', 'completed' => 'Completed', 'cancelled' => 'Cancelled'] as $value => $label)
                                    <option value="{{ $value }}" @selected($maintenance->status === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <select class="form-control form-control-sm mb-1" name="assigned_to" aria-label="Maintenance assignee"><option value="">Unassigned</option>@foreach($users as $user)<option value="{{ $user->id }}" @selected($maintenance->assigned_to == $user->id)>{{ $user->name }}</option>@endforeach</select>
                            <textarea class="form-control form-control-sm mb-1" name="resolution" placeholder="Resolution (required to complete)">{{ $maintenance->resolution }}</textarea>
                            <button class="btn btn-sm btn-outline-primary" type="submit">Update</button>
                        </form>
                    @endunless
                @endcan
            </td></tr>
        @empty<tr><td colspan="10" class="text-center text-muted">No maintenance requests.</td></tr>@endforelse
    </tbody></table>{{ $maintenances->links() }}</div></div>
</div></section>
@endsection
