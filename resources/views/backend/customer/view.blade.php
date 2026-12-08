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

    <a class="partner-back" href="{{ route('customer.index') }}">{{ $pt('back') }}</a>
    <!-- Customer Header -->
    <div class="card mt-2" id="customer-info">
        <div class="card-header d-flex justify-content-between align-items-start">

            <!-- Left: name, phone, email -->
            <div>
                <span><h4 class="mb-1">{{ $lims_customer_data->name ?? '-' }}</h4>{{__('db.customer')}}</span>
                <p class="mb-0"><strong>{{ $tr('db.email', 'Email') }}:</strong> {{ $lims_customer_data->email ?? '-' }}</p>
                <p class="mb-0"><strong>{{ $tr('db.Phone Number', 'Phone') }}:</strong> <bdi dir="ltr">{{ $lims_customer_data->phone_number ?? '-' }}</bdi></p>
            </div>

            <!-- Right: address -->
            <div class="text-end">
                <p class="mb-0">
                    <strong>{{ $tr('db.Address', 'Address') }}:</strong> {{ $lims_customer_data->address ?? '-' }}<br>
                    <strong>{{ $tr('db.City', 'City') }}:</strong> {{ $lims_customer_data->city ?? '-' }}<br>
                    <strong>{{ $tr('db.Country', 'Country') }}:</strong> {{ $lims_customer_data->country ?? '-' }}
                </p>
            </div>

        </div>
    </div>

    <!-- Tabs -->
    @include('backend.partners.overview')

    <ul class="nav nav-tabs mt-4" id="lpp-tabs" role="tablist">
        <li class="nav-item">
            <a class="nav-link active" href="#ledger-latest" role="tab" data-toggle="tab">
                {{ $pt('ledger') }}
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="#sales-latest" role="tab" data-toggle="tab">
                {{ __('db.Sale') }}
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="#sales-payment-latest" role="tab" data-toggle="tab">
                {{ __('db.Sale Payment') }}
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="#returns-latest" role="tab" data-toggle="tab">
                {{ $pt('returns') }}
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="#installments-latest" role="tab" data-toggle="tab">
                {{ __('db.Instalment') }}
            </a>
        </li>
    </ul>

    @include('backend.partners.filters')

    <div class="tab-content mb-5">

        <!-- LEDGER TAB -->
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

        <!-- SALES TAB -->
        <div role="tabpanel" class="tab-pane fade" id="sales-latest">
            <div class="table-responsive">
                <table id="recent-sales" class="table w-100">
                    <thead>
                        <tr>
                            <th>{{ __('db.date') }}</th>
                            <th>{{ __('db.reference') }}</th>
                            <th>{{ __('db.Warehouse') }}</th>
                            <th>{{ __('db.Sale Status') }}</th>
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

        <!-- SALES PAYMENT TAB -->
        <div role="tabpanel" class="tab-pane fade" id="sales-payment-latest">
            <div class="table-responsive">
                <table id="recent-sales-payment" class="table w-100">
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

        <!-- RETURNS TAB -->
        <div role="tabpanel" class="tab-pane fade" id="returns-latest">
            <div class="table-responsive">
                <table id="recent-returns" class="table w-100">
                    <thead>
                        <tr>
                            <th>{{ __('db.date') }}</th>
                            <th>{{ __('db.reference') }}</th>
                            <th>{{ $tr('db.Sale Reference', 'Sale Reference') }}</th>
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

        <!-- INSTALMENT TAB -->
        <div role="tabpanel" class="tab-pane fade" id="installments-latest">
            <div class="table-responsive">
                <table id="recent-installments" class="table w-100">
                    <thead>
                        <tr>
                            <th>{{ __('db.date') }}</th>
                            <th>{{ $tr('db.Sale Reference', 'Sale Reference') }}</th>
                            <th>{{ $tr('db.Purchase Reference', 'Purchase Reference') }}</th>
                            <th>{{ $tr('db.Instalment No', 'Instalment No') }}</th>
                            <th>{{ __('db.Amount') }}</th>
                            <th>{{ $tr('db.Status', 'Status') }}</th>
                            <th>{{ $tr('db.Payment Date', 'Payment Date') }}</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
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
$(function () {
    const exportTitles = {
        ledger: @json($tr('db.Customer Ledger', 'Customer Ledger')),
        sales: @json($tr('db.Customer Sales', 'Customer Sales')),
        payments: @json($tr('db.Customer Payments', 'Customer Payments')),
        returns: @json($tr('db.Customer Returns', 'Customer Returns')),
        installments: @json($tr('db.Customer Instalments', 'Customer Instalments'))
    };

    // LEDGER TABLE
    partnerTable('#recent-ledger', {
        ajax: "{{ route('customers.ledger', $lims_customer_data->id) }}",
        printUrl: @json(route('customers.ledger.print', $lims_customer_data->id)),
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

    // SALES TABLE
    partnerTable('#recent-sales', {
        ajax: "{{ route('sales.customer', $lims_customer_data->id) }}",
        columns: [
            { data: 'date' },
            { data: 'reference' },
            { data: 'warehouse' },
            { data: 'sale_status' },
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
        responsive: true,
        dom: '<"row"lfB>rtip',
        buttons: [
            {
                extend: "pdfHtml5",
                text: '<i class="ti ti-file-type-pdf"></i>',
                className: 'btn btn-sm btn-danger me-1',
                title: exportTitles.sales,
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

    // SALES PAYMENT TABLE
    partnerTable('#recent-sales-payment', {
        ajax: "{{ route('customers.payments', $lims_customer_data->id) }}",
        columns: [
            { data: 'created_at' },
            { data: 'payment_reference' },
            { data: 'amount' },
            { data: 'paying_method' },
            { data: 'payment_at' },
            { data: 'source_reference', render: partnerSource('source_reference') },
            { data: 'id', render: partnerOpeningPaymentActions, orderable: false, searchable: false },
        ],
        order: [[0, 'desc']],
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

    // RETURNS TABLE
    partnerTable('#recent-returns', {
        ajax: "{{ route('customers.returns', $lims_customer_data->id) }}",
        columns: [
            { data: 'date' },
            { data: 'reference' },
            { data: 'sale_reference', render: partnerSource('sale_reference') },
            { data: 'warehouse' },
            { data: 'item' },
            { data: 'total_qty' },
            { data: 'grand_total' },
            { data: 'return_note' },
            { data: 'staff_note' }
        ],
        order: [[0, 'desc']],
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
                text: '<i class="ti ti-file-type-csv"></i>',
                className: 'btn btn-sm btn-primary',
                footer: true,
                exportOptions: {
                    columns: ':visible:not(.not-exported)',
                    rows: ':visible'
                }
            }
        ]
    });

    // INSTALMENTS TABLE
    partnerTable('#recent-installments', {
        ajax: "{{ route('customers.installments', $lims_customer_data->id) }}",
        columns: [
            { data: 'date' },
            { data: 'sale_reference' },
            { data: 'purchase_reference' },
            { data: 'installment_no' },
            { data: 'amount' },
            { data: 'status' },
            { data: 'payment_date' }
        ],
        order: [[0, 'desc']],
        responsive: true,
        dom: '<"row"lfB>rtip',
        buttons: [
            {
                extend: "pdfHtml5",
                text: '<i class="ti ti-file-type-pdf"></i>',
                className: 'btn btn-sm btn-danger me-1',
                title: exportTitles.installments,
                footer: true,
                exportOptions: {
                    columns: ':visible:not(.not-exported)'
                }
            },
            {
                extend: "csvHtml5",
                text: '<i class="ti ti-file-type-csv"></i>',
                className: 'btn btn-sm btn-primary',
                footer: true,
                exportOptions: {
                    columns: ':visible:not(.not-exported)',
                    rows: ':visible'
                }
            }
        ]
    });






});



</script>
@endpush
