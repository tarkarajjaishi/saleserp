<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ config('localization.direction', 'ltr') }}">
@php
    $show = json_decode($invoice_settings->show_column ?? '{}');

    // Helper: determine if a field should be displayed.
    // If current active setting size is not thermal (e.g. A4), thermal fields were saved as 0 by default.
    // In that case, or when flags are missing, default to showing thermal content.
    $showField = function($field, $default = true) use ($show, $invoice_settings) {
        if (isset($invoice_settings->size) && !in_array($invoice_settings->size, ['80mm', '80mm_bilingual', '58mm'])) {
            return true;
        }
        if (!isset($show->$field)) {
            return $default;
        }
        return (bool) $show->$field;
    };
@endphp

<head>
    <link rel="stylesheet" href="{{ global_asset('css/omr-symbol.css') }}" type="text/css">
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <link rel="icon" type="image/png" href="{{ url('logo', gen_setting()->site_logo) }}" />
    <title>{{ gen_setting()->site_title }}</title>
    <meta name="description" content="">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="all,follow">

    <style type="text/css">
        * {
            box-sizing: border-box;
            font-size: 14px;
            line-height: 24px;
            font-family: 'SalePro OMR', 'Segoe UI', Tahoma, Geneva, Verdana, Arial, sans-serif;
        }

        html,
        body {
            width: 100%;
            margin: 0;
            padding: 0;
        }

        .receipt-wrapper {
            width: 100%;
            max-width: 72mm;
            margin: 0 auto;
        }

        .btn {
            padding: 7px 10px;
            text-decoration: none;
            border: none;
            display: block;
            text-align: center;
            margin: 7px;
            cursor: pointer;
        }

        .btn-info {
            background-color: #999;
            color: #FFF;
        }

        .btn-primary {
            background-color: #6449e7;
            color: #FFF;
            width: 100%;
        }

        td,
        th,
        tr,
        table {
            border-collapse: collapse;
        }

        .table-data > tbody > tr > td,
        .table-data > tbody > tr > th {
            border-bottom: 1px dashed #000;
        }

        td,
        th {
            padding: 7px 2px;
            overflow-wrap: anywhere;
            word-break: break-word;
        }

        table {
            width: 100%;
            max-width: 100%;
            table-layout: fixed;
        }

        #receipt-data img {
            max-width: 100%;
        }

        .receipt-barcode {
            width: 100%;
            max-width: 68mm;
            height: auto;
        }

        .receipt-qrcode {
            width: auto;
            max-width: 45mm;
            height: auto;
        }

        tfoot tr th:first-child {
            text-align: left;
        }

        .centered {
            text-align: center;
            align-content: center;
        }

        small {
            font-size: 11px;
        }

        /* Bilingual Label Styles */
        .invoice-label {
            display: inline-flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 2px;
            vertical-align: middle;
        }

        .invoice-label-en {
            font-weight: 500;
        }

        .invoice-label-separator {
            color: #666;
            padding: 0 1px;
        }

        .invoice-label-ar {
            font-weight: 600;
            font-family: 'SalePro OMR', 'Segoe UI', Tahoma, Arial, sans-serif;
        }

        .invoice-label-stacked {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            gap: 0px;
            line-height: 1.2;
        }

        .invoice-label-stacked .invoice-label-separator {
            display: none;
        }

        .invoice-label-centered {
            align-items: center;
            text-align: center;
        }

        .invoice-number-val {
            direction: ltr;
            unicode-bidi: embed;
            display: inline-block;
        }

        @media print {
            html,
            body {
                width: 100%;
                margin: 0 !important;
                padding: 0 !important;
            }

            .receipt-wrapper {
                width: 72mm;
                max-width: 72mm;
                margin: 0 auto;
            }

            * {
                font-size: 11px;
                line-height: 14px;
            }

            td, th {
                padding: 2px 1mm;
            }

            small, .metadata {
                font-size: 9px !important;
                line-height: 11px !important;
                display: block;
            }

            .hidden-print {
                display: none !important;
            }

            @page {
                size: 80mm auto;
                margin: 0;
            }
        }
    </style>
    @include('backend.setting.invoice_setting.partials.discount_styles')
</head>

<body>

    <div class="receipt-wrapper">
        @if (preg_match('~[0-9]~', url()->previous()))
            @php $url = '../../pos'; @endphp
        @else
            @php $url = url()->previous(); @endphp
        @endif
        <div class="hidden-print">
            <table>
                <tr>
                    <td>
                        <a href="{{ $url }}" class="btn btn-info">
                            <i class="ti ti-arrow-left"></i>
                            <x-bilingual-label en="Back" ar="رجوع" />
                        </a>
                    </td>
                    <td>
                        <button onclick="window.print();" class="btn btn-primary">
                            <i class="ti ti-printer"></i>
                            <x-bilingual-label en="Print" ar="طباعة" />
                        </button>
                    </td>
                </tr>
            </table>
            <br>
        </div>

        <div id="receipt-data">
            @if (!empty($zatcaInvoice))
                @include('backend.setting.invoice_setting.zatca_seller')
            @elseif ($showField('show_warehouse_info'))
                <div class="centered">
                    @if (gen_setting()->site_logo || $invoice_settings->company_logo)
                        <img src="{{ $invoice_settings->company_logo ? url('invoices', $invoice_settings->company_logo) : url('logo', gen_setting()->site_logo) }}"
                            height="{{ $invoice_settings->logo_height ?? 'auto' }}" width="{{ $invoice_settings->logo_width ?? 'auto' }}" style="margin:5px 0;">
                    @endif

                    <h2 style="margin: 0 0 5px">{{ gen_setting()->company_name ?? $lims_biller_data->company_name }}</h2>

                    <p style="margin: 0 0 5px">
                        @if (filled($lims_warehouse_data->address))
                        <x-bilingual-label en="Address" ar="العنوان" /> : <span class="invoice-number-val">{{ $lims_warehouse_data->address }}</span>
                        @endif
                        @if (filled($lims_warehouse_data->phone))
                        <br><x-bilingual-label en="Phone" ar="الهاتف" />: <span class="invoice-number-val">{{ $lims_warehouse_data->phone }}</span>
                        @endif
                        @if (gen_setting()->vat_registration_number && $showField('show_vat_registration_number'))
                            <br><x-bilingual-label en="VAT No." ar="الرقم الضريبي" />: <span class="invoice-number-val">{{ gen_setting()->vat_registration_number }}</span>
                        @endif
                    </p>
                </div>
            @endif

            <p>
                <x-bilingual-label en="Invoice Date" ar="تاريخ الفاتورة" />:
                <span class="invoice-number-val">
                    @if ($showField('active_date_format', false) && !empty($invoice_settings->invoice_date_format))
                        {{ Carbon\Carbon::parse($lims_sale_data->created_at)->format($invoice_settings->invoice_date_format) }}
                    @else
                        {{ $lims_sale_data->created_at }}
                    @endif
                </span>
                <br>
                @if ($showField('show_ref_number'))
                    <x-bilingual-label en="Invoice No." ar="رقم الفاتورة" />: <span class="invoice-number-val">{{ $lims_sale_data->reference_no }}</span><br>
                @endif

                @if (!empty($zatcaInvoice))
                    @include('backend.setting.invoice_setting.zatca_buyer')
                @elseif ($showField('show_customer_name'))
                    <x-bilingual-label en="Customer" ar="العميل" />: <span>{{ $lims_customer_data->name }}</span><br>

                    @if(isset($lims_customer_data->tax_no))
                        <x-bilingual-label en="VAT No." ar="الرقم الضريبي" />: <span class="invoice-number-val">{{ $lims_customer_data->tax_no }}</span><br>
                    @endif
                @endif

                @if ($lims_sale_data->table_id)
                    <br><x-bilingual-label en="Table" ar="الطاولة" />: <span>{{ $lims_sale_data->table->name }}</span>
                    <br><x-bilingual-label en="Queue" ar="الانتظار" />: <span class="invoice-number-val">{{ $lims_sale_data->queue }}</span>
                @endif

                <?php
                foreach ($sale_custom_fields as $key => $fieldName) {
                    $field_name = str_replace(' ', '_', strtolower($fieldName));
                    echo '<br>' . htmlspecialchars($fieldName) . ': ' . htmlspecialchars($lims_sale_data->$field_name ?? '');
                }
                foreach ($customer_custom_fields as $key => $fieldName) {
                    $field_name = str_replace(' ', '_', strtolower($fieldName));
                    echo '<br>' . htmlspecialchars($fieldName) . ': ' . htmlspecialchars($lims_customer_data->$field_name ?? '');
                }
                ?>
            </p>

            <table class="table-data">
                <tbody>
                    @foreach ($line_items as $key => $item)
                        @if ($showField('show_description'))
                            <tr class="receipt-item-row" style="border-top: 1px dotted #999">
                                <td colspan="3" class="receipt-item-cell">
                                    <strong class="receipt-product-name">{!! $item->product_name !!}</strong>
                                    @if (!empty($item->variant_name))
                                        <span class="metadata"><x-bilingual-label en="Variant" ar="المتغير" />: {{ $item->variant_name }}</span>
                                    @endif

                                    @if ($item->imei_number)
                                        <span class="metadata"><x-bilingual-label en="IMEI" ar="الرقم التسلسلي" />: <span class="invoice-number-val">{{ $item->imei_number }}</span></span>
                                    @endif

                                    @if ($item->warranty_duration)
                                        <span class="metadata"><x-bilingual-label en="Warranty" ar="الضمان" />: <span class="invoice-number-val">{{ $item->warranty_duration }}</span> (<x-bilingual-label en="Exp" ar="انتهائه" />: <span class="invoice-number-val">{{ $item->warranty_end }}</span>)
                                            @if ($item->guarantee_duration)
                                                | <x-bilingual-label en="Guarantee" ar="الكفالة" />: <span class="invoice-number-val">{{ $item->guarantee_duration }}</span> (<x-bilingual-label en="Exp" ar="انتهائها" />: <span class="invoice-number-val">{{ $item->guarantee_end }}</span>)
                                            @endif
                                        </span>
                                    @elseif ($item->guarantee_duration)
                                        <span class="metadata"><x-bilingual-label en="Guarantee" ar="الكفالة" />: <span class="invoice-number-val">{{ $item->guarantee_duration }}</span> (<x-bilingual-label en="Exp" ar="انتهائها" />: <span class="invoice-number-val">{{ $item->guarantee_end }}</span>)</span>
                                    @endif

                                    @if (!empty($item->topping_names))
                                        <span class="metadata">+ <x-bilingual-label en="Toppings" ar="الإضافات" />: {{ implode(', ', $item->topping_names) }}</span>
                                    @endif

                                    @foreach ($item->custom_fields as $fieldName => $fieldValue)
                                        @if ($fieldValue)
                                            <span class="metadata">{{ $fieldName . ': ' . $fieldValue }}</span>
                                        @endif
                                    @endforeach

                                    @include('backend.setting.invoice_setting.partials.item_pricing', ['receiptBilingual' => true])
                                </td>
                            </tr>
                        @endif
                    @endforeach

                    <!-- Totals -->
                    <tr>
                        <td colspan="3" class="receipt-summary-cell">
                            <div class="receipt-summary-line">
                                <strong class="receipt-summary-label">@if (!empty($receipt_fiscal_snapshot))
                                <x-bilingual-label en="Total Before Tax" ar="الإجمالي قبل الضريبة" />
                            @else
                                @include('backend.setting.invoice_setting.partials.discount_label', ['receiptLabelKey' => 'db.receipt_after_item_discounts', 'receiptBilingual' => true])
                                @if ($lims_sale_data->total_tax || $lims_sale_data->order_tax)
                                    <div class="receipt-secondary"><x-bilingual-label en="Total Before Tax" ar="الإجمالي قبل الضريبة" /></div>
                                @endif
                            @endif</strong>
                                <strong class="receipt-summary-amount"><span class="invoice-number-val">{{ format_currency($lims_sale_data->total_price - $lims_sale_data->total_tax - (!empty($receipt_fiscal_snapshot) ? $lims_sale_data->order_tax : 0), $lims_sale_data->currency->symbol ?? $lims_sale_data->currency->code ?? '$') }}</span></strong>
                            </div>
                        </td>
                    </tr>

                    @if (gen_setting()->invoice_format == 'gst' && gen_setting()->state == 1)
                        <tr>
                        <td colspan="3" class="receipt-summary-cell">
                            <div class="receipt-summary-line">
                                <span class="receipt-summary-label"><x-bilingual-label en="IGST" ar="ضريبة IGST" /></span>
                                <span class="receipt-summary-amount"><span class="invoice-number-val">{{ format_currency($total_product_tax, $lims_sale_data->currency->symbol ?? $lims_sale_data->currency->code ?? '$') }}</span></span>
                            </div>
                        </td>
                    </tr>
                    @elseif(gen_setting()->invoice_format == 'gst' && gen_setting()->state == 2)
                        <tr>
                        <td colspan="3" class="receipt-summary-cell">
                            <div class="receipt-summary-line">
                                <span class="receipt-summary-label"><x-bilingual-label en="SGST" ar="ضريبة SGST" /></span>
                                <span class="receipt-summary-amount">@php $total_product_tax_amount = ((float) ($total_product_tax / 2)) @endphp
                                <span class="invoice-number-val">{{ format_currency($total_product_tax_amount, $lims_sale_data->currency->symbol ?? $lims_sale_data->currency->code ?? '$') }}</span></span>
                            </div>
                        </td>
                    </tr>
                        <tr>
                        <td colspan="3" class="receipt-summary-cell">
                            <div class="receipt-summary-line">
                                <span class="receipt-summary-label"><x-bilingual-label en="CGST" ar="ضريبة CGST" /></span>
                                <span class="receipt-summary-amount">@php $total_product_tax_amount = ((float) ($total_product_tax / 2)) @endphp
                                <span class="invoice-number-val">{{ format_currency($total_product_tax_amount, $lims_sale_data->currency->symbol ?? $lims_sale_data->currency->code ?? '$') }}</span></span>
                            </div>
                        </td>
                    </tr>
                    @else
                        <tr>
                        <td colspan="3" class="receipt-summary-cell">
                            <div class="receipt-summary-line">
                                <strong class="receipt-summary-label"><x-bilingual-label en="Tax" ar="الضريبة" /></strong>
                                <strong class="receipt-summary-amount"><span class="invoice-number-val">{{ format_currency($lims_sale_data->total_tax + $lims_sale_data->order_tax, $lims_sale_data->currency->symbol ?? $lims_sale_data->currency->code ?? '$') }}</span></strong>
                            </div>
                        </td>
                    </tr>
                    @endif

                    @if (empty($receipt_fiscal_snapshot) && gen_setting()->invoice_format == 'gst' && in_array((int) gen_setting()->state, [1, 2], true) && $lims_sale_data->order_tax)
                        <tr>
                            <td colspan="3" class="receipt-summary-cell">
                                <div class="receipt-summary-line">
                                    <strong class="receipt-summary-label">@include('backend.setting.invoice_setting.partials.discount_label', ['receiptLabelKey' => 'db.Order Tax', 'receiptBilingual' => true])</strong>
                                    <strong class="receipt-summary-amount">{{ format_currency($lims_sale_data->order_tax, $lims_sale_data->currency->symbol ?? $lims_sale_data->currency->code ?? '$') }}</strong>
                                </div>
                            </td>
                        </tr>
                    @endif
                    @if ($lims_sale_data->order_discount && empty($receipt_invoice_discounts_allocated))
                        <tr>
                        <td colspan="3" class="receipt-summary-cell">
                            <div class="receipt-summary-line">
                                <strong class="receipt-summary-label"><x-bilingual-label en="Order Discount" ar="خصم الطلب" /></strong>
                                <strong class="receipt-summary-amount"><span class="invoice-number-val">{{ format_currency($lims_sale_data->order_discount, $lims_sale_data->currency->symbol ?? $lims_sale_data->currency->code ?? '$') }}</span></strong>
                            </div>
                        </td>
                    </tr>
                    @endif

                    @if ($lims_sale_data->coupon_discount && empty($receipt_invoice_discounts_allocated))
                        <tr>
                        <td colspan="3" class="receipt-summary-cell">
                            <div class="receipt-summary-line">
                                <strong class="receipt-summary-label"><x-bilingual-label en="Coupon Discount" ar="خصم القسيمة" /></strong>
                                <strong class="receipt-summary-amount"><span class="invoice-number-val">{{ format_currency($lims_sale_data->coupon_discount, $lims_sale_data->currency->symbol ?? $lims_sale_data->currency->code ?? '$') }}</span></strong>
                            </div>
                        </td>
                    </tr>
                    @endif

                    @if ($lims_sale_data->shipping_cost)
                        <tr>
                        <td colspan="3" class="receipt-summary-cell">
                            <div class="receipt-summary-line">
                                <strong class="receipt-summary-label"><x-bilingual-label en="Shipping Cost" ar="تكلفة الشحن" /></strong>
                                <strong class="receipt-summary-amount"><span class="invoice-number-val">{{ format_currency($lims_sale_data->shipping_cost, $lims_sale_data->currency->symbol ?? $lims_sale_data->currency->code ?? '$') }}</span></strong>
                            </div>
                        </td>
                    </tr>
                    @endif

                    <tr>
                        <td colspan="3" class="receipt-summary-cell">
                            <div class="receipt-summary-line">
                                <strong class="receipt-summary-label"><x-bilingual-label :en="!empty($return_summary['has_returns']) ? 'Original Total' : 'Grand Total'" :ar="!empty($return_summary['has_returns']) ? 'الإجمالي الأصلي' : 'الإجمالي النهائي'" /></strong>
                                <strong class="receipt-summary-amount"><span class="invoice-number-val">{{ format_currency($lims_sale_data->grand_total, $lims_sale_data->currency->symbol ?? $lims_sale_data->currency->code ?? '$') }}</span></strong>
                            </div>
                        </td>
                    </tr>

                    @if (!empty($return_summary['has_returns']))
                        @foreach($return_summary['returns'] as $ret)
                            <tr>
                        <td colspan="3" class="receipt-summary-cell">
                            <div class="receipt-summary-line">
                                <strong class="receipt-summary-label" style="font-size:11px; color:#a94442;"><x-bilingual-label en="Return" ar="المرتجع" />: {{ $ret['reference_no'] }}</strong>
                                <strong class="receipt-summary-amount" style="color:#a94442;"><span class="invoice-number-val">- {{ format_currency($ret['returned_amount'], $lims_sale_data->currency->symbol ?? '$') }}</span></strong>
                            </div>
                        </td>
                    </tr>
                        @endforeach
                        <tr>
                        <td colspan="3" class="receipt-summary-cell">
                            <div class="receipt-summary-line">
                                <strong class="receipt-summary-label" style="font-weight:bold;"><x-bilingual-label en="Net Total" ar="صافي الإجمالي" /></strong>
                                <strong class="receipt-summary-amount" style="font-weight:bold;"><span class="invoice-number-val">{{ format_currency($return_summary['net_grand_total'], $lims_sale_data->currency->symbol ?? '$') }}</span></strong>
                            </div>
                        </td>
                    </tr>
                    @endif

                    @if (($return_summary['remaining_due'] ?? ($lims_sale_data->grand_total - $lims_sale_data->paid_amount)) > 0)
                        <tr>
                        <td colspan="3" class="receipt-summary-cell">
                            <div class="receipt-summary-line">
                                <strong class="receipt-summary-label"><x-bilingual-label en="Due" ar="المستحق" /></strong>
                                <strong class="receipt-summary-amount"><span class="invoice-number-val">{{ format_currency($return_summary['remaining_due'] ?? ($lims_sale_data->grand_total - $lims_sale_data->paid_amount), $lims_sale_data->currency->symbol ?? $lims_sale_data->currency->code ?? '$') }}</span></strong>
                            </div>
                        </td>
                    </tr>
                    @endif

                    @if ($totalDue && $showField('hide_total_due', false) === false && $lims_customer_data->type != 'walkin')
                        @if ($totalDue > 0)
                        <tr>
                        <td colspan="3" class="receipt-summary-cell">
                            <div class="receipt-summary-line">
                                <strong class="receipt-summary-label"><x-bilingual-label :en="$prevDue < 0 ? 'Credit balance' : 'Previous Due'" :ar="$prevDue < 0 ? 'رصيد دائن' : 'المستحق السابق'" /></strong>
                                <strong class="receipt-summary-amount"><span class="invoice-number-val">{{ format_currency(abs($prevDue), $lims_sale_data->currency->symbol ?? $lims_sale_data->currency->code ?? '$') }}</span></strong>
                            </div>
                        </td>
                    </tr>
                        <tr>
                        <td colspan="3" class="receipt-summary-cell">
                            <div class="receipt-summary-line">
                                <strong class="receipt-summary-label"><x-bilingual-label en="Total Due" ar="إجمالي المستحق" /></strong>
                                <strong class="receipt-summary-amount"><span class="invoice-number-val">{{ format_currency($totalDue, $lims_sale_data->currency->symbol ?? $lims_sale_data->currency->code ?? '$') }}</span></strong>
                            </div>
                        </td>
                    </tr>
                        @else
                        <tr>
                            <td colspan="3" class="receipt-summary-cell">
                                <div class="receipt-summary-line">
                                    <strong class="receipt-summary-label"><x-bilingual-label en="Credit balance" ar="رصيد دائن" /></strong>
                                    <strong class="receipt-summary-amount"><span class="invoice-number-val">{{ format_currency(abs($totalDue), $lims_sale_data->currency->symbol ?? $lims_sale_data->currency->code ?? '$') }}</span></strong>
                                </div>
                            </td>
                        </tr>
                        @endif
                    @endif

                    @include('backend.setting.invoice_setting.partials.savings', ['receiptBilingual' => true])
                    <tr>
                        @if ($showField('show_in_words'))
                            @if (gen_setting()->currency_position == 'prefix')
                                <th class="centered" colspan="3">
                                    <x-bilingual-label en="In Words" ar="المبلغ كتابةً" />:
                                    <span>{{ $currency_code }}</span>
                                    <span>{{ str_replace('-', ' ', $numberInWords) }}</span>
                                </th>
                            @else
                                <th class="centered" colspan="3">
                                    <x-bilingual-label en="In Words" ar="المبلغ كتابةً" />:
                                    <span>{{ str_replace('-', ' ', $numberInWords) }}</span>
                                    <span>{{ $currency_code }}</span>
                                </th>
                            @endif
                        @endif
                    </tr>

                    @if($installment_info)
                        <tr>
                            <td colspan="3" style="border: 1px dotted #999; padding: 5px;">
                                <p style="text-align: center; margin: 0; font-weight: bold; border-bottom: 1px dotted #999;">
                                    <x-bilingual-label en="Instalment Sale" ar="بيع بالتقسيط" />
                                </p>
                                <p style="margin: 2px 0;">
                                    <strong><x-bilingual-label en="Plan" ar="الخطة" />:</strong> {{ $installment_info->plan->name }}
                                </p>
                                <p style="margin: 2px 0;">
                                    <strong><x-bilingual-label en="Duration" ar="المدة" />:</strong> <span class="invoice-number-val">{{ $installment_info->plan->months }}</span> <x-bilingual-label en="Mo" ar="أشهر" />
                                </p>
                                <p style="margin: 2px 0;">
                                    <strong><x-bilingual-label en="Add. Amt" ar="المبلغ الإضافي" />:</strong> <span class="invoice-number-val">{{ format_currency($installment_info->plan->additional_amount, $lims_sale_data->currency->symbol ?? $lims_sale_data->currency->code ?? '$') }}</span>
                                </p>
                                <p style="margin: 2px 0;">
                                    <strong><x-bilingual-label en="Down Pay" ar="الدفعة الأولى" />:</strong> <span class="invoice-number-val">{{ format_currency($installment_info->plan->down_payment, $lims_sale_data->currency->symbol ?? $lims_sale_data->currency->code ?? '$') }}</span>
                                </p>
                                <p style="margin: 2px 0; font-weight: bold;">
                                    <strong><x-bilingual-label en="Paid" ar="المدفوع" />:</strong> <span class="invoice-number-val">{{ $installment_info->paid }}/{{ $installment_info->total }}</span> <x-bilingual-label en="Instalments" ar="الأقساط" />
                                </p>
                                @if($installment_info->next)
                                    <p style="margin: 2px 0;">
                                        <strong><x-bilingual-label en="Next Due" ar="تاريخ الاستحقاق القادم" />:</strong> <span class="invoice-number-val">{{ \Carbon\Carbon::parse($installment_info->next->payment_date)->format('d M Y') }}</span>
                                    </p>
                                @endif
                            </td>
                        </tr>
                    @endif

                    @if ($showField('show_paid_info'))
                        @foreach ($lims_payment_data as $payment_data)
                            @include('backend.setting.invoice_setting.partials.payment', ['receiptBilingual' => true])
                        @endforeach
                    @endif

                    <tr>
                        <td colspan="3" style="padding: 0; border: none;">
                            @include('backend.setting.invoice_setting.partials.signature', [
                                'invoice_settings' => $invoice_settings,
                                'lims_sale_data' => $lims_sale_data,
                                'layout' => '80mm'
                            ])
                        </td>
                    </tr>

                    <tr>
                        <td class="centered" colspan="3">
                            <small>
                                @if ($showField('show_biller_info'))
                                    <x-bilingual-label en="Served By" ar="مندوب المبيعات" />: {{ $lims_bill_by['name'] }} - ({{ $lims_bill_by['user_name'] }})
                                @endif
                            </small><br>
                            @if ($showField('show_footer_text'))
                                @if ($invoice_settings->footer_text)
                                    {!! $invoice_settings->footer_text !!}
                                @else
                                    <strong><x-bilingual-label class="invoice-label-centered" en="Thank you for shopping with us. Please come again." ar="شكراً لتعاملكم معنا. نتمنى زيارتكم مجدداً." /></strong>
                                @endif
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td class="centered" colspan="3">
                            @if ($showField('show_barcode'))
                                <?php echo '<img class="receipt-barcode" style="margin-top:10px;" src="data:image/png;base64,' . DNS1D::getBarcodePNG($lims_sale_data->reference_no, 'C128') . '" alt="barcode" />'; ?>
                            @endif
                            <br>
                            @if (!empty($zatcaInvoice) || $showField('show_qr_code'))
                                <?php echo '<img class="receipt-qrcode" style="margin-top:10px;" src="data:image/png;base64,' . DNS2D::getBarcodePNG($qrText, 'QRCODE') . '" alt="QRcode" />'; ?>
                            @endif
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <script type="text/javascript">
        try { localStorage.removeItem('customer_display_data_array'); } catch (e) {} // never clear the POS offline-sale queue

        function auto_print() {
            window.print();
        }
        //setTimeout(auto_print, 1000);
    </script>

</body>

</html>
