@extends('backend.layout.main')

@php
    $editing = isset($recurring) && $recurring !== null;
    $formItems = old('items', $editing ? $recurring->items->map(fn ($item) => $item->only('product_id', 'quantity', 'unit_price', 'discount'))->all() : [['product_id' => '', 'quantity' => 1, 'unit_price' => 0, 'discount' => 0]]);
    $firstBillingDate = $editing ? \Carbon\CarbonImmutable::parse($recurring->first_invoice_date ?: $recurring->start_date) : $businessToday;
    $savedInstallments = $editing ? $recurring->installmentRules->map(fn ($rule) => [
        'amount_type' => $rule->amount_type, 'amount_value' => $rule->amount_value,
        'due_date' => app(\App\Services\RecurringInstallmentService::class)->dueDate($firstBillingDate, $rule)->toDateString(),
    ])->all() : [];
    $installmentRows = old('installments', $savedInstallments ?: [
        ['amount_type' => 'percent', 'amount_value' => 50, 'due_date' => ''],
        ['amount_type' => 'percent', 'amount_value' => 50, 'due_date' => ''],
    ]);
@endphp

@section('content')
<section class="container-fluid">
    <div class="mb-3"><a href="{{ route('recurring.index') }}">Recurring Invoices</a> / <strong>{{ $editing ? 'Edit' : 'Create' }}</strong></div>
    <div class="card"><div class="card-header"><h4 class="mb-0">{{ $editing ? 'Edit future invoices' : 'New recurring invoice' }}</h4></div><div class="card-body">
        @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <form method="post" action="{{ $editing ? route('recurring.update', $recurring) : route('recurring.store') }}">
            @csrf @if($editing) @method('PUT') @endif
            <div class="row">
                <div class="col-md-4 form-group"><label>Customer *</label><select class="form-control selectpicker" data-live-search="true" name="customer_id" required>@foreach($customers as $customer)<option value="{{ $customer->id }}" @selected(old('customer_id', $recurring?->customer_id) == $customer->id)>{{ $customer->name }}</option>@endforeach</select></div>
                <div class="col-md-4 form-group"><label>Warehouse *</label><select class="form-control" name="warehouse_id" required>@foreach($warehouses as $warehouse)<option value="{{ $warehouse->id }}" @selected(old('warehouse_id', $recurring?->warehouse_id) == $warehouse->id)>{{ $warehouse->name }}</option>@endforeach</select></div>
                <div class="col-md-4 form-group"><label>Biller *</label><select class="form-control" name="biller_id" required>@foreach($billers as $biller)<option value="{{ $biller->id }}" @selected(old('biller_id', $recurring?->biller_id) == $biller->id)>{{ $biller->name }}</option>@endforeach</select></div>
                <div class="col-md-8 form-group"><label>Description *</label><input class="form-control" name="description" value="{{ old('description', $recurring?->description) }}" maxlength="191" required></div>
                <div class="col-md-2 form-group"><label>Currency *</label><select class="form-control" name="currency_id" required>@foreach($currencies as $currency)<option value="{{ $currency->id }}" @selected(old('currency_id', $recurring?->currency_id) == $currency->id)>{{ $currency->code }}</option>@endforeach</select></div>
                <div class="col-md-2 form-group"><label>Rate policy *</label><select class="form-control" name="exchange_rate_mode"><option value="fixed" @selected(old('exchange_rate_mode', $recurring?->exchange_rate_mode ?? 'fixed') === 'fixed')>Fixed</option><option value="current" @selected(old('exchange_rate_mode', $recurring?->exchange_rate_mode) === 'current')>Current at invoice</option></select></div>
                <div class="col-md-2 form-group"><label>Fixed exchange rate</label><input class="form-control" type="number" step="0.00000001" min="0.00000001" name="exchange_rate" value="{{ old('exchange_rate', $recurring?->exchange_rate ?? 1) }}"><small class="text-muted">Each invoice stores its actual rate.</small></div>
            </div>
            <h5 class="mt-3">Service items</h5><p class="text-muted">Only active, non-stock service products are eligible. Prices and discounts are fixed for future invoices; product tax settings are checked at generation.</p>
            <div class="table-responsive"><table class="table" id="recurring-items"><thead><tr><th>Service</th><th>Quantity</th><th>Unit price</th><th>Line discount</th><th></th></tr></thead><tbody>
                @foreach($formItems as $index => $item)<tr>
                    <td><select class="form-control" name="items[{{ $index }}][product_id]" required><option value="">Select service</option>@foreach($products as $product)<option value="{{ $product->id }}" data-price="{{ $product->price }}" @selected(($item['product_id'] ?? '') == $product->id)>{{ $product->name }} ({{ $product->code }})</option>@endforeach</select></td>
                    <td><input class="form-control" type="number" step="0.0001" min="0.0001" name="items[{{ $index }}][quantity]" value="{{ $item['quantity'] ?? 1 }}" required></td>
                    <td><input class="form-control" type="number" step="0.0001" min="0" name="items[{{ $index }}][unit_price]" value="{{ $item['unit_price'] ?? 0 }}" required></td>
                    <td><input class="form-control" type="number" step="0.0001" min="0" name="items[{{ $index }}][discount]" value="{{ $item['discount'] ?? 0 }}" required></td>
                    <td><button type="button" class="btn btn-sm btn-outline-danger remove-item">Remove</button></td>
                </tr>@endforeach
            </tbody></table></div><button type="button" class="btn btn-outline-secondary btn-sm" id="add-item">Add service</button>
            <h5 class="mt-4">Schedule</h5>
            @if($editing && $recurring->generated_count > 0)<div class="alert alert-info">The cadence is fixed after the first invoice. Item prices and future billing details can still be edited. Generated invoices stay unchanged.</div>@endif
            <div class="row">
                <div class="col-md-3 form-group"><label>Start date *</label><input class="form-control recurring-date" type="text" name="start_date" placeholder="YYYY-MM-DD" autocomplete="off" value="{{ old('start_date', $recurring?->start_date?->format('Y-m-d') ?? $businessToday->toDateString()) }}" required><small class="text-muted">{{ $businessTimezone }} business date</small></div>
                <div class="col-md-3 form-group"><label>First invoice date</label><input class="form-control recurring-date" type="text" name="first_invoice_date" placeholder="YYYY-MM-DD" autocomplete="off" value="{{ old('first_invoice_date', $recurring?->first_invoice_date?->format('Y-m-d')) }}"><small class="text-muted">Blank uses start date.</small></div>
                <div class="col-md-3 form-group"><label>Frequency *</label><select class="form-control" name="frequency" required>@foreach(['daily'=>'Daily','weekly'=>'Weekly','monthly'=>'Monthly','quarterly'=>'Quarterly','semiannual'=>'Every six months','yearly'=>'Yearly','custom'=>'Custom months'] as $key => $label)<option value="{{ $key }}" @selected(old('frequency', $recurring?->frequency ?? 'monthly') === $key)>{{ $label }}</option>@endforeach</select></div>
                <div class="col-md-2 form-group"><label>Every N periods *</label><input class="form-control" type="number" min="1" max="120" name="interval_count" value="{{ old('interval_count', $recurring?->interval_count ?? 1) }}" required></div>
                <div class="col-md-2 form-group"><label>Due after days *</label><input class="form-control" type="number" min="0" max="3650" name="due_days" value="{{ old('due_days', $recurring?->due_days ?? 0) }}" required><small class="text-muted">Used when installments are off.</small></div>
                <div class="col-md-2 form-group"><label>End date</label><input class="form-control recurring-date" type="text" name="end_date" placeholder="YYYY-MM-DD" autocomplete="off" value="{{ old('end_date', $recurring?->end_date?->format('Y-m-d')) }}"></div>
                <div class="col-md-2 form-group"><label>Max invoices</label><input class="form-control" type="number" min="1" max="10000" name="max_occurrences" value="{{ old('max_occurrences', $recurring?->max_occurrences) }}"></div>
            </div>
            <details class="mb-3"><summary>Advanced billing settings</summary><div class="row mt-3">
                <div class="col-md-8 form-group"><label>Invoice notes and terms</label><textarea class="form-control" name="notes" rows="3">{{ old('notes', $recurring?->notes) }}</textarea></div>
                <div class="col-md-4 form-group"><label class="d-block">Generation</label><input type="hidden" name="automatic" value="0"><label><input type="checkbox" name="automatic" value="1" @checked(old('automatic', $recurring?->automatic ?? true))> Generate automatically via cron</label></div>
            </div>
            <div class="border-top pt-3 mt-2"><input type="hidden" name="installment_enabled" value="0"><label><input type="checkbox" name="installment_enabled" value="1" id="installment-enabled" @checked(old('installment_enabled', $editing && $recurring->installmentRules->isNotEmpty()))> Split each invoice into scheduled installments</label>
                <p class="text-muted mb-2">Enter dates for the first invoice. Future invoices repeat the same day offsets. Amounts or percentages must total the invoice amount. The invoice due date follows the last installment.</p>
                <div id="installment-fields" class="table-responsive"><table class="table table-sm" id="recurring-installments"><thead><tr><th>Due date</th><th>Type</th><th>Value</th><th></th></tr></thead><tbody>
                    @foreach($installmentRows as $index => $row)<tr><td><input class="form-control recurring-date" type="text" name="installments[{{ $index }}][due_date]" placeholder="YYYY-MM-DD" autocomplete="off" value="{{ $row['due_date'] ?? '' }}"></td><td><select class="form-control" name="installments[{{ $index }}][amount_type]"><option value="percent" @selected(($row['amount_type'] ?? '') === 'percent')>Percent</option><option value="amount" @selected(($row['amount_type'] ?? '') === 'amount')>Amount</option></select></td><td><input class="form-control" type="number" step="0.0001" min="0.0001" name="installments[{{ $index }}][amount_value]" value="{{ $row['amount_value'] ?? '' }}"></td><td><button type="button" class="btn btn-sm btn-outline-danger remove-installment">Remove</button></td></tr>@endforeach
                </tbody></table><button type="button" class="btn btn-outline-secondary btn-sm" id="add-installment">Add installment</button></div>
            </div></details>
            <div class="d-flex justify-content-end"><a class="btn btn-light mr-2" href="{{ $editing ? route('recurring.show', $recurring) : route('recurring.index') }}">Cancel</a>@if(!$editing)<button class="btn btn-outline-primary mr-2" type="submit" name="status" value="draft">Save draft</button><button class="btn btn-primary" type="submit" name="status" value="active">Save and activate</button>@else<button class="btn btn-primary" type="submit">Save future settings</button>@endif</div>
        </form>
    </div></div>
</section>
@endsection

@push('scripts')
<script>
$(function () {
    $('.recurring-date').datepicker({format: 'yyyy-mm-dd', autoclose: true, todayHighlight: true});
    function toggleInstallments() { $('#installment-fields').toggle($('#installment-enabled').is(':checked')); }
    $('#installment-enabled').on('change', toggleInstallments); toggleInstallments();
    $('#recurring-installments').on('click', '.remove-installment', function () {
        if ($('#recurring-installments tbody tr').length > 2) $(this).closest('tr').remove();
    });
    $('#add-installment').on('click', function () {
        if ($('#recurring-installments tbody tr').length >= 24) return;
        var row = $('#recurring-installments tbody tr:first').clone();
        var index = Date.now();
        row.find('[name]').each(function () { this.name = this.name.replace(/installments\[[^\]]+\]/, 'installments[' + index + ']'); });
        row.find('.recurring-date').datepicker('destroy');
        row.find('input').val(''); row.find('select').val('percent');
        $('#recurring-installments tbody').append(row);
        row.find('.recurring-date').datepicker({format: 'yyyy-mm-dd', autoclose: true, todayHighlight: true});
    });
    $('#recurring-items').on('change', 'select', function () {
        var price = $(this).find(':selected').data('price');
        if (price !== undefined) $(this).closest('tr').find('input[name$="[unit_price]"]').val(price);
    });
    $('#recurring-items').on('click', '.remove-item', function () {
        if ($('#recurring-items tbody tr').length > 1) $(this).closest('tr').remove();
    });
    $('#add-item').on('click', function () {
        if ($('#recurring-items tbody tr').length >= 20) return;
        var row = $('#recurring-items tbody tr:first').clone();
        var index = Date.now();
        row.find('[name]').each(function () { this.name = this.name.replace(/items\[[^\]]+\]/, 'items[' + index + ']'); });
        row.find('select').val(''); row.find('input').val('0'); row.find('input[name$="[quantity]"]').val('1');
        $('#recurring-items tbody').append(row);
    });
});
</script>
@endpush
