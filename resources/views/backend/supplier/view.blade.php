@extends('backend.layout.main')
@push('css')
<link rel="stylesheet" href="{{ global_asset('css/partner-overview.css') }}">
    @include('backend.layout.partials.datatable_css')
@endpush


@section('content')
@php
    $partnerLabels = \App\Support\PartnerTranslationLabels::all();
    $pt = static fn (string $key): string => (string) ($partnerLabels[$key] ?? $key);
    $tr = fn ($key, $fallback) => __($key) === $key ? $fallback : __($key);
@endphp
<div class="container-fluid partner-page">

    <x-success-message key="message" />
    <x-error-message key="not_permitted" />
    @if($errors->any())
        <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
    @endif

    <a class="partner-back" href="{{ route('supplier.index') }}">{{ $pt('back') }}</a>
    <div class="card mt-2" id="supplier-info">
        <div class="card-header d-flex justify-content-between align-items-start">
            <!-- Left side: Name, Company, Phone -->
            <div>
                <span><h4 class="mb-1">{{ $lims_supplier_data->name ?? '-' }}</h4>{{ __('db.Supplier') }}</span>
                <p class="mb-0"><strong>{{ $tr('db.Company', 'Company') }}:</strong> {{ $lims_supplier_data->company_name ?? '-' }}</p>
                <p class="mb-0"><strong>{{ $tr('db.Phone Number', 'Phone') }}:</strong> <bdi dir="ltr">{{ $lims_supplier_data->phone_number ?? '-' }}</bdi></p>
            </div>

            <!-- Right side: Address, city & country -->
            <div class="text-end">
                <p class="mb-0">
                    <strong>{{ $tr('db.Address', 'Address') }}:</strong> {{ $lims_supplier_data->address ?? '-' }}<br>
                    <strong>{{ $tr('db.City', 'City') }}:</strong> {{ $lims_supplier_data->city ?? '-' }}<br>
                    <strong>{{ $tr('db.Country', 'Country') }}:</strong> {{ $lims_supplier_data->country ?? '-' }}
                </p>
            </div>
        </div>
    </div>

    @include('backend.partners.overview')

    <ul class="nav nav-tabs" id="lpp-tabs" role="tablist">
        <li class="nav-item">
            <a class="nav-link active" href="#ledger-latest" role="tab" data-toggle="tab">
                {{ $pt('ledger') }}
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="#purchase-latest" role="tab" data-toggle="tab">
                {{ __('db.Purchase') }}
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="#payment-latest" role="tab" data-toggle="tab">
                {{ __('db.Payment') }}
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="#purchase-return-latest" role="tab" data-toggle="tab">
                {{ $tr('db.Purchase Return', 'Purchase Return') }}
            </a>
        </li>
    </ul>

    @include('backend.partners.filters')

    <div class="tab-content mb-5">
        <div role="tabpanel" class="tab-pane fade show active" id="ledger-latest">
            <div class="table-responsive">
                <table id="recent-ledger" class="table w-100">
                    <thead>
                        <tr>
                            <th>{{ __('db.date') }}</th>
                            <th>{{ $tr('db.Type', 'Type') }}</th>
                            <th>{{ __('db.reference') }}</th>
                            <th>{{ $tr('db.Debit', 'Debit') }}</th>
                            <th>{{ $tr('db.Credit', 'Credit') }}</th>
                            <th>{{ $tr('db.Balance', 'Balance') }}</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
        <div role="tabpanel" class="tab-pane fade" id="purchase-latest">
            <div class="table-responsive">
                <table id="recent-purchase" class="table w-100">
                    <thead>
                        <tr>
                            <th>{{ __('db.date') }}</th>
                            <th>{{ __('db.reference') }}</th>
                            <th>{{ __('db.Warehouse') }}</th>
                            <th>{{ __('db.Purchase Status') }}</th>
                            <th>{{ __('db.Payment Status') }}</th>
                            <th>{{ __('db.grand total') }}</th>
                            <th>{{ __('db.Paid Amount') }}</th>
                            <th>{{ __('db.Due') }}</th>
                            <th class="not-exported">{{ __('db.action') }}</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>

        <div role="tabpanel" class="tab-pane fade" id="payment-latest">
            <div class="table-responsive">
                <table id="recent-payment" class="table w-100">
                    <thead>
                        <tr>
                            <th>{{ __('db.date') }}</th>
                            <th>{{ __('db.reference') }}</th>
                            <th>{{ __('db.Amount') }}</th>
                            <th>{{ __('db.Payment Method') }}</th>
                            <th>{{ __('db.payment_at') }}</th>
                            <th>{{ $pt('source') }}</th>
                            <th class="not-exported">{{ __('db.action') }}</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
        <div role="tabpanel" class="tab-pane fade" id="purchase-return-latest">
            <div class="table-responsive">
                <table id="recent-purchase-return" class="table w-100">
                    <thead>
                        <tr>
                            <th>{{ __('db.date') }}</th>
                            <th>{{ __('db.reference') }}</th>
                            <th>{{ $tr('db.Purchase Reference', 'Purchase Reference') }}</th>
                            <th>{{ __('db.Warehouse') }}</th>
                            <th>{{ $tr('db.Items', 'Items') }}</th>
                            <th>{{ $tr('db.Quantity', 'Quantity') }}</th>
                            <th>{{ __('db.grand total') }}</th>
                            <th>{{ $tr('db.Return Note', 'Return Note') }}</th>
                            <th>{{ $tr('db.Staff Note', 'Staff Note') }}</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>

    <div id="purchase-details" class="modal fade text-left" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="container mt-3 pb-2 border-bottom">
                    <div class="row">
                        <div class="col-md-6 d-print-none">
                            <button id="print-btn" type="button" class="btn btn-default btn-sm">
                                <i class="ti ti-printer"></i> {{__('db.print')}}
                            </button>
                        </div>
                        <div class="col-md-6 d-print-none">
                            <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                        <div class="col-md-12 text-center">
                            <h3 class="modal-title">{{gen_setting()->site_title}}</h3>
                            <i style="font-size: 15px;">{{__('db.Purchase Details')}}</i>
                        </div>
                    </div>
                </div>

                <div id="purchase-content" class="modal-body"></div>

                <table class="table table-bordered product-purchase-list">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>{{__('db.Product')}}</th>
                            <th>{{__('db.Batch No')}}</th>
                            <th>Qty</th>
                            <th>{{__('db.Returned')}}</th>
                            <th>{{__('db.Unit Cost')}}</th>
                            <th>{{__('db.Tax')}}</th>
                            <th>{{__('db.Discount')}}</th>
                            <th>{{__('db.Subtotal')}}</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>

                <div id="purchase-footer" class="modal-body"></div>
            </div>
        </div>
    </div>
</div>

@include('backend.partners.opening_payment_modals')

@endsection

@push('scripts')
    @include('backend.layout.partials.datatable_js')
    @include('backend.partners.scripts')
<script>
    $(document).ready(function () {
        const exportTitles = {
            ledger: @json($tr('db.Supplier Ledger', 'Supplier Ledger')),
            purchases: @json($tr('db.Supplier Purchases', 'Supplier Purchases')),
            payments: @json($tr('db.Supplier Payments', 'Supplier Payments')),
            returns: @json($tr('db.Supplier Purchase Returns', 'Supplier Purchase Returns'))
        };

        // SUPPLIER LEDGER
        partnerTable('#recent-ledger', {
            ajax: "{{ route('suppliers.ledger', $lims_supplier_data->id) }}",
            printUrl: @json(route('suppliers.ledger.print', $lims_supplier_data->id)),
            columns: [
                { data: 'date' },
                { data: 'type' },
                { data: 'reference' },
                { data: 'debit' },
                { data: 'credit' },
                { data: 'balance' }
            ],
            order: [[0, 'desc']],
            responsive: true,
            dom: '<"row"lfB>rtip',
            buttons: [
                {
                    extend: "pdfHtml5",
                    text: '<i class="ti ti-file-type-pdf"></i>',
                    className: 'btn btn-sm btn-danger me-1',
                    title: exportTitles.ledger,
                    footer: true,
                    exportOptions: {
                        columns: ':visible:not(.not-exported)'
                    },
                    customize: function (doc) {
                        doc.defaultStyle.fontSize = 9;
                        doc.styles.tableHeader.fontSize = 10;
                        doc.content.splice(0, 1); // remove auto title if needed
                    }
                },
                {
                    extend: "csvHtml5",
                    text: '<i title="export to csv" class="ti ti-file-type-csv"></i>',
                    className: 'btn btn-sm btn-primary',
                    footer: true,
                    exportOptions: {
                        columns: ':visible:not(.not-exported)',
                        rows: ':visible'
                    }
                },
            ]
        });
        
        partnerTable('#recent-purchase', {
            ajax: "{{ route('purchase.supplier', $lims_supplier_data->id) }}",
            columns: [
                { data: 'date' },
                { data: 'reference' },
                { data: 'warehouse' },
                { data: 'purchase_status' },
                { data: 'payment_status' },
                { data: 'grand_total' },
                { data: 'paid_amount' },
                { data: 'payment_due' },
                {
                    data: 'id',
                    render: partnerActions,
                orderable: false,
                    searchable: false
                }
            ],
            order: [[0, 'desc']],
            autoWidth: false,
            responsive: true,
            dom: '<"row"lfB>rtip',
            buttons: [
                {
                    extend: "pdfHtml5",
                    text: '<i class="ti ti-file-type-pdf"></i>',
                    className: 'btn btn-sm btn-danger me-1',
                    title: exportTitles.purchases,
                    footer: true,
                    exportOptions: {
                        columns: ':visible:not(.not-exported)'
                    },
                    customize: function (doc) {
                        doc.defaultStyle.fontSize = 9;
                        doc.styles.tableHeader.fontSize = 10;
                        doc.content.splice(0, 1); // remove auto title if needed
                    }
                },
                {
                    extend: "csvHtml5",
                    text: '<i title="export to csv" class="ti ti-file-type-csv"></i>',
                    className: 'btn btn-sm btn-primary',
                    footer: true,
                    exportOptions: {
                        columns: ':visible:not(.not-exported)',
                        rows: ':visible'
                    }
                },
            ]
        });

        partnerTable('#recent-payment', {
            ajax: "{{ route('suppliers.payments', $lims_supplier_data->id) }}",
            columns: [
                { data: 'created_at' },
                { data: 'payment_reference' },
                { data: 'amount' },
                { data: 'paying_method' },
                { data: 'payment_at' },
                { data: 'source_reference', render: partnerSource('source_reference') },
                { data: 'id', render: partnerOpeningPaymentActions, orderable: false, searchable: false }
            ],
            order: [[0, 'desc']],
            autoWidth: false,
            responsive: true,
            dom: '<"row"lfB>rtip',
            buttons: [
                {
                    extend: "pdfHtml5",
                    text: '<i class="ti ti-file-type-pdf"></i>',
                    className: 'btn btn-sm btn-danger me-1',
                    title: exportTitles.payments,
                    footer: true,
                    exportOptions: {
                        columns: ':visible:not(.not-exported)'
                    },
                    customize: function (doc) {
                        doc.defaultStyle.fontSize = 9;
                        doc.styles.tableHeader.fontSize = 10;
                        doc.content.splice(0, 1); // remove auto title if needed
                    }
                },
                {
                    extend: "csvHtml5",
                    text: '<i title="export to csv" class="ti ti-file-type-csv"></i>',
                    className: 'btn btn-sm btn-primary',
                    footer: true,
                    exportOptions: {
                        columns: ':visible:not(.not-exported)',
                        rows: ':visible'
                    }
                },
            ]
        });

        partnerTable('#recent-purchase-return', {
            ajax: "{{ route('suppliers.returns', $lims_supplier_data->id) }}",
            columns: [
                { data: 'date' },
                { data: 'reference' },
                { data: 'purchase_reference', render: partnerSource('purchase_reference') },
                { data: 'warehouse' },
                { data: 'item' },
                { data: 'total_qty' },
                { data: 'grand_total' },
                { data: 'return_note' },
                { data: 'staff_note' }
            ],
            order: [[0, 'desc']],
            autoWidth: false,
            responsive: true,
            dom: '<"row"lfB>rtip',
            buttons: [
                {
                    extend: "pdfHtml5",
                    text: '<i class="ti ti-file-type-pdf"></i>',
                    className: 'btn btn-sm btn-danger me-1',
                    title: exportTitles.returns,
                    footer: true,
                    exportOptions: {
                        columns: ':visible:not(.not-exported)'
                    }
                },
                {
                    extend: "csvHtml5",
                    text: '<i title="export to csv" class="ti ti-file-type-csv"></i>',
                    className: 'btn btn-sm btn-primary',
                    footer: true,
                    exportOptions: {
                        columns: ':visible:not(.not-exported)',
                        rows: ':visible'
                    }
                }
            ]
        });

        $("#print-btn").on("click", function(){
            var divContents = document.getElementById("purchase-details").innerHTML;
            var a = window.open('');
            a.document.write('<html>');
            a.document.write('<body><style>body{font-family: sans-serif;line-height: 1.15;-webkit-text-size-adjust: 100%;}.d-print-none{display:none}.text-center{text-align:center}.row{width:100%;margin-right: -15px;margin-left: -15px;}.col-md-12{width:100%;display:block;padding: 5px 15px;}.col-md-6{width: 50%;float:left;padding: 5px 15px;}table{width:100%;margin-top:30px;}th{text-aligh:left;}td{padding:10px}table, th, td{border: 1px solid black; border-collapse: collapse;}</style><style>@media print {.modal-dialog { max-width: 1000px;} }</style>');
            a.document.write(divContents);
            a.document.write('</body></html>');
            a.document.close();
            setTimeout(function(){a.close();},10);
            a.print();
        });


        $(document).on("click", ".view-purchase", function(){
            var table = $('#recent-purchase').DataTable();
            var rowData = table.row($(this).closest('tr').hasClass('child') ? $(this).closest('tr').prev() : $(this).closest('tr')).data();
            purchaseDetails(rowData);
        });
    });

    function purchaseDetails(purchase) {
        const safe = value => $('<span>').text(value == null ? '' : String(value)).html().replace(/"/g, '&quot;').replace(/'/g, '&#39;');
        const documentName = purchase.document;
        purchase = Object.assign({}, purchase);
        ['date', 'reference', 'purchase_status', 'supplier_name', 'supplier_company', 'supplier_address', 'warehouse', 'note'].forEach(key => purchase[key] = safe(purchase[key]));
        var currencyText = safe(purchase.currency ? (purchase.currency.code || purchase.currency.name) : 'N/A');
        var noteText = purchase.note ?? '';

        var htmltext = `
            {{__("db.date")}}: ${purchase.date}<br>
            {{__("db.reference")}}: ${purchase.reference}<br>
            {{__("db.Purchase Status")}}: ${purchase.purchase_status}<br>
            {{__("db.Currency")}}: ${currencyText}<br>
        `;

        if (documentName && !/[\\/]/.test(documentName)) {
            htmltext += '{{__("db.Attach Document")}}: <a href="{{ asset('documents/purchase') }}/' + encodeURIComponent(documentName) + '" target="_blank" rel="noopener">{{ $pt('document') }}</a><br>';
        }

        htmltext += `
            <br>
            <div class="row">
                <div class="col-md-6">
                    {{__("db.From")}}:<br>
                    ${purchase.supplier_name}<br>
                    ${purchase.supplier_company}<br>
                    ${purchase.supplier_address}
                </div>
                <div class="col-md-6">
                    <div class="float-right">
                        {{__("db.To")}}:<br>
                        ${purchase.warehouse}
                    </div>
                </div>
            </div>
        `;

        // Clear previous table content
        var $table = $("table.product-purchase-list");
        $table.find("tbody").remove();

        // Fetch product purchase items
        $table.append($('<tbody>').append($('<tr>').append($('<td colspan="9">').text(@json($pt('loading'))))));
        $.get("{{url('purchases/product_purchase')}}/" + purchase.id, function(data) {
            $table.find('tbody').remove();
            var $newBody = $("<tbody>");

            if (data && data[0] && data[0].length > 0) {
                for (var i = 0; i < data[0].length; i++) {
                    var $newRow = $(`
                        <tr>
                            <td>${i + 1}</td>
                            <td>${safe(data[0][i])}</td> <!-- name + code -->
                            <td>${safe(data[7][i])}</td> <!-- batch_no -->
                            <td>${safe(data[1][i])} ${safe(data[2][i])}</td> <!-- qty + unit -->
                            <td>${safe(data[8][i])}</td> <!-- returned qty -->
                            <td>${safe(data[6][i])}</td> <!-- unit cost / total -->
                            <td>${safe(data[3][i])} (${safe(data[4][i])}%)</td> <!-- tax -->
                            <td>${safe(data[5][i])}</td> <!-- discount -->
                            <td>${safe(data[6][i])}</td> <!-- subtotal -->
                        </tr>
                    `);
                    $newBody.append($newRow);
                }
            } else {
                $newBody.append('<tr><td colspan="9" class="text-center">{{ $pt('empty') }}</td></tr>');
            }

            $table.append($newBody);
        }).fail(function() {
            $table.find('tbody').remove();
            $table.append('<tbody><tr><td colspan="9" class="text-center text-danger">{{ $pt('error') }}</td></tr></tbody>');
        });

        $('#purchase-content').html(htmltext);
        $('#purchase-footer').html(`<p>{{__("db.note")}}: ${noteText}</p>`);
        $('#purchase-details').modal('show');
    }



</script>
@endpush
