<div class="d-flex flex-wrap mb-3" role="group" aria-label="Asset management pages">
    @can('asset-view')
        <a class="btn btn-outline-primary mr-1 mb-1" href="{{ route('assets.dashboard') }}">Dashboard</a>
        <a class="btn btn-outline-primary mr-1 mb-1" href="{{ route('assets.index') }}">Assets</a>
    @endcan
    @canany(['asset-view', 'asset-allocation-create', 'asset-allocation-revoke'])
        <a class="btn btn-outline-primary mr-1 mb-1" href="{{ route('assets.allocations') }}">Allocations</a>
        <a class="btn btn-outline-primary mr-1 mb-1" href="{{ route('assets.revocations') }}">Revocations</a>
    @endcanany
    @canany(['asset-view', 'asset-maintenance-create', 'asset-maintenance-manage'])
        <a class="btn btn-outline-primary mr-1 mb-1" href="{{ route('assets.maintenance') }}">Maintenance</a>
    @endcanany
    @can('asset-category-manage')
        <a class="btn btn-outline-primary mr-1 mb-1" href="{{ route('assets.categories') }}">Categories</a>
    @endcan
</div>
