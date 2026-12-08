@extends('backend.layout.main')
@push('css')
    @include('backend.layout.partials.datatable_css')
@endpush
 @section('content')

<x-validation-error fieldName="name" />
<x-validation-error fieldName="code" />
<x-validation-error fieldName="minor_unit_digits" />
<x-validation-error fieldName="minor_unit_singular" />
<x-validation-error fieldName="minor_unit_plural" />
<x-validation-error fieldName="exchange_rate" />
<x-validation-error fieldName="currency" />
<x-success-message key="message" />
<x-error-message key="not_permitted" />

<section>
    <div class="container-fluid">
        <button class="btn btn-info" data-toggle="modal" data-target="#createModal"><i class="ti ti-plus"></i> {{__('db.Add Currency')}} </button>&nbsp;
    </div>
    <div class="table-responsive">
        <table id="currency-table" class="table">
            <thead>
                <tr>
                    <th class="not-exported"></th>
                    <th>{{__('db.Currency Name')}}</th>
                    <th>{{__('db.Currency Code')}}</th>
                    <th>{{__('db.symbol')}}</th>
                    <th>{{__('db.Exchange Rate')}}</th>
                    <th class="not-exported">{{__('db.action')}}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($lims_currency_all as $key=>$currency_data)
                @php
                    $isDefaultCurrency = (int) $currency_data->id === (int) $defaultCurrencyId;
                @endphp
                <tr data-id="{{$currency_data->id}}">
                    <td>{{$key}}</td>
                    <td>{{ $currency_data->name }} @if($isDefaultCurrency)<span class="badge badge-success ml-1">{{ __('db.currency_default_badge') }}</span>@endif</td>
                    <td>{{ $currency_data->code }}</td>
                    <td>{{ $currency_data->symbol }}</td>
                    <td>{{ $currency_data->exchange_rate }}</td>
                    <td>
                        <div class="btn-group">
                            <button type="button" class="btn btn-default btn-sm dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">{{__('db.action')}}
                                <span class="caret"></span>
                                <span class="sr-only">Toggle Dropdown</span>
                            </button>
                            <ul class="dropdown-menu edit-options dropdown-menu-right dropdown-default" user="menu">
                                <li><button type="button" data-action="{{ route('currency.update', $currency_data->id) }}" data-name="{{$currency_data->name}}" data-code="{{$currency_data->code}}" data-symbol="{{$currency_data->symbol}}" data-exchange_rate="{{$currency_data->exchange_rate}}" data-minor-unit-digits="{{ $currency_data->minor_unit_digits ?? (strtoupper($currency_data->code) === 'OMR' ? 3 : 2) }}" data-minor-unit-singular="{{ $currency_data->minor_unit_singular }}" data-minor-unit-plural="{{ $currency_data->minor_unit_plural }}" data-is-default="{{ $isDefaultCurrency ? 1 : 0 }}" class="edit-btn btn btn-link" data-toggle="modal" data-target="#editModal"><i class="ti ti-edit"></i> {{__('db.edit')}}</button></li>
                                @if(!$isDefaultCurrency)
                                <form action="{{ route('currency.default', $currency_data->id) }}" method="POST">
                                    @csrf
                                    <li>
                                        <button type="submit" class="btn btn-link" data-confirm-type="warning" data-confirm-title="{{ __('db.currency_set_default') }}" data-confirm-btn="{{ __('db.currency_set_default') }}" data-confirm-message="{{ __('db.currency_set_default_confirm', ['name' => $currency_data->name]) }}"><i class="ti ti-star"></i> {{ __('db.currency_set_default') }}</button>
                                    </li>
                                </form>
                                <li class="divider"></li>
                                <form action="{{ route('currency.destroy', $currency_data->id) }}" method="POST">
                                    @csrf
                                    @method('DELETE')
                                    <li>
                                        <button type="submit" class="btn btn-link" data-confirm-message="Are you sure want to delete?"><i class="ti ti-trash"></i> {{__('db.delete')}}</button>
                                    </li>
                                </form>
                                @endif
                            </ul>
                        </div>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>

<div id="createModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalLabel" aria-hidden="true" class="modal fade text-left">
    <div role="document" class="modal-dialog">
        <div class="modal-content">
            <form action="{{ route('currency.store') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="modal-header">
                    <h5 id="exampleModalLabel" class="modal-title">{{ __('db.Add Currency') }}</h5>
                    <button type="button" data-dismiss="modal" aria-label="Close" class="close">
                        <span aria-hidden="true"><i class="ti ti-x"></i></span>
                    </button>
                </div>
                <div class="modal-body">
                    <p class="italic"><small>{{ __('db.The field labels marked with are required input fields') }}.</small></p>

                    <div class="form-group">
                        <label>{{ __('db.name') }} *</label>
                        <input type="text" name="name" required class="form-control" placeholder="{{ __('db.Type currency name') }}">
                    </div>

                    <div class="form-group">
                        <label>{{ __('db.Code') }} * <x-info title="USD, NGN, INR, PKR ..." type="info" /></label>
                        <input type="text" name="code" required class="form-control" placeholder="{{ __('db.Type currency code') }}">
                    </div>

                    <div class="form-group">
                        <label>{{ __('db.symbol') }} <x-info title="$, ₹, ₦, € ..." type="info" /></label>
                        <input type="text" name="symbol" class="form-control" placeholder="{{ __('db.symbol') }}">
                    </div>

                    <div class="form-group">
                        <label>Minor unit decimal places *</label>
                        <select name="minor_unit_digits" class="form-control minor-unit-digits" required>
                            <option value="0">0</option>
                            <option value="1">1</option>
                            <option value="2" selected>2</option>
                            <option value="3">3</option>
                            <option value="4">4</option>
                            <option value="5">5</option>
                            <option value="6">6</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Minor unit singular <x-info title="Optional. For example: cent, poisha, baisa. Leave both names blank to use the standard word." type="info" /></label>
                        <input type="text" name="minor_unit_singular" class="form-control" maxlength="50" placeholder="cent">
                    </div>

                    <div class="form-group">
                        <label>Minor unit plural <x-info title="Optional. For example: cents, poisha, baisas. Leave both names blank to use the standard word." type="info" /></label>
                        <input type="text" name="minor_unit_plural" class="form-control" maxlength="50" placeholder="cents">
                    </div>

                    <div class="form-group">
                        <label>
                            {{ __('db.Exchange Rate') }} *
                        </label>
                        <input type="number" name="exchange_rate" required class="form-control rate-input" id="add_exchange_rate" min="0.0000001" step="any" placeholder="{{ __('db.Type exchange rate') }}">
                        @if($defaultCurrency)
                            <small class="form-text text-muted">{{ __('db.currency_rate_help', ['code' => $defaultCurrency->code]) }}</small>
                        @endif
                    </div>

                    <div class="form-group">
                        <input type="submit" value="{{ __('db.submit') }}" class="btn btn-primary">
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>


<div id="editModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalLabel" aria-hidden="true" class="modal fade text-left">
    <div role="document" class="modal-dialog">
        <div class="modal-content">
            <form action="{{ route('currency.update', 1) }}" method="POST" enctype="multipart/form-data">
                @csrf
                @method('PUT')
                <div class="modal-header">
                    <h5 id="exampleModalLabel" class="modal-title">{{ __('db.Update Currency') }}</h5>
                    <button type="button" data-dismiss="modal" aria-label="Close" class="close">
                        <span aria-hidden="true"><i class="ti ti-x"></i></span>
                    </button>
                </div>
                <div class="modal-body">
                    <p class="italic"><small>{{ __('db.The field labels marked with are required input fields') }}.</small></p>

                    <div class="form-group">
                        <label>{{ __('db.name') }} *</label>
                        <input type="text" name="name" required class="form-control" placeholder="{{ __('db.Type currency name') }}">
                    </div>

                    <div class="form-group">
                        <label>{{ __('db.Code') }} *</label>
                        <input type="text" name="code" required class="form-control" placeholder="{{ __('db.Type currency code') }}">
                    </div>

                    <div class="form-group">
                        <label>{{ __('db.symbol') }} <x-info title="$, ₹, ₦, € ..." type="info" /></label>
                        <input type="text" name="symbol" class="form-control" placeholder="{{ __('db.symbol') }}">
                    </div>

                    <div class="form-group">
                        <label>Minor unit decimal places *</label>
                        <select name="minor_unit_digits" class="form-control minor-unit-digits" required>
                            <option value="0">0</option>
                            <option value="1">1</option>
                            <option value="2">2</option>
                            <option value="3">3</option>
                            <option value="4">4</option>
                            <option value="5">5</option>
                            <option value="6">6</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Minor unit singular <x-info title="Optional. For example: cent, poisha, baisa. Leave both names blank to use the standard word." type="info" /></label>
                        <input type="text" name="minor_unit_singular" class="form-control" maxlength="50" placeholder="cent">
                    </div>

                    <div class="form-group">
                        <label>Minor unit plural <x-info title="Optional. For example: cents, poisha, baisas. Leave both names blank to use the standard word." type="info" /></label>
                        <input type="text" name="minor_unit_plural" class="form-control" maxlength="50" placeholder="cents">
                    </div>

                    <div class="form-group">
                        <label>
                            {{ __('db.Exchange Rate') }} *
                        </label>
                        <input type="number" name="exchange_rate" required class="form-control rate-input" id="edit_exchange_rate" min="0.0000001" step="any" placeholder="{{ __('db.Type exchange rate') }}">
                        <small class="form-text text-muted d-none" id="edit_rate_locked">{{ __('db.currency_default_rate_locked') }}</small>
                        @if($defaultCurrency)
                            <small class="form-text text-muted" id="edit_rate_help">{{ __('db.currency_rate_help', ['code' => $defaultCurrency->code]) }}</small>
                        @endif
                    </div>

                    <div class="form-group">
                        <input type="submit" value="{{ __('db.submit') }}" class="btn btn-primary">
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>


@endsection

@push('scripts')
    @include('backend.layout.partials.datatable_js')
<script type="text/javascript">

    // Only the default currency has a rate of 1; its own rate is locked, so it never trips this check.
    var rateOneMessage = @json(__('db.currency_rate_one_reserved'));
    function checkRate(input) {
        var $input = $(input), $form = $input.closest('form');
        $form.find('.rate-one-alert').remove();
        var blocked = !$input.prop('readonly') && $input.val() !== '' && parseFloat($input.val()) === 1;
        if (blocked) {
            $('<div class="alert alert-danger mt-2 mb-0 rate-one-alert" role="alert"></div>').text(rateOneMessage).insertAfter($input);
        }
        $form.find(':input[type="submit"]').prop('disabled', blocked);
    }
    $('.rate-input').on('input', function() { checkRate(this); });

    $("ul#setting").siblings('a').attr('aria-expanded','true');
    $("ul#setting").addClass("show");
    $("ul#setting #currency-menu").addClass("active");

    // Minor unit names are optional, but go together: one filled in needs the other.
    function syncMinorUnitNames(form) {
        var $names = $(form).find('input[name="minor_unit_singular"], input[name="minor_unit_plural"]');
        var anyFilled = $names.filter(function() { return $.trim(this.value) !== ''; }).length > 0;
        $names.prop('required', anyFilled);
    }
    $(document).on('input', 'input[name="minor_unit_singular"], input[name="minor_unit_plural"]', function() {
        syncMinorUnitNames($(this).closest('form'));
    });

    $(document).ready(function() {
        $(document).on('click', '.edit-btn', function() {
            var isDefault = $(this).attr('data-is-default') === '1';
            $("#editModal form").attr('action', $(this).attr('data-action'));
            $("#editModal input[name='name']").val($(this).data('name'));
            $("#editModal input[name='code']").val($(this).data('code'));
            $("#editModal input[name='symbol']").val($(this).data('symbol'));
            $("#editModal input[name='exchange_rate']").val(isDefault ? 1 : $(this).data('exchange_rate')).prop('readonly', isDefault);
            $('#edit_rate_locked').toggleClass('d-none', !isDefault);
            $('#edit_rate_help').toggleClass('d-none', isDefault);
            $("#editModal select[name='minor_unit_digits']").val($(this).attr('data-minor-unit-digits'));
            $("#editModal input[name='minor_unit_singular']").val($(this).attr('data-minor-unit-singular'));
            $("#editModal input[name='minor_unit_plural']").val($(this).attr('data-minor-unit-plural'));
            syncMinorUnitNames($('#editModal form'));
            checkRate($("#editModal input[name='exchange_rate']"));
        });
    });

    $('#currency-table').DataTable( {
        "order": [],
        'language': {
            'lengthMenu': '_MENU_ {{__("db.records per page")}}',
             "info":      '<small>{{__("db.Showing")}} _START_ - _END_ (_TOTAL_)</small>',
            "search":  '{{__("db.Search")}}',
            'paginate': {
                    'previous': '<i class="ti ti-chevron-left"></i>',
                    'next': '<i class="ti ti-chevron-right"></i>'
            }
        },
        'columnDefs': [
            {
                "orderable": false,
                'targets': [0, 4]
            },
            {
                'render': function(data, type, row, meta){
                    if(type === 'display'){
                        data = '<div class="checkbox"><input type="checkbox" class="dt-checkboxes"><label></label></div>';
                    }

                   return data;
                },
                'checkboxes': {
                   'selectRow': true,
                   'selectAllRender': '<div class="checkbox"><input type="checkbox" class="dt-checkboxes"><label></label></div>'
                },
                'targets': [0]
            }
        ],
        'select': { style: 'multi',  selector: 'td:first-child'},
        'lengthMenu': [[10, 25, 50, -1], [10, 25, 50, "All"]],
        dom: '<"row"lfB>rtip',
        buttons: [
            {
                extend: 'pdf',
                text: '<i title="export to pdf" class="ti ti-file-type-pdf"></i>',
                exportOptions: {
                    columns: ':visible:Not(.not-exported)',
                    rows: ':visible',
                    stripHtml: false
                },
                customize: function(doc) {
                    for (var i = 1; i < doc.content[1].table.body.length; i++) {
                        if (doc.content[1].table.body[i][0].text.indexOf('<img src=') !== -1) {
                            var imagehtml = doc.content[1].table.body[i][0].text;
                            var regex = /<img.*?src=['"](.*?)['"]/;
                            var src = regex.exec(imagehtml)[1];
                            var tempImage = new Image();
                            tempImage.src = src;
                            var canvas = document.createElement("canvas");
                            canvas.width = tempImage.width;
                            canvas.height = tempImage.height;
                            var ctx = canvas.getContext("2d");
                            ctx.drawImage(tempImage, 0, 0);
                            var imagedata = canvas.toDataURL("image/png");
                            delete doc.content[1].table.body[i][0].text;
                            doc.content[1].table.body[i][0].image = imagedata;
                            doc.content[1].table.body[i][0].fit = [30, 30];
                        }
                    }
                },
            },
            {
                extend: 'excel',
                text: '<i title="export to excel" class="ti ti-file-type-xls"></i>',
                exportOptions: {
                    columns: ':visible:Not(.not-exported)',
                    rows: ':visible',
                    format: {
                        body: function ( data, row, column, node ) {
                            if (column === 0 && (data.indexOf('<img src=') !== -1)) {
                                var regex = /<img.*?src=['"](.*?)['"]/;
                                data = regex.exec(data)[1];
                            }
                            return data;
                        }
                    }
                },
            },
            {
                extend: 'csv',
                text: '<i title="export to csv" class="ti ti-file-type-csv"></i>',
                exportOptions: {
                    columns: ':visible:Not(.not-exported)',
                    rows: ':visible',
                    format: {
                        body: function ( data, row, column, node ) {
                            if (column === 0 && (data.indexOf('<img src=') !== -1)) {
                                var regex = /<img.*?src=['"](.*?)['"]/;
                                data = regex.exec(data)[1];
                            }
                            return data;
                        }
                    }
                },
            },
            {
                extend: 'print',
                text: '<i title="print" class="ti ti-printer"></i>',
                exportOptions: {
                    columns: ':visible:Not(.not-exported)',
                    rows: ':visible',
                    stripHtml: false
                },
            },
            {
                extend: 'colvis',
                text: '<i title="column visibility" class="ti ti-eye"></i>',
                columns: ':gt(0)'
            },
        ],
    } );

</script>
@endpush
