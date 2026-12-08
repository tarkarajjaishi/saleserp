@extends('backend.layout.main')

@section('content')
@php
    $editing = $asset->exists;
    $warrantyRows = old('warranties', $editing ? $asset->warranties->all() : []);
    $nextWarrantyIndex = max(array_keys($warrantyRows) ?: [-1]) + 1;
@endphp
<section class="forms"><div class="container-fluid mt-3">
    <h3>{{ $editing ? 'Edit Asset' : 'Add Asset' }}</h3>
    @include('asset::partials.nav')
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    <form method="POST" action="{{ $editing ? route('assets.update', $asset) : route('assets.store') }}" enctype="multipart/form-data">
        @csrf
        @if($editing)@method('PUT')@endif
        @unless($editing)<input type="hidden" name="request_key" value="{{ old('request_key', (string) \Illuminate\Support\Str::uuid()) }}">@endunless
        <div class="card"><div class="card-body"><div class="row">
            <div class="col-md-4 form-group"><label>Location *</label><select class="form-control" name="warehouse_id" {{ $editing ? 'disabled' : 'required' }}><option value="">Select location</option>@foreach($warehouses as $warehouse)<option value="{{ $warehouse->id }}" @selected(old('warehouse_id', $asset->warehouse_id) == $warehouse->id)>{{ $warehouse->name }}</option>@endforeach</select></div>
            <div class="col-md-4 form-group"><label>Asset Code</label><input class="form-control" name="code" value="{{ old('code', $asset->code) }}" placeholder="Automatic if blank" {{ $editing ? 'required' : '' }}></div>
            <div class="col-md-4 form-group"><label>Asset Name *</label><input class="form-control" name="name" value="{{ old('name', $asset->name) }}" required></div>
            <div class="col-md-4 form-group"><label>Quantity *</label><input class="form-control" type="number" name="quantity" min="1" value="{{ old('quantity', $asset->quantity ?? 1) }}" required></div>
            <div class="col-md-4 form-group"><label>Category</label><select class="form-control" name="category_id"><option value="">Uncategorized</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected(old('category_id', $asset->category_id) == $category->id)>{{ $category->name }}</option>@endforeach</select></div>
            <div class="col-md-4 form-group"><label>Ownership</label><select class="form-control" name="ownership_type"><option value="">Select</option>@foreach(['owned' => 'Owned', 'rented' => 'Rented', 'leased' => 'Leased'] as $value => $label)<option value="{{ $value }}" @selected(old('ownership_type', $asset->ownership_type) === $value)>{{ $label }}</option>@endforeach</select></div>
            <div class="col-md-4 form-group"><label>Model</label><input class="form-control" name="model" value="{{ old('model', $asset->model) }}"></div>
            <div class="col-md-4 form-group"><label>Serial Number</label><input class="form-control" name="serial_no" value="{{ old('serial_no', $asset->serial_no) }}"><small>Use a separate asset record for each serialized unit.</small></div>
            <div class="col-md-4 form-group"><label>Purchase Date</label><input type="text" class="form-control asset-date" name="purchase_date" value="{{ old('purchase_date', $asset->purchase_date?->format('Y-m-d')) }}" placeholder="YYYY-MM-DD" autocomplete="off"></div>
            <div class="col-md-4 form-group"><label>Unit Cost *</label><input class="form-control" name="unit_cost" type="number" min="0" step="0.0001" value="{{ old('unit_cost', $asset->unit_cost ?? 0) }}" required></div>
            <div class="col-md-4 form-group"><label>Image</label><input class="form-control" type="file" name="image" accept="image/*">@if($asset->image)<a href="{{ route('assets.image', $asset) }}" target="_blank" rel="noopener">Current image</a>@endif</div>
            <div class="col-md-4 form-group"><label>Can be allocated?</label><select class="form-control" name="is_allocatable"><option value="1" @selected(old('is_allocatable', $asset->is_allocatable ?? 1) == 1)>Yes</option><option value="0" @selected(old('is_allocatable', $asset->is_allocatable ?? 1) == 0)>No</option></select></div>
            <div class="col-md-12 form-group"><label>Description</label><textarea class="form-control" name="description">{{ old('description', $asset->description) }}</textarea></div>
        </div>
        <h5>Warranties</h5>
        <div id="warranty-rows">
            @foreach($warrantyRows as $index => $warranty)
                <div class="row warranty-row">
                    <div class="col-md-3 form-group"><label>Start Date</label><input class="form-control asset-date" name="warranties[{{ $index }}][starts_on]" value="{{ $warranty['starts_on'] instanceof \Carbon\CarbonInterface ? $warranty['starts_on']->format('Y-m-d') : substr((string) ($warranty['starts_on'] ?? ''), 0, 10) }}" placeholder="YYYY-MM-DD" autocomplete="off" required></div>
                    <div class="col-md-2 form-group"><label>Months</label><input class="form-control" type="number" min="1" name="warranties[{{ $index }}][months]" value="{{ $warranty['months'] ?? '' }}" required></div>
                    <div class="col-md-2 form-group"><label>Additional Cost</label><input class="form-control" type="number" min="0" step="0.0001" name="warranties[{{ $index }}][additional_cost]" value="{{ $warranty['additional_cost'] ?? 0 }}"></div>
                    <div class="col-md-4 form-group"><label>Notes</label><input class="form-control" name="warranties[{{ $index }}][notes]" value="{{ $warranty['notes'] ?? '' }}"></div>
                    <div class="col-md-1 form-group"><label>&nbsp;</label><button class="btn btn-outline-danger remove-warranty" type="button">Remove</button></div>
                </div>
            @endforeach
        </div>
        <button class="btn btn-outline-primary" type="button" id="add-warranty">Add Warranty</button>
        </div><div class="card-footer text-right"><button class="btn btn-primary" type="submit">Save Asset</button></div></div>
    </form>
</div></section>
@endsection

@push('scripts')
<script>
$(function () {
    function initDates() { $('.asset-date').datepicker({format: 'yyyy-mm-dd', autoclose: true, todayHighlight: true}); }
    initDates();
    let warrantyIndex = {{ $nextWarrantyIndex }};
    $('#add-warranty').on('click', function () {
        const i = warrantyIndex++;
        $('#warranty-rows').append(`<div class="row warranty-row">
            <div class="col-md-3 form-group"><label>Start Date</label><input class="form-control asset-date" name="warranties[${i}][starts_on]" placeholder="YYYY-MM-DD" autocomplete="off" required></div>
            <div class="col-md-2 form-group"><label>Months</label><input class="form-control" type="number" min="1" name="warranties[${i}][months]" required></div>
            <div class="col-md-2 form-group"><label>Additional Cost</label><input class="form-control" type="number" min="0" step="0.0001" name="warranties[${i}][additional_cost]" value="0"></div>
            <div class="col-md-4 form-group"><label>Notes</label><input class="form-control" name="warranties[${i}][notes]"></div>
            <div class="col-md-1 form-group"><label>&nbsp;</label><button class="btn btn-outline-danger remove-warranty" type="button">Remove</button></div>
        </div>`);
        initDates();
    });
    $('#warranty-rows').on('click', '.remove-warranty', function () { $(this).closest('.warranty-row').remove(); });
});
</script>
@endpush
