@extends('backend.layout.main')
@section('content')
<section class="forms">
    <div class="container-fluid">
        <div class="row">
            <div class="col-md-12">
                <div class="card">
                    <div class="card-header d-flex align-items-center">
                        <h4>{{ __('Update Damage Stock') }}</h4>
                    </div>
                    <div class="card-body">
                        <p class="italic"><small>{{ __('db.The field labels marked with are required input fields') }}.</small></p>
                        <form action="{{ route('damage-stock.update', $lims_damage_data->id) }}" method="POST" enctype="multipart/form-data" id="damage-form">
                            @csrf
                            @method('PUT')
                            <div class="row">
                                <div class="col-md-12">
                                    <div class="row">
                                        <div class="col-md-4">
                                            <div class="form-group">
                                                <label>{{ __('db.reference') }}</label>
                                                <p><strong>{{ $lims_damage_data->reference_no }}</strong></p>
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="form-group">
                                                <label>{{ __('db.Warehouse') }} *</label>
                                                <select required id="warehouse_id" name="warehouse_id"
                                                        class="selectpicker form-control"
                                                        data-live-search="true"
                                                        title="Select warehouse...">
                                                    @foreach($lims_warehouse_list as $warehouse)
                                                        <option value="{{ $warehouse->id }}">{{ $warehouse->name }}</option>
                                                    @endforeach
                                                </select>
                                                <input type="hidden" name="warehouse_id_hidden" value="{{ $lims_damage_data->warehouse_id }}">
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="form-group">
                                                <label>{{ __('db.date') }} *</label>
                                                <input type="text" name="damaged_at" class="form-control date"
                                                    value="{{ date(config('date_format'), strtotime($lims_damage_data->damaged_at)) }}"
                                                    required />
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="form-group">
                                                <label>{{ __('db.Attach Document') }}</label>
                                                <input type="file" name="document" class="form-control">
                                            </div>
                                        </div>
                                    </div>
                                    <div class="row mt-3">
                                        <div class="col-md-12">
                                            <label>{{ __('db.Select Product') }}</label>
                                            <div class="search-box input-group">
                                                <button type="button" class="btn btn-secondary btn-lg">
                                                    <i class="ti ti-barcode"></i>
                                                </button>
                                                <input type="text" name="product_code_name"
                                                    id="lims_productcodeSearch"
                                                    placeholder="{{ __('db.Please type product code and select') }}"
                                                    class="form-control" />
                                            </div>
                                        </div>
                                    </div>
                                    <div class="row mt-5">
                                        <div class="col-md-12">
                                            <h5>{{ __('db.Order Table') }} *</h5>
                                            <div class="table-responsive mt-3">
                                                <table id="myTable" class="table table-hover order-list">
                                                    <thead>
                                                        <tr>
                                                            <th>{{ __('db.name') }}</th>
                                                            <th>{{ __('db.Code') }}</th>
                                                            <th>{{ __('db.Unit Cost') }}</th>
                                                            <th>{{ __('db.Available Quantity') }}</th>
                                                            <th>{{ __('db.Damage Quantity') }}</th>
                                                            <th>{{ __('db.Adjust Quantity') }}</th>
                                                            {{-- action column removed --}}
                                                            <th><i class="ti ti-trash"></i></th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        @foreach($lims_product_damage_data as $product_damage_data)
                                                        <tr>
                                                            <?php
                                                                $product = DB::table('products')->find($product_damage_data->product_id);
                                                                if ($product_damage_data->variant_id) {
                                                                    $product_variant = \App\Models\ProductVariant::select('id', 'item_code')
                                                                        ->FindExactProduct($product_damage_data->product_id, $product_damage_data->variant_id)
                                                                        ->first();
                                                                    $product->code   = $product_variant->item_code;
                                                                    $product_variant_id = $product_damage_data->variant_id;
                                                                } else {
                                                                    $product_variant_id = null;
                                                                }
                                                                $available_query = \App\Models\Product_Warehouse::select('qty')->where([
                                                                    'product_id'   => $product_damage_data->product_id,
                                                                    'warehouse_id' => $lims_damage_data->warehouse_id,
                                                                ]);
                                                                $product_damage_data->variant_id
                                                                    ? $available_query->where('variant_id', $product_damage_data->variant_id)
                                                                    : $available_query->whereNull('variant_id');
                                                                $product_damage_data->product_batch_id
                                                                    ? $available_query->where('product_batch_id', $product_damage_data->product_batch_id)
                                                                    : $available_query->whereNull('product_batch_id');
                                                                $available_quantity = $available_query->first();
                                                            ?>
                                                            <td>{{ $product->name }}
                                                                @if($product_damage_data->product_batch_id)
                                                                    <br><small>{{ __('db.Batch No') }}: {{ optional(\App\Models\ProductBatch::find($product_damage_data->product_batch_id))->batch_no }}</small>
                                                                @endif
                                                                @if($product_damage_data->imei_number)
                                                                    <br><small>{{ __('db.IMEI or Serial Numbers') }}: {{ $product_damage_data->imei_number }}</small>
                                                                @endif
                                                            </td>
                                                            <td>{{ $product->code }}</td>
                                                            <td>{{ $product_damage_data->unit_cost }}
                                                                <input type="hidden" name="unit_cost[]" value="{{ $product_damage_data->unit_cost }}" />
                                                            </td>
                                                            <td>{{ (float) ($available_quantity->qty ?? 0) + (float) $product_damage_data->qty }}</td>
                                                            <td>{{ $product_damage_data->qty }}</td>
                                                            <td>
                                                                <input type="number" class="form-control qty"
                                                                    name="qty[]" value="{{ $product_damage_data->qty }}" min="1"
                                                                    max="{{ (float) ($available_quantity->qty ?? 0) + (float) $product_damage_data->qty }}"
                                                                    @if($product_damage_data->imei_number) readonly @endif required step="any" />
                                                            </td>
                                                            {{-- action column removed --}}
                                                            <td>
                                                                <button type="button" class="ibtnDel btn btn-md btn-danger">
                                                                    {{ __('db.delete') }}
                                                                </button>
                                                                <input type="hidden" name="product_code[]" class="product-code" value="{{ $product->code }}" />
                                                                <input type="hidden" class="product-id" name="product_id[]" value="{{ $product->id }}" />
                                                                <input type="hidden" name="product_variant_id[]" value="{{ $product_variant_id }}" />
                                                                <input type="hidden" name="product_batch_id[]" value="{{ $product_damage_data->product_batch_id }}" />
                                                                <input type="hidden" name="imei_number[]" value="{{ $product_damage_data->imei_number }}" />
                                                            </td>
                                                        </tr>
                                                        @endforeach
                                                    </tbody>
                                                    <tfoot class="tfoot active">
                                                        <th colspan="5">{{ __('db.Total') }}</th>
                                                        <th id="total-qty" colspan="1">0</th>
                                                        <th><i class="ti ti-trash"></i></th>
                                                    </tfoot>
                                                </table>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="row">
                                        <div class="col-md-2">
                                            <div class="form-group">
                                                <input type="hidden" name="total_qty" />
                                                <input type="hidden" name="item" />
                                            </div>
                                        </div>
                                    </div>
                                    <div class="row">
                                        <div class="col-md-12">
                                            <div class="form-group">
                                                <label>{{ __('db.note') }}</label>
                                                <textarea rows="5" class="form-control" name="note">{{ $lims_damage_data->note }}</textarea>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <input type="submit" value="{{ __('db.submit') }}"
                                            class="btn btn-primary" id="submit-button">
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

@endsection

@push('scripts')
<script type="text/javascript">
    $("ul#product").siblings('a').attr('aria-expanded', 'true');
    $("ul#product").addClass("show");

    var lims_product_array = [];
    var product_code = [];
    var product_name = [];
    var product_qty  = [];
    var unit_cost    = [];
    var productChoices = [];

    var exist_code = [];
    var exist_qty  = [];

    var rownumber = $('table.order-list tbody tr:last').index();

    for (rowindex = 0; rowindex <= rownumber; rowindex++) {
        exist_code.push($('table.order-list tbody tr:nth-child(' + (rowindex + 1) + ')').find('td:nth-child(2)').text());
        var quantity = parseFloat($('table.order-list tbody tr:nth-child(' + (rowindex + 1) + ')').find('.qty').val());
        exist_qty.push(quantity);
    }

    $('.selectpicker').selectpicker({ style: 'btn-link' });

    $('select[name="warehouse_id"]').val($('input[name="warehouse_id_hidden"]').val());
    $('.selectpicker').selectpicker('refresh');
    calculateTotal();

    var id = $('#warehouse_id').val();
    $.get('../getproduct/' + id, function (data) {
        lims_product_array = [];
        productChoices = data.products || [];
        product_code = data[0];
        product_name = data[1];
        product_qty  = data[2];
        unit_cost    = data[3];
        $.each(productChoices, function (index, product) {
            lims_product_array.push({ label: product.label, value: product.label, product: product });
        });
    });

    var lims_productcodeSearch = $('#lims_productcodeSearch');

    lims_productcodeSearch.autocomplete({
        source: function (request, response) {
            var matcher = new RegExp(".?" + $.ui.autocomplete.escapeRegex(request.term), "i");
            response($.grep(lims_product_array, function (item) {
                return matcher.test(item.label);
            }));
        },
        select: function (event, ui) {
            addProduct(ui.item.product);
            return false;
        }
    });

    $('select[name="warehouse_id"]').on('change', function () {
        var id = $('#warehouse_id').val();
        $.get('../getproduct/' + id, function (data) {
            lims_product_array = [];
            productChoices = data.products || [];
            product_code = data[0];
            product_name = data[1];
            product_qty  = data[2];
            unit_cost    = data[3];
            $.each(productChoices, function (index, product) {
                lims_product_array.push({ label: product.label, value: product.label, product: product });
            });
        });
    });

    $("#myTable").on('input', '.qty', function () {
        rowindex = $(this).closest('tr').index();
        checkQuantity($(this).val(), true);
    });

    $("table.order-list tbody").on("click", ".ibtnDel", function (event) {
        rowindex = $(this).closest('tr').index();
        $(this).closest("tr").remove();
        calculateTotal();
    });

    $(window).keydown(function (e) {
        if (e.which == 13) {
            var $targ = $(e.target);
            if (!$targ.is("textarea") && !$targ.is(":button,:submit")) {
                var focusNext = false;
                $(this).find(":input:visible:not([disabled],[readonly]), a").each(function () {
                    if (this === e.target) {
                        focusNext = true;
                    } else if (focusNext) {
                        $(this).focus();
                        return false;
                    }
                });
                return false;
            }
        }
    });

    $('#damage-form').on('submit', function (e) {
        var rownumber = $('table.order-list tbody tr:last').index();
        if (rownumber < 0) {
            SaleProToast.show("Please insert product to order table!");
            e.preventDefault();
        }
    });

    function addProduct(product) {
        var identityKey = [product.product_id, product.variant_id || '', product.product_batch_id || '', product.imei_number || ''].join(':');
        var duplicate = false;
        $('table.order-list tbody tr').each(function () {
            var rowKey = [
                $(this).find('input[name="product_id[]"]').val(),
                $(this).find('input[name="product_variant_id[]"]').val(),
                $(this).find('input[name="product_batch_id[]"]').val(),
                $(this).find('input[name="imei_number[]"]').val()
            ].join(':');
            if (rowKey === identityKey) duplicate = true;
        });
        if (duplicate) {
            SaleProToast.show(product.is_imei ? 'This IMEI/serial number is already selected.' : 'This inventory item is already selected.');
            return;
        }

        var identity = product.imei_number
            ? '<br><small>IMEI/Serial: ' + $('<div>').text(product.imei_number).html() + '</small>'
            : (product.batch_no ? '<br><small>Batch: ' + $('<div>').text(product.batch_no).html() + '</small>' : '');
        var readonly = product.is_imei ? ' readonly' : '';
        var newRow = $("<tr>");
        var cols = '';
        cols += '<td>' + $('<div>').text(product.name).html() + identity + '</td>';
        cols += '<td>' + $('<div>').text(product.code).html() + '</td>';
        cols += '<td>' + product.unit_cost + '<input type="hidden" name="unit_cost[]" value="' + product.unit_cost + '" /></td>';
        cols += '<td>' + product.available_qty + '</td><td>0</td>';
        cols += '<td><input type="number" class="form-control qty" name="qty[]" value="1" min="1" max="' + product.available_qty + '" required step="any"' + readonly + '/></td>';
        cols += '<td><button type="button" class="ibtnDel btn btn-md btn-danger">{{ __("db.delete") }}</button></td>';
        cols += '<input type="hidden" class="product-code" name="product_code[]" value="' + product.code + '"/>';
        cols += '<input type="hidden" class="product-id" name="product_id[]" value="' + product.product_id + '"/>';
        cols += '<input type="hidden" name="product_variant_id[]" value="' + (product.variant_id || '') + '"/>';
        cols += '<input type="hidden" name="product_batch_id[]" value="' + (product.product_batch_id || '') + '"/>';
        cols += '<input type="hidden" name="imei_number[]" value="' + $('<div>').text(product.imei_number || '').html() + '"/>';
        newRow.append(cols);
        $("table.order-list tbody").append(newRow);
        $("input[name='product_code_name']").val('');
        rowindex = newRow.index();
        calculateTotal();
    }

    // checkQuantity (action removed — always check stock for damage)
    function checkQuantity(qty) {
        var row_product_code = $('table.order-list tbody tr:nth-child(' + (rowindex + 1) + ')').find('td:nth-child(2)').text();
        var pos = product_code.indexOf(row_product_code);

        var maxQty = parseFloat($('table.order-list tbody tr:nth-child(' + (rowindex + 1) + ') .qty').attr('max') || product_qty[pos]);
        if (qty > maxQty) {
            SaleProToast.show('Quantity exceeds stock quantity!');
            var row_qty = $('table.order-list tbody tr:nth-child(' + (rowindex + 1) + ')').find('.qty').val();
            row_qty = row_qty.substring(0, row_qty.length - 1);
            $('table.order-list tbody tr:nth-child(' + (rowindex + 1) + ')').find('.qty').val(row_qty);
        } else {
            $('table.order-list tbody tr:nth-child(' + (rowindex + 1) + ')').find('.qty').val(qty);
        }
        calculateTotal();
    }

    function calculateTotal() {
        var total_qty = 0;
        $(".qty").each(function () {
            if ($(this).val() == '') {
                total_qty += 0;
            } else {
                total_qty += parseFloat($(this).val());
            }
        });
        $("#total-qty").text(total_qty);
        $('input[name="total_qty"]').val(total_qty);
        $('input[name="item"]').val($('table.order-list tbody tr:last').index() + 1);
    }
</script>
@endpush
