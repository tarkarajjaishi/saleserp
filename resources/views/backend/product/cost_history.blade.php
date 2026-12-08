@extends('backend.layout.main')

@section('content')
@php
    $sourceLabels = [
        'product_edit' => __('db.product'),
        'product_import' => __('db.product').' — '.__('db.import'),
        'purchase' => __('db.Purchase'),
        'purchase_import' => __('db.Purchase').' — '.__('db.import'),
        'system' => 'system',
    ];
@endphp
<section class="container-fluid py-4">
    <div class="card">
        <div class="card-header d-flex align-items-center justify-content-between">
            <h3 class="mb-0">{{ __('db.Product History') }} — {{ __('db.Cost') }}</h3>
            <a class="btn btn-outline-secondary" href="{{ route('products.index') }}">{{ __('db.product_list') }}</a>
        </div>
        <div class="card-body">
            <form method="GET" class="row align-items-end mb-4">
                <div class="form-group col-lg-3 col-md-6">
                    <label for="cost-history-product">{{ __('db.search_product') }}</label>
                    <input id="cost-history-product" class="form-control" name="product" value="{{ request('product') }}" maxlength="191">
                </div>
                <div class="form-group col-lg-2 col-md-6">
                    <label for="cost-history-source">{{ __('db.accounting_health_orphan_source_type') }}</label>
                    <select id="cost-history-source" class="form-control" name="source">
                        <option value="">{{ __('db.All') }}</option>
                        @foreach(\App\Models\ProductCostChange::SOURCES as $source)
                            <option value="{{ $source }}" @selected(request('source') === $source)>{{ $sourceLabels[$source] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group col-lg-2 col-md-6">
                    <label for="cost-history-reference">{{ __('db.accounting_health_reference') }}</label>
                    <input id="cost-history-reference" class="form-control" name="reference" value="{{ request('reference') }}" maxlength="191">
                </div>
                <div class="form-group col-lg-2 col-md-6">
                    <label for="cost-history-from">{{ __('db.From') }}</label>
                    <input id="cost-history-from" class="form-control" type="date" name="from" value="{{ request('from') }}">
                </div>
                <div class="form-group col-lg-2 col-md-6">
                    <label for="cost-history-to">{{ __('db.To') }}</label>
                    <input id="cost-history-to" class="form-control" type="date" name="to" value="{{ request('to') }}">
                </div>
                <div class="form-group col-lg-1 col-md-6 d-flex">
                    <button class="btn btn-primary mr-2" type="submit" aria-label="{{ __('db.Search') }}"><i class="ti ti-search"></i></button>
                    <a class="btn btn-outline-secondary" href="{{ route('products.cost-history') }}" aria-label="{{ __('db.Reset') }}"><i class="ti ti-refresh"></i></a>
                </div>
            </form>

            <div class="table-responsive">
                <table class="table table-hover table-bordered">
                    <thead>
                        <tr>
                            <th>{{ __('db.Created At') }}</th>
                            <th>{{ __('db.product') }}</th>
                            <th>{{ __('db.Previous') }} {{ __('db.Cost') }}</th>
                            <th>{{ __('db.Cost') }}</th>
                            <th>{{ __('db.User') }}</th>
                            <th>{{ __('db.accounting_health_orphan_source_type') }}</th>
                            <th>{{ __('db.document') }} / {{ __('db.accounting_health_reference') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($changes as $change)
                            <tr>
                                <td>{{ $change->created_at?->format('Y-m-d H:i:s') }}</td>
                                <td>{{ $change->product_name }} ({{ $change->product_code }}) #{{ $change->product_id }}</td>
                                <td>{{ format_currency($change->previous_cost) }}</td>
                                <td>{{ format_currency($change->new_cost) }}</td>
                                <td>{{ $change->user_name ?: optional($change->user)->name ?: '—' }}</td>
                                <td>{{ $sourceLabels[$change->source] ?? $change->source }}</td>
                                <td>
                                    @if($change->source_document_type || $change->source_document_id)
                                        {{ class_basename($change->source_document_type ?: '') }}{{ $change->source_document_id ? ' #' . $change->source_document_id : '' }}
                                    @endif
                                    {{ $change->source_reference ? '— ' . $change->source_reference : '' }}
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center">{{ __('db.No data available') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $changes->links() }}
        </div>
    </div>
</section>
@endsection
