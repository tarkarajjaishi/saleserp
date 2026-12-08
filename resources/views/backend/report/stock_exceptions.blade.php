@extends('backend.layout.main')

@section('content')
<div class="container-fluid mb-4">
    <div class="d-flex justify-content-between align-items-center flex-wrap mt-3 mb-3">
        <div>
            <h3 class="mb-1">{{ __('Stock exceptions') }}</h3>
            <p class="text-muted mb-0">{{ __('Current warehouse stock snapshot. These are alerts, not stock corrections.') }}</p>
        </div>
        @can('stock-report')
            <a class="btn btn-outline-primary" href="{{ route('report.stock-ledger', array_filter(['warehouse_id' => $warehouseId])) }}">{{ __('db.Stock Ledger') }}</a>
        @endcan
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <form method="get" action="{{ route('report.stock-exceptions') }}" class="row align-items-end">
                <div class="form-group col-md-3">
                    <label for="wave32-type">{{ __('Exception') }}</label>
                    <select class="form-control" id="wave32-type" name="type">
                        @foreach ($allowedTypes as $allowed)
                            <option value="{{ $allowed }}" @selected($allowed === $type)>{{ ['low_stock' => __('Low stock'), 'oversold' => __('Negative stock'), 'expiry' => __('Expired / expiring in 30 days')][$allowed] }}</option>
                        @endforeach
                    </select>
                </div>
                @if (!$restricted)
                    <div class="form-group col-md-3">
                        <label for="wave32-warehouse">{{ __('db.Warehouse') }}</label>
                        <select class="form-control" id="wave32-warehouse" name="warehouse_id">
                            <option value="0">{{ __('db.All Warehouse') }}</option>
                            @foreach ($warehouses as $warehouse)
                                <option value="{{ $warehouse->id }}" @selected((int) $warehouseId === (int) $warehouse->id)>{{ $warehouse->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @else
                    <input type="hidden" name="warehouse_id" value="{{ $warehouseId }}">
                @endif
                <div class="form-group col-md-4">
                    <label for="wave32-search">{{ __('db.Search') }}</label>
                    <input class="form-control" id="wave32-search" name="search" maxlength="80" value="{{ $search }}" placeholder="{{ __('Product name or code') }}">
                </div>
                <div class="form-group col-md-2 d-flex">
                    <button class="btn btn-primary mr-2" type="submit">{{ __('db.Search') }}</button>
                    <a class="btn btn-light" href="{{ route('report.stock-exceptions', ['type' => $type]) }}">{{ __('db.Reset') }}</a>
                </div>
            </form>
            <p class="small text-muted mb-0">
                @if ($type === 'low_stock')
                    {{ __('Low stock compares the configured product threshold with the sum of all stock identities in each warehouse. The global view also lists products that have never been assigned to a warehouse.') }}
                @elseif ($type === 'oversold')
                    {{ __('Negative stock identifies individual negative warehouse stock rows; positive batches, variants, or serial numbers do not offset them.') }}
                @else
                    {{ __('Expiry alerts include net-positive warehouse stock in batches dated today or earlier and through the next 30 days.') }}
                @endif
            </p>
        </div>
    </div>

    <div class="card">
        <div class="card-body table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>{{ __('db.Product Name') }}</th>
                        <th>{{ __('db.Product Code') }}</th>
                        <th>{{ __('db.Warehouse') }}</th>
                        <th class="text-right">{{ __('db.Quantity') }}</th>
                        @if ($type === 'low_stock')
                            <th class="text-right">{{ __('Alert quantity') }}</th>
                            <th class="text-right">{{ __('Suggested reorder quantity') }}</th>
                        @endif
                        @if ($type !== 'low_stock')
                            <th>{{ __('db.Batch No') }} / {{ __('Variant') }}</th>
                        @endif
                        @if ($type === 'expiry')
                            <th>{{ __('db.Expiry Date') }}</th>
                        @endif
                        <th>{{ __('db.Action') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $item)
                    <tr>
                        <td>{{ $item->product_name }}</td>
                        <td>{{ $item->product_code }}</td>
                        <td>
                            {{ $item->warehouse_name }}
                            @if ($item->assignment_status === 'unassigned')
                                <span class="badge badge-warning">{{ __('Needs assignment') }}</span>
                            @endif
                        </td>
                        <td class="text-right {{ (float) $item->current_qty < 0 ? 'text-danger' : '' }}">{{ number_format((float) $item->current_qty, gen_setting()->decimal, '.', '') }}</td>
                        @if ($type === 'low_stock')
                            <td class="text-right">{{ number_format((float) $item->threshold_qty, gen_setting()->decimal, '.', '') }}</td>
                            <td class="text-right">{{ number_format((float) $item->suggested_qty, gen_setting()->decimal, '.', '') }}</td>
                        @endif
                        @if ($type !== 'low_stock')
                            <td>
                                {{ $item->batch_no ?: '—' }}
                                @if($item->variant_id) · {{ $item->variant_name ?: '#'.$item->variant_id }} @endif
                                @if($item->imei_number) · {{ $item->imei_number }} @endif
                            </td>
                        @endif
                        @if ($type === 'expiry')
                            <td><span class="badge {{ \Carbon\Carbon::parse($item->expiry_date)->isBefore(today()) ? 'badge-danger' : 'badge-warning' }}">{{ $item->expiry_date }}</span></td>
                        @endif
                        <td>
                            @can('stock-report')
                                @if ($item->warehouse_id)
                                    <a href="{{ route('report.stock-ledger', array_filter(['product_id' => $item->product_id, 'warehouse_id' => $item->warehouse_id, 'product_batch_id' => $item->product_batch_id])) }}">{{ __('db.Stock Ledger') }}</a>
                                @else
                                    <span class="text-muted">{{ __('No warehouse stock row') }}</span>
                                @endif
                            @else
                                <span class="text-muted">{{ __('Read only') }}</span>
                            @endcan
                            @can('purchases-add')
                                <span class="text-muted mx-1">·</span><a href="{{ route('purchases.create') }}">{{ __('db.Purchase') }}</a>
                            @endcan
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="8" class="text-center py-4 text-muted">{{ __('No matching stock exceptions in this scope.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
            {{ $rows->links() }}
        </div>
    </div>
</div>
@endsection
