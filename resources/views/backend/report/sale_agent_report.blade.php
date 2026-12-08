@extends('backend.layout.main')

@push('css')
    @include('backend.layout.partials.datatable_css')
    <style>
        .sale-agent-report-page .report-card,
        .sale-agent-report-page .data-card {
            border: 0;
            border-radius: 12px;
            box-shadow: 0 4px 18px rgba(31, 45, 61, .06);
        }

        .sale-agent-report-page .report-heading {
            padding: 22px 24px 12px;
            border-bottom: 1px solid #f0f2f5;
        }

        .sale-agent-report-page .report-heading h3 {
            margin: 0;
            font-size: 22px;
            font-weight: 600;
        }

        .sale-agent-report-page .report-heading p {
            margin: 4px 0 0;
            font-size: 13px;
            color: #7a8190;
        }

        .sale-agent-report-page .report-filter {
            padding: 18px 24px 24px;
        }

        .sale-agent-report-page .filter-grid {
            display: grid;
            grid-template-columns: minmax(220px, 1.35fr) repeat(4, minmax(155px, 1fr)) auto;
            gap: 16px;
            align-items: end;
        }

        .sale-agent-report-page .filter-field {
            min-width: 0;
        }

        .sale-agent-report-page .filter-field label {
            display: block;
            margin-bottom: 7px;
            font-size: 12px;
            line-height: 1.3;
            font-weight: 600;
            color: #343a40;
        }

        .sale-agent-report-page .filter-field .form-control,
        .sale-agent-report-page .filter-field .bootstrap-select > .dropdown-toggle {
            min-height: 40px;
            border-radius: 6px;
        }

        .sale-agent-report-page .filter-action .btn {
            min-height: 40px;
            min-width: 118px;
            padding-left: 18px;
            padding-right: 18px;
            border-radius: 6px;
            white-space: nowrap;
        }

        .sale-agent-report-page .kpi-grid {
            display: grid;
            grid-template-columns: repeat(7, minmax(135px, 1fr));
            gap: 14px;
            margin: 18px 0;
        }

        .sale-agent-report-page .summary-card {
            min-width: 0;
            min-height: 94px;
            padding: 16px 17px;
            background: #fff;
            border: 1px solid #edf0f5;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(31, 45, 61, .035);
        }

        .sale-agent-report-page .summary-card small {
            display: block;
            min-height: 34px;
            margin-bottom: 5px;
            color: #7a8190;
            font-size: 12px;
            line-height: 1.35;
        }

        .sale-agent-report-page .summary-card strong {
            display: block;
            overflow: hidden;
            font-size: 18px;
            line-height: 1.3;
            font-weight: 600;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .sale-agent-report-page .data-card .card-body {
            padding: 20px 24px 22px;
        }

        .sale-agent-report-page .dataTables_wrapper > .row:first-child {
            align-items: center;
            row-gap: 10px;
            margin-bottom: 14px;
        }

        .sale-agent-report-page .dataTables_length,
        .sale-agent-report-page .dataTables_filter {
            margin-bottom: 0;
        }

        .sale-agent-report-page .dt-buttons {
            display: flex;
            flex-wrap: wrap;
            gap: 4px;
        }

        .sale-agent-report-page .dt-buttons .btn,
        .sale-agent-report-page .dt-buttons button {
            margin: 0 !important;
            white-space: nowrap;
        }

        .sale-agent-report-page .table-responsive {
            border: 1px solid #edf0f5;
            border-radius: 10px;
        }

        .sale-agent-report-page #sale-agent-report-table {
            margin-bottom: 0 !important;
        }

        .sale-agent-report-page #sale-agent-report-table thead th {
            vertical-align: middle;
            padding: 12px 10px;
            border-top: 0;
            border-bottom: 1px solid #e8ebef;
            font-size: 12px;
            line-height: 1.3;
            font-weight: 600;
            white-space: nowrap;
        }

        .sale-agent-report-page #sale-agent-report-table tbody td,
        .sale-agent-report-page #sale-agent-report-table tfoot th {
            vertical-align: middle;
            padding: 11px 10px;
            white-space: nowrap;
        }

        .sale-agent-report-page #sale-agent-report-table thead th:nth-child(2),
        .sale-agent-report-page #sale-agent-report-table tbody td:nth-child(2) {
            min-width: 190px;
            white-space: normal;
        }

        .sale-agent-report-page #sale-agent-report-table tfoot th {
            font-weight: 700;
            background: #fafbfc;
        }

        .sale-agent-report-page .report-note {
            margin-top: 15px;
            padding: 12px 14px;
            background: #f8f9fb;
            border-radius: 7px;
            color: #6f7785;
            font-size: 12px;
            line-height: 1.55;
        }

        @media (max-width: 1399.98px) {
            .sale-agent-report-page .filter-grid {
                grid-template-columns: repeat(3, minmax(180px, 1fr));
            }

            .sale-agent-report-page .filter-action .btn {
                width: 100%;
            }

            .sale-agent-report-page .kpi-grid {
                grid-template-columns: repeat(4, minmax(150px, 1fr));
            }
        }

        @media (max-width: 991.98px) {
            .sale-agent-report-page .filter-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .sale-agent-report-page .kpi-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 575.98px) {
            .sale-agent-report-page .report-heading,
            .sale-agent-report-page .report-filter,
            .sale-agent-report-page .data-card .card-body {
                padding-left: 15px;
                padding-right: 15px;
            }

            .sale-agent-report-page .filter-grid,
            .sale-agent-report-page .kpi-grid {
                grid-template-columns: 1fr;
            }

            .sale-agent-report-page .summary-card {
                min-height: auto;
            }

            .sale-agent-report-page .summary-card small {
                min-height: 0;
            }
        }
    </style>
@endpush

@section('content')
<section class="forms sale-agent-report-page">
    <div class="container-fluid">
        <div class="card report-card mb-0">
            <div class="report-heading text-center">
                <h3>{{ __('db.Sale Agent Report') }}</h3>
                <p>Sales Agent / Service Staff performance</p>
            </div>

            <form method="GET" action="{{ route('report.saleAgent') }}" class="report-filter">
                <div class="filter-grid">
                    <div class="filter-field">
                        <label>{{ __('db.Choose Your Date') }}</label>
                        <input type="text" class="daterangepicker-field form-control" value="{{ $startDate }} To {{ $endDate }}" required>
                        <input type="hidden" name="start_date" value="{{ $startDate }}">
                        <input type="hidden" name="end_date" value="{{ $endDate }}">
                    </div>

                    <div class="filter-field">
                        <label>{{ __('db.Warehouse') }}</label>
                        <select name="warehouse_id" class="selectpicker form-control" data-live-search="true" data-width="100%">
                            <option value="0">{{ __('db.All') }}</option>
                            @foreach($warehouseList as $warehouse)
                                <option value="{{ $warehouse->id }}" @selected((int)$warehouseId === (int)$warehouse->id)>{{ $warehouse->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="filter-field">
                        <label>Sales Agent / Service Staff</label>
                        <select name="sales_agent_id" class="selectpicker form-control" data-live-search="true" data-width="100%">
                            <option value="0">{{ __('db.All') }}</option>
                            @foreach($salesAgentList as $agent)
                                <option value="{{ $agent->id }}" @selected((int)$salesAgentId === (int)$agent->id)>
                                    {{ $agent->name }}{{ $agent->staff_id ? ' ('.$agent->staff_id.')' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="filter-field">
                        <label>{{ __('db.Customer') }}</label>
                        <select name="customer_id" class="selectpicker form-control" data-live-search="true" data-width="100%">
                            <option value="0">{{ __('db.All') }}</option>
                            @foreach($customerList as $customer)
                                <option value="{{ $customer->id }}" @selected((int)$customerId === (int)$customer->id)>
                                    {{ party_label($customer) }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="filter-field">
                        <label>{{ __('db.Sale Status') }}</label>
                        <select name="sale_status" class="selectpicker form-control" data-width="100%">
                            <option value="0">{{ __('db.All') }}</option>
                            <option value="1" @selected($saleStatus === 1)>{{ __('db.Completed') }}</option>
                            <option value="2" @selected($saleStatus === 2)>{{ __('db.Pending') }}</option>
                            <option value="3" @selected($saleStatus === 3)>{{ __('db.Draft') }}</option>
                            <option value="4" @selected($saleStatus === 4)>{{ __('db.Returned') }}</option>
                            <option value="5" @selected($saleStatus === 5)>{{ __('db.Processing') }}</option>
                            <option value="6" @selected($saleStatus === 6)>{{ __('db.cooked') }}</option>
                            <option value="7" @selected($saleStatus === 7)>{{ __('db.served') }}</option>
                        </select>
                    </div>

                    <div class="filter-action">
                        <button type="submit" class="btn btn-primary">
                            <i class="dripicons-search mr-1"></i> {{ __('db.Submit') }}
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <div class="kpi-grid">
            <div class="summary-card">
                <small>Total Sales / Jobs</small>
                <strong>{{ number_format($totals['total_sales']) }}</strong>
            </div>
            <div class="summary-card">
                <small>Gross Sales</small>
                <strong>{{ number_format($totals['gross_sales'], 2) }}</strong>
            </div>
            <div class="summary-card">
                <small>{{ __('db.Discount') }}</small>
                <strong>{{ number_format($totals['discounts'], 2) }}</strong>
            </div>
            <div class="summary-card">
                <small>Returns</small>
                <strong>{{ number_format($totals['returns'], 2) }}</strong>
            </div>
            <div class="summary-card">
                <small>Net Sales</small>
                <strong>{{ number_format($totals['net_sales'], 2) }}</strong>
            </div>
            <div class="summary-card">
                <small>Paid / Collected</small>
                <strong>{{ number_format($totals['collected_amount'], 2) }}</strong>
            </div>
            <div class="summary-card">
                <small>{{ __('db.Due') }}</small>
                <strong>{{ number_format($totals['due_amount'], 2) }}</strong>
            </div>
        </div>

        <div class="card data-card">
            <div class="card-body">
                <div class="table-responsive">
                    <table id="sale-agent-report-table" class="table table-hover order-list w-100">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Sales Agent / Service Staff</th>
                                <th>Staff ID</th>
                                <th>Total Sales / Jobs</th>
                                <th>Gross Sales</th>
                                <th>{{ __('db.Discount') }}</th>
                                <th>Returns</th>
                                <th>Net Sales</th>
                                <th>Paid / Collected</th>
                                <th>{{ __('db.Due') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($rows as $row)
                                <tr>
                                    <td>{{ $loop->iteration }}</td>
                                    <td>{{ $row->agent_name }}</td>
                                    <td>{{ $row->staff_id ?: '—' }}</td>
                                    <td>{{ number_format($row->total_sales) }}</td>
                                    <td>{{ number_format($row->gross_sales, 2) }}</td>
                                    <td>{{ number_format($row->discounts, 2) }}</td>
                                    <td>{{ number_format($row->returns, 2) }}</td>
                                    <td>{{ number_format($row->net_sales, 2) }}</td>
                                    <td>{{ number_format($row->collected_amount, 2) }}</td>
                                    <td>{{ number_format($row->due_amount, 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr>
                                <th></th>
                                <th>{{ __('db.Total') }}</th>
                                <th></th>
                                <th>{{ number_format($totals['total_sales']) }}</th>
                                <th>{{ number_format($totals['gross_sales'], 2) }}</th>
                                <th>{{ number_format($totals['discounts'], 2) }}</th>
                                <th>{{ number_format($totals['returns'], 2) }}</th>
                                <th>{{ number_format($totals['net_sales'], 2) }}</th>
                                <th>{{ number_format($totals['collected_amount'], 2) }}</th>
                                <th>{{ number_format($totals['due_amount'], 2) }}</th>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <div class="report-note">
                    Gross Sales = final sale value + recorded discounts. Net Sales = final sale value − linked returns. Paid / Collected is sale payments net of linked refund payments. Amounts are normalized to the base currency.
                </div>
            </div>
        </div>
    </div>
</section>
@endsection

@push('scripts')
@include('backend.layout.partials.datatable_js')
<script>
$(function () {
    $('#sale-agent-report-table').DataTable({
        order: [[7, 'desc']],
        pageLength: 25,
        lengthMenu: [[10, 25, 50, -1], [10, 25, 50, 'All']],
        autoWidth: false,
        scrollX: true,
        dom: '<"row align-items-center mb-2"<"col-xl-3 col-lg-4 col-md-6"l><"col-xl-3 col-lg-4 col-md-6"f><"col-xl-6 col-lg-12 mt-lg-2 mt-xl-0 text-xl-right"B>>rt<"row mt-3"<"col-md-6"i><"col-md-6"p>>',
        buttons: [
            { extend: 'pdf', footer: true, exportOptions: { columns: ':visible' } },
            { extend: 'excel', footer: true, exportOptions: { columns: ':visible' } },
            { extend: 'csv', footer: true, exportOptions: { columns: ':visible' } },
            { extend: 'print', footer: true, exportOptions: { columns: ':visible' } },
            { extend: 'colvis', columns: ':gt(0)' }
        ],
        columnDefs: [
            { targets: [0, 2, 3], className: 'text-center' },
            { targets: [4, 5, 6, 7, 8, 9], className: 'text-right' }
        ]
    });

    $('.daterangepicker-field').on('apply.daterangepicker', function(ev, picker) {
        var form = $(this).closest('form');
        form.find('input[name="start_date"]').val(picker.startDate.format('YYYY-MM-DD'));
        form.find('input[name="end_date"]').val(picker.endDate.format('YYYY-MM-DD'));
    });
});
</script>
@endpush
