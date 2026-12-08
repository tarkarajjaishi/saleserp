@extends('backend.layout.main')

@section('content')
<section class="forms"><div class="container-fluid mt-3">
    <div class="d-flex justify-content-between align-items-center"><h3>Assets</h3>
        @can('asset-create')<a class="btn btn-primary" href="{{ route('assets.create') }}">Add Asset</a>@endcan
    </div>
    @include('asset::partials.nav')
    <div class="card mb-3"><div class="card-body"><form method="GET" action="{{ route('assets.index') }}">
        <div class="row">
            <div class="col-md-3 form-group"><label>Search</label><input class="form-control" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Code, name or serial"></div>
            <div class="col-md-3 form-group"><label>Location</label><select class="form-control" name="warehouse_id"><option value="">All</option>@foreach($warehouses as $warehouse)<option value="{{ $warehouse->id }}" @selected(($filters['warehouse_id'] ?? '') == $warehouse->id)>{{ $warehouse->name }}</option>@endforeach</select></div>
            <div class="col-md-3 form-group"><label>Category</label><select class="form-control" name="category_id"><option value="">All</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected(($filters['category_id'] ?? '') == $category->id)>{{ $category->name }}</option>@endforeach</select></div>
            <div class="col-md-3 form-group"><label>Ownership</label><select class="form-control" name="ownership_type"><option value="">All</option>@foreach(['owned' => 'Owned', 'rented' => 'Rented', 'leased' => 'Leased'] as $value => $label)<option value="{{ $value }}" @selected(($filters['ownership_type'] ?? '') === $value)>{{ $label }}</option>@endforeach</select></div>
        </div>
        <button class="btn btn-primary" type="submit">Filter</button> <a class="btn btn-outline-secondary" href="{{ route('assets.index') }}">Reset</a>
    </form></div></div>
    <div class="card"><div class="card-body table-responsive">
        <table class="table table-striped table-bordered"><thead><tr><th>Code</th><th>Name</th><th>Location</th><th>Category</th><th>Quantity</th><th>Available</th><th>Ownership</th><th>Unit Cost</th><th>Serial / Model</th><th>Actions</th></tr></thead><tbody>
            @forelse($assets as $asset)
                @php
                    $available = $asset->quantity - ($asset->allocations_sum_quantity ?? 0) + ($asset->revocations_sum_quantity ?? 0) - ($asset->unavailable_maintenance_sum ?? 0);
                @endphp
                <tr><td>{{ $asset->code }}</td><td>{{ $asset->name }}</td><td>{{ $asset->warehouse?->name }}</td><td>{{ $asset->category?->name ?? '—' }}</td><td>{{ $asset->quantity }}</td><td>{{ $available }}</td><td>{{ ucfirst($asset->ownership_type ?? '—') }}</td><td>{{ number_format($asset->unit_cost, 2) }}</td><td>{{ $asset->serial_no ?: $asset->model }}</td><td class="text-nowrap"><a class="btn btn-sm btn-outline-primary" href="{{ route('assets.show', $asset) }}">View</a> @can('asset-edit')<a class="btn btn-sm btn-outline-secondary" href="{{ route('assets.edit', $asset) }}">Edit</a>@endcan</td></tr>
            @empty
                <tr><td colspan="10" class="text-center text-muted">No assets found.</td></tr>
            @endforelse
        </tbody></table>
        {{ $assets->links() }}
    </div></div>
</div></section>
@endsection
