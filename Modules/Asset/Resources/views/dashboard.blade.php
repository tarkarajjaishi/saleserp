@extends('backend.layout.main')

@section('content')
<section class="forms"><div class="container-fluid mt-3">
    <h3>Asset Management</h3>
    @include('asset::partials.nav')
    <div class="row">
        <div class="col-md-3"><div class="card"><div class="card-body"><h6>Total Units</h6><h3>{{ $total }}</h3></div></div></div>
        <div class="col-md-3"><div class="card"><div class="card-body"><h6>Allocated Units</h6><h3>{{ $allocated }}</h3></div></div></div>
        <div class="col-md-3"><div class="card"><div class="card-body"><h6>Under Maintenance</h6><h3>{{ $maintenance }}</h3></div></div></div>
        <div class="col-md-3"><div class="card"><div class="card-body"><h6>Allocated to You</h6><h3>{{ $mine }}</h3></div></div></div>
    </div>
    <div class="row">
        <div class="col-md-6"><div class="card"><div class="card-body">
            <h5>Assets by Category</h5>
            <table class="table table-striped"><thead><tr><th>Category</th><th class="text-right">Units</th></tr></thead><tbody>
                @forelse($byCategory as $row)
                    <tr><td>{{ $row->category?->name ?? 'Uncategorized' }}</td><td class="text-right">{{ $row->total_quantity }}</td></tr>
                @empty
                    <tr><td colspan="2" class="text-muted">No assets registered.</td></tr>
                @endforelse
            </tbody></table>
        </div></div></div>
        <div class="col-md-6"><div class="card"><div class="card-body">
            <h5>Warranties Expiring Within 30 Days</h5>
            <table class="table table-striped"><thead><tr><th>Asset</th><th>Expiry</th></tr></thead><tbody>
                @forelse($expiring as $warranty)
                    <tr><td><a href="{{ route('assets.show', $warranty->asset) }}">{{ $warranty->asset->name }}</a></td><td>{{ $warranty->expires_on->format('Y-m-d') }}</td></tr>
                @empty
                    <tr><td colspan="2" class="text-muted">No warranties expiring soon.</td></tr>
                @endforelse
            </tbody></table>
        </div></div></div>
    </div>
</div></section>
@endsection
