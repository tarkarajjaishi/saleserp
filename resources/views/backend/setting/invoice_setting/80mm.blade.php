<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ config('localization.direction', 'ltr') }}">
@php
    $show = json_decode($invoice_settings->show_column);
@endphp

<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <link rel="icon" type="image/png" href="{{ url('logo', gen_setting()->site_logo) }}" />
    <title>{{ gen_setting()->site_title }}</title>
    <meta name="description" content="">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="all,follow">
    <link rel="stylesheet" href="{{ global_asset('css/omr-symbol.css') }}" type="text/css">

    <style type="text/css">
        * {
            box-sizing: border-box;
            font-size: 14px;
            line-height: 24px;
            font-family: 'SalePro OMR', 'Ubuntu', sans-serif;
            text-transform: capitalize;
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
                font-size: 11px; /* Slightly smaller base font */
                line-height: 14px; /* Squeezes wrapped text lines closer together */
            }

            td, th {
                padding: 2px 1mm; /* Preserve a thermal-printer-safe inner gutter. */
            }

            /* Target secondary information specifically */
            small, .metadata {
                font-size: 9px !important;
                line-height: 11px !important;
                display: block; /* Forces a tight stack */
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
                    <td><a href="{{ $url }}" class="btn btn-info"><i class="ti ti-arrow-left"></i>
                            {{ __('db.Back') }}</a> </td>
                    <td><button onclick="window.print();" class="btn btn-primary"><i class="ti ti-printer"></i>
                            {{ __('db.print') }}</button></td>
                </tr>
            </table>
            <br>
        </div>

        <div id="receipt-data">
            @if (!empty($zatcaInvoice))
                @include('backend.setting.invoice_setting.zatca_seller')
            @elseif (isset($show->show_warehouse_info) && $show->show_warehouse_info == 1)
                <div class="centered">

                    @if (gen_setting()->site_logo || $invoice_settings->company_logo)
                    <img src="{{ $invoice_settings->company_logo ? url('invoices', $invoice_settings->company_logo) : url('logo', gen_setting()->site_logo) }}"
                            height="{{ $invoice_settings->logo_height ?? 'auto' }}" width="{{ $invoice_settings->logo_width ?? 'auto' }}" style="margin:5px 0;">
                    @endif

                    <h2 style="margin: 0 0 5px">{{ gen_setting()->company_name ?? $lims_biller_data->company_name }}</h2>

                    <p style="margin: 0 0 5px">@if (filled($lims_warehouse_data->address)){{ __('db.Address') }} : {{ $lims_warehouse_data->address }}@endif
                        @if (filled($lims_warehouse_data->phone))<br>{{ __('db.Phone Number') }}: {{ $lims_warehouse_data->phone }}@endif
                        @if (gen_setting()->vat_registration_number && isset($show->show_vat_registration_number) && $show->show_vat_registration_number == 1)
                        <br>{{__('db.VAT Number')}}: {{gen_setting()->vat_registration_number}}
                        @endif
                    </p>
                </div>
            @endif
            <p>{{ __('db.date') }}:
                @if (isset($show->active_date_format) && $show->active_date_format == 1)
                {{ Carbon\Carbon::parse($lims_sale_data->created_at)->format($invoice_settings->invoice_date_format) }}
                @else
                    {{ $lims_sale_data->created_at }}
                @endif
                <br>
                @if (isset($show->show_ref_number) && $show->show_ref_number == 1)
                {{ __('db.reference') }}: {{ $lims_sale_data->reference_no }}<br>
                @endif

                @if (!empty($zatcaInvoice))
                    @include('backend.setting.invoice_setting.zatca_buyer')
                @elseif (isset($show->show_customer_name) && $show->show_customer_name == 1)
                {{ __('db.customer') }}: {{ $lims_customer_data->name }}<br>

                @if(isset($lims_customer_data->tax_no))
                {{__('db.Tax Number')}}: {{ $lims_customer_data->tax_no }}<br>
                @endif

                @endif

                @if ($lims_sale_data->table_id)
                    <br>{{ __('db.table') }}: {{ $lims_sale_data->table->name }}
                    <br>{{ __('db.Queue') }}: {{ $lims_sale_data->queue }}
                @endif
                <?php
                foreach ($sale_custom_fields as $key => $fieldName) {
                    $field_name = str_replace(' ', '_', strtolower($fieldName));
                    echo '<br>' . $fieldName . ': ' . $lims_sale_data->$field_name;
                }
                foreach ($customer_custom_fields as $key => $fieldName) {
                    $field_name = str_replace(' ', '_', strtolower($fieldName));
                    echo '<br>' . $fieldName . ': ' . $lims_customer_data->$field_name;
                }
                ?>

            </p>
            <table class="table-data">
                <tbody>
                    <tr>
                        <td class="centered" colspan="3">
                            @if (isset($invoice_settings->header_text))
                                {!! $invoice_settings->header_text !!}                           
                            @endif
                        </td>
                    </tr>

                    @foreach ($line_items as $key => $item)
                        @if (isset($show->show_description) && $show->show_description == 1 )
                            <tr class="receipt-item-row" style="border-top: 1px dotted #999">
                                <td colspan="3" class="receipt-item-cell">
                                    <strong class="receipt-product-name">{!! $item->product_name !!}</strong>
                                    @if (!empty($item->variant_name))
                                        <span class="metadata">{{ \App\Localization\WidgetTranslations::label('Variant') }}: {{ $item->variant_name }}</span>
                                    @endif

                                    @if ($item->imei_number)
                                        <span class="metadata">{{ trans('IMEI') }}: {{ $item->imei_number }}</span>
                                    @endif

                                    @if ($item->warranty_duration)
                                        <span class="metadata">{{ \App\Localization\WidgetTranslations::label('Warranty') }}: {{ $item->warranty_duration }} (Exp: {{ $item->warranty_end }})
                                            @if ($item->guarantee_duration)
                                                | Guarantee: {{ $item->guarantee_duration }} (Exp: {{ $item->guarantee_end }})
                                            @endif
                                        </span>
                                    @elseif ($item->guarantee_duration)
                                        <span class="metadata">{{ \App\Localization\WidgetTranslations::label('Guarantee') }}: {{ $item->guarantee_duration }} (Exp: {{ $item->guarantee_end }})</span>
                                    @endif

                                    @if (!empty($item->topping_names))
                                        <span class="metadata">+ Toppings: {{ implode(', ', $item->topping_names) }}</span>
                                    @endif

                                    @foreach ($item->custom_fields as $fieldName => $fieldValue)
                                        @if ($fieldValue)
                                            <span class="metadata">{{ $fieldName . ': ' . $fieldValue }}</span>
                                        @endif
                                    @endforeach
                                    
                                    @include('backend.setting.invoice_setting.partials.item_pricing')
                                </td>
                            </tr>
                        @endif
                    @endforeach

                    <!-- <tfoot> -->
                    <tr>
                        <td colspan="3" class="receipt-summary-cell">
                            <div class="receipt-summary-line">
                                <strong class="receipt-summary-label">@if (!empty($receipt_fiscal_snapshot))
                                {{ __('db.Total Before Tax') }}
                            @else
                                {{ __('db.receipt_after_item_discounts') }}
                                @if ($lims_sale_data->total_tax || $lims_sale_data->order_tax)
                                    <div class="receipt-secondary">{{ __('db.Total Before Tax') }}</div>
                                @endif
                            @endif</strong>
                                <strong class="receipt-summary-amount">{{ format_currency($lims_sale_data->total_price - $lims_sale_data->total_tax - (!empty($receipt_fiscal_snapshot) ? $lims_sale_data->order_tax : 0), $lims_sale_data->currency->symbol ?? $lims_sale_data->currency->code ?? '$') }}</strong>
                            </div>
                        </td>
                    </tr>
                    @if (gen_setting()->invoice_format == 'gst' && gen_setting()->state == 1)
                        <tr>
                        <td colspan="3" class="receipt-summary-cell">
                            <div class="receipt-summary-line">
                                <span class="receipt-summary-label">IGST</span>
                                <span class="receipt-summary-amount">{{format_currency($total_product_tax, $lims_sale_data->currency->symbol ?? $lims_sale_data->currency->code ?? '$') }}</span>
                            </div>
                        </td>
                    </tr>
                    @elseif(gen_setting()->invoice_format == 'gst' && gen_setting()->state == 2)
                        <tr>
                        <td colspan="3" class="receipt-summary-cell">
                            <div class="receipt-summary-line">
                                <span class="receipt-summary-label">SGST</span>
                                <span class="receipt-summary-amount">@php $total_product_tax_amount = ((float) ($total_product_tax / 2)) @endphp
                                {{format_currency($total_product_tax_amount, $lims_sale_data->currency->symbol ?? $lims_sale_data->currency->code ?? '$') }}</span>
                            </div>
                        </td>
                    </tr>
                        <tr>
                        <td colspan="3" class="receipt-summary-cell">
                            <div class="receipt-summary-line">
                                <span class="receipt-summary-label">CGST</span>
                                <span class="receipt-summary-amount">@php $total_product_tax_amount = ((float) ($total_product_tax / 2)) @endphp
                                {{format_currency($total_product_tax_amount, $lims_sale_data->currency->symbol ?? $lims_sale_data->currency->code ?? '$') }}</span>
                            </div>
                        </td>
                    </tr>
                    @else
                        <tr>
                        <td colspan="3" class="receipt-summary-cell">
                            <div class="receipt-summary-line">
                                <strong class="receipt-summary-label">{{ __('db.Tax') }}</strong>
                                <strong class="receipt-summary-amount">{{ format_currency($lims_sale_data->total_tax + $lims_sale_data->order_tax, $lims_sale_data->currency->symbol ?? $lims_sale_data->currency->code ?? '$') }}</strong>
                            </div>
                        </td>
                    </tr>
                    @endif 
                    @if (empty($receipt_fiscal_snapshot) && gen_setting()->invoice_format == 'gst' && in_array((int) gen_setting()->state, [1, 2], true) && $lims_sale_data->order_tax)
                        <tr>
                            <td colspan="3" class="receipt-summary-cell">
                                <div class="receipt-summary-line">
                                    <strong class="receipt-summary-label">@include('backend.setting.invoice_setting.partials.discount_label', ['receiptLabelKey' => 'db.Order Tax'])</strong>
                                    <strong class="receipt-summary-amount">{{ format_currency($lims_sale_data->order_tax, $lims_sale_data->currency->symbol ?? $lims_sale_data->currency->code ?? '$') }}</strong>
                                </div>
                            </td>
                        </tr>
                    @endif
                    @if ($lims_sale_data->order_discount && empty($receipt_invoice_discounts_allocated))
                        <tr>
                        <td colspan="3" class="receipt-summary-cell">
                            <div class="receipt-summary-line">
                                <strong class="receipt-summary-label">{{ __('db.Order Discount') }}</strong>
                                <strong class="receipt-summary-amount">{{format_currency($lims_sale_data->order_discount, $lims_sale_data->currency->symbol ?? $lims_sale_data->currency->code ?? '$') }}</strong>
                            </div>
                        </td>
                    </tr>
                    @endif
                    @if ($lims_sale_data->coupon_discount && empty($receipt_invoice_discounts_allocated))
                        <tr>
                        <td colspan="3" class="receipt-summary-cell">
                            <div class="receipt-summary-line">
                                <strong class="receipt-summary-label">{{ __('db.Coupon Discount') }}</strong>
                                <strong class="receipt-summary-amount">{{format_currency($lims_sale_data->coupon_discount, $lims_sale_data->currency->symbol ?? $lims_sale_data->currency->code ?? '$') }}</strong>
                            </div>
                        </td>
                    </tr>
                    @endif
                    @if ($lims_sale_data->shipping_cost)
                        <tr>
                        <td colspan="3" class="receipt-summary-cell">
                            <div class="receipt-summary-line">
                                <strong class="receipt-summary-label">{{ __('db.Shipping Cost') }}</strong>
                                <strong class="receipt-summary-amount">{{format_currency($lims_sale_data->shipping_cost, $lims_sale_data->currency->symbol ?? $lims_sale_data->currency->code ?? '$') }}</strong>
                            </div>
                        </td>
                    </tr>
                    @endif
                    <tr>
                        <td colspan="3" class="receipt-summary-cell">
                            <div class="receipt-summary-line">
                                <strong class="receipt-summary-label">{{ !empty($return_summary['has_returns']) ? __('db.Original Total') : __('db.grand total') }}</strong>
                                <strong class="receipt-summary-amount">{{format_currency($lims_sale_data->grand_total, $lims_sale_data->currency->symbol ?? $lims_sale_data->currency->code ?? '$') }}</strong>
                            </div>
                        </td>
                    </tr>
                    @if (!empty($return_summary['has_returns']))
                        @foreach($return_summary['returns'] as $ret)
                            <tr>
                        <td colspan="3" class="receipt-summary-cell">
                            <div class="receipt-summary-line">
                                <strong class="receipt-summary-label" style="font-size:11px; color:#a94442;">{{ __('db.Return') }}: {{ $ret['reference_no'] }}</strong>
                                <strong class="receipt-summary-amount" style="color:#a94442;">- {{ format_currency($ret['returned_amount'], $lims_sale_data->currency->symbol ?? '$') }}</strong>
                            </div>
                        </td>
                    </tr>
                        @endforeach
                        <tr>
                        <td colspan="3" class="receipt-summary-cell">
                            <div class="receipt-summary-line">
                                <strong class="receipt-summary-label" style="font-weight:bold;">{{ __('db.Net Total') }}</strong>
                                <strong class="receipt-summary-amount" style="font-weight:bold;">{{format_currency($return_summary['net_grand_total'], $lims_sale_data->currency->symbol ?? '$') }}</strong>
                            </div>
                        </td>
                    </tr>
                    @endif
                    @if (($return_summary['remaining_due'] ?? ($lims_sale_data->grand_total - $lims_sale_data->paid_amount)) > 0)
                        <tr>
                        <td colspan="3" class="receipt-summary-cell">
                            <div class="receipt-summary-line">
                                <strong class="receipt-summary-label">{{ __('db.Due') }}</strong>
                                <strong class="receipt-summary-amount">{{format_currency($return_summary['remaining_due'] ?? ($lims_sale_data->grand_total - $lims_sale_data->paid_amount), $lims_sale_data->currency->symbol ?? $lims_sale_data->currency->code ?? '$') }}</strong>
                            </div>
                        </td>
                    </tr>
                    @endif
                    @if ($totalDue && isset($show->hide_total_due) && $lims_customer_data->type != 'walkin')
                        @if (!$show->hide_total_due)
                        @if ($totalDue > 0)
                        <tr>
                        <td colspan="3" class="receipt-summary-cell">
                            <div class="receipt-summary-line">
                                <strong class="receipt-summary-label">{{ $prevDue < 0 ? __('db.receipt_credit_balance') : __('db.Previous Due') }}</strong>
                                <strong class="receipt-summary-amount">{{format_currency(abs($prevDue), $lims_sale_data->currency->symbol ?? $lims_sale_data->currency->code ?? '$') }}</strong>
                            </div>
                        </td>
                    </tr>
                        <tr>
                        <td colspan="3" class="receipt-summary-cell">
                            <div class="receipt-summary-line">
                                <strong class="receipt-summary-label">{{ __('db.Total Due') }}</strong>
                                <strong class="receipt-summary-amount">{{format_currency($totalDue, $lims_sale_data->currency->symbol ?? $lims_sale_data->currency->code ?? '$') }}</strong>
                            </div>
                        </td>
                    </tr>
                        @else
                        <tr>
                            <td colspan="3" class="receipt-summary-cell">
                                <div class="receipt-summary-line">
                                    <strong class="receipt-summary-label">{{ __('db.receipt_credit_balance') }}</strong>
                                    <strong class="receipt-summary-amount">{{format_currency(abs($totalDue), $lims_sale_data->currency->symbol ?? $lims_sale_data->currency->code ?? '$') }}</strong>
                                </div>
                            </td>
                        </tr>
                        @endif
                        @endif
                    @endif
                    @include('backend.setting.invoice_setting.partials.savings')
                    <tr>
                        @if (isset($show->show_in_words) && $show->show_in_words == 1)
                            @if (gen_setting()->currency_position == 'prefix')
                                <th class="centered" colspan="3">{{ __('db.In Words') }}:
                                    <span>{{ $currency_code }}</span>
                                    <span>{{ str_replace('-', ' ', $numberInWords) }}</span>
                                </th>
                            @else
                                <th class="centered" colspan="3">{{ __('db.In Words') }}:
                                    <span>{{ str_replace('-', ' ', $numberInWords) }}</span>
                                    <span>{{ $currency_code }}</span>
                                </th>
                            @endif
                        @endif
                    </tr>
                    @if($installment_info)
                    <tr>
                        <td colspan="3" style="border: 1px dotted #999; padding: 5px;">
                            <p style="text-align: center; margin: 0; font-weight: bold; border-bottom: 1px dotted #999;">{{ \App\Localization\WidgetTranslations::label('INSTALMENT SALE') }}</p>
                            <p style="margin: 2px 0;">{{ \App\Localization\WidgetTranslations::label('Plan') }}: {{ $installment_info->plan->name }}</p>
                            <p style="margin: 2px 0;">{{ \App\Localization\WidgetTranslations::label('Duration') }}: {{ $installment_info->plan->months }} Mo</p>
                            <p style="margin: 2px 0;">{{ \App\Localization\WidgetTranslations::label('Add. Amt') }}: {{ format_currency($installment_info->plan->additional_amount, $lims_sale_data->currency->symbol ?? $lims_sale_data->currency->code ?? '$') }}</p>
                            <p style="margin: 2px 0;">{{ \App\Localization\WidgetTranslations::label('Down Pay') }}: {{ format_currency($installment_info->plan->down_payment, $lims_sale_data->currency->symbol ?? $lims_sale_data->currency->code ?? '$') }}</p>
                            <p style="margin: 2px 0; font-weight: bold;">{{ \App\Localization\WidgetTranslations::label('Paid') }}: {{ $installment_info->paid }}/{{ $installment_info->total }} Instalments</p>
                            @if($installment_info->next)
                            <p style="margin: 2px 0;">{{ \App\Localization\WidgetTranslations::label('Next Due') }}: {{ \Carbon\Carbon::parse($installment_info->next->payment_date)->format('d M Y') }}</p>
                            @endif
                        </td>
                    </tr>
                    @endif

                    @if (isset($show->show_paid_info) && $show->show_paid_info == 1)
                        @foreach ($lims_payment_data as $payment_data)
                            @include('backend.setting.invoice_setting.partials.payment')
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
                                @if (isset($show->show_biller_info) && $show->show_biller_info == 1)
                                {{ __('db.Served By') }}: {{ $lims_bill_by['name'] }} - ({{ $lims_bill_by['user_name'] }})
                                @endif
                            </small><br>
                            @if (isset($show->show_footer_text) && $show->show_footer_text == 1)
                                @if ($invoice_settings->footer_text)
                                {!! $invoice_settings->footer_text !!}
                                @else
                                <strong>{{ __('db.thank_you_for_shopping') }}</strong>
                                @endif                            
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td class="centered" colspan="3">
                            @if (isset($show->show_barcode) && $show->show_barcode == 1)
                                <?php echo '<img class="receipt-barcode" style="margin-top:10px;" src="data:image/png;base64,' . DNS1D::getBarcodePNG($lims_sale_data->reference_no, 'C128') . '" alt="barcode" />'; ?>
                            @endif
                            <br>
                            @if (!empty($zatcaInvoice) || (isset($show->show_qr_code) && $show->show_qr_code == 1))
                                <?php echo '<img class="receipt-qrcode" style="margin-top:10px;" src="data:image/png;base64,' . DNS2D::getBarcodePNG($qrText, 'QRCODE') . '" alt="QRcode" />'; ?>
                            @endif
                        </td>
                    </tr>
                </tbody>
            </table>
            <!-- <div class="centered" style="margin:30px 0 50px">
            <small>{{ __('db.Invoice Generated By') }} {{ gen_setting()->site_title }}.
            {{ __('db.Developed By') }} LionCoders</strong></small>
        </div> -->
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
