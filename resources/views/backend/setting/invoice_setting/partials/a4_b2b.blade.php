@php
    $show = json_decode($invoice_settings->show_column ?? '{}');
    $symbol = $lims_sale_data->currency->symbol ?? $lims_sale_data->currency->code ?? '$';
    $color = !empty($show->active_primary_color) && !empty($invoice_settings->primary_color)
        ? $invoice_settings->primary_color : '#263f73';
    $sellerName = !empty($zatcaInvoice) ? $zatcaInvoice['seller_name']
        : (filled($lims_biller_data?->company_name) ? $lims_biller_data->company_name : ($lims_biller_data?->name ?: gen_setting()->company_name));
    $sellerAddress = !empty($zatcaInvoice) ? $zatcaInvoice['seller_address']
        : (filled($lims_biller_data?->address) ? $lims_biller_data->address : ($lims_warehouse_data?->address ?? ''));
    $sellerTaxId = ($lims_biller_data->vat_number ?? null) ?: gen_setting()->vat_registration_number;
    $buyerName = !empty($zatcaInvoice) && !empty($zatcaInvoice['buyer'])
        ? $zatcaInvoice['buyer']['name'] : ($lims_customer_data->company_name ?: $lims_customer_data->name);
    $due = $return_summary['remaining_due'] ?? max(0, (float) $lims_sale_data->grand_total - (float) $lims_sale_data->paid_amount);
    $bank = $invoice_settings->getExtraData();
@endphp
<!doctype html>
<html lang="{{ $bilingual ? 'en' : app()->getLocale() }}" dir="ltr">
<head>
    <meta charset="utf-8">
    <title>{{ $lims_sale_data->reference_no }} - B2B Invoice</title>
    <style>
        body{font-family:'Segoe UI',Tahoma,Arial,sans-serif;color:#17233c;margin:0;background:#f3f5f9;font-size:12px}
        .toolbar{max-width:210mm;margin:12px auto}.toolbar button{padding:8px 16px;cursor:pointer}
        .sheet{box-sizing:border-box;width:210mm;min-height:297mm;margin:0 auto 20px;padding:15mm;background:white;box-shadow:0 2px 12px #ccd2dd}
        .brand{display:flex;justify-content:space-between;gap:20px;align-items:flex-start;border-bottom:3px solid {{ $color }};padding-bottom:12px}
        .brand img{max-width:130px;max-height:70px;object-fit:contain}.brand h1{font-size:22px;margin:0;color:{{ $color }}}
        .title{text-align:center;font-size:19px;font-weight:700;letter-spacing:.04em;margin:20px 0 14px}
        .columns{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:12px}.panel{border:1px solid #c9d2e2;min-width:0;overflow-wrap:anywhere}
        .panel h2{font-size:12px;margin:0;background:#e9eef7;padding:7px 9px;color:{{ $color }}}
        .panel-body{padding:8px 9px;line-height:1.65}.row{display:flex;gap:8px;justify-content:space-between;border-bottom:1px dotted #dce2eb;padding:3px 0}.row:last-child{border:0}.label{font-weight:600}.value{text-align:right;overflow-wrap:anywhere}
        .meta{display:grid;grid-template-columns:1fr 1fr;gap:0 16px;margin:12px 0 18px}.meta .row{min-height:21px}
        table.items{width:100%;border-collapse:collapse;table-layout:fixed}table.items th,table.items td{border:1px solid #c9d2e2;padding:6px 5px;vertical-align:top;overflow-wrap:anywhere}
        table.items th{background:{{ $color }};color:white;text-align:center;font-size:11px}table.items td.num{text-align:right;white-space:nowrap;direction:ltr;unicode-bidi:isolate}table.items td.center{text-align:center}
        .summary{width:50%;margin:15px 0 0 auto}.summary .row{border-bottom:1px solid #dce2eb;padding:5px}.summary .grand{background:#e9eef7;font-weight:700;color:{{ $color }}}
        .note{margin-top:12px;overflow-wrap:anywhere}.fiscal-qr{margin-top:14px;text-align:center}.fiscal-qr img{width:125px;height:125px}
        .footer{margin-top:18px;border-top:2px solid {{ $color }};padding-top:8px;color:#526177}.ar{direction:rtl;unicode-bidi:isolate;font-weight:600}.number{direction:ltr;unicode-bidi:isolate;display:inline-block}
        @media print{@page{size:A4;margin:0}body{background:white}.toolbar{display:none}.sheet{margin:0;padding:12mm;box-shadow:none;width:210mm;min-height:0}.panel,.meta,.summary,.fiscal-qr,.invoice-signature-section{break-inside:avoid}thead{display:table-header-group}tr{break-inside:avoid}}
    </style>
</head>
<body>
    <div class="toolbar"><button type="button" onclick="window.print()">{{ $bilingual ? 'Print / طباعة' : 'Print' }}</button></div>
    <main class="sheet">
        <header class="brand">
            <div>
                <h1>{{ $sellerName }}</h1>
                @if(filled($sellerAddress))<div>{{ $sellerAddress }}</div>@endif
                @if(empty($zatcaInvoice) && filled($lims_biller_data->phone_number ?? null))<div>{{ $lims_biller_data->phone_number }}</div>@endif
            </div>
            @if(empty($zatcaInvoice) && $invoice_settings->company_logo)
                <img src="{{ url('invoices', $invoice_settings->company_logo) }}" alt="Company logo">
            @endif
        </header>
        <div class="title">{{ $bilingual ? 'TAX INVOICE / فاتورة ضريبية' : 'TAX INVOICE' }}</div>
        <section class="columns">
            <div class="panel"><h2>{{ $bilingual ? 'Seller / البائع' : 'Seller' }}</h2><div class="panel-body">
                @if(!empty($zatcaInvoice))
                    @include('backend.setting.invoice_setting.zatca_seller')
                @else
                    <strong>{{ $sellerName }}</strong><br>
                    {{ $sellerAddress }}<br>
                    @if(filled($lims_biller_data->city ?? null)){{ $lims_biller_data->city }}@endif
                    @if(filled($lims_biller_data->country ?? null)), {{ $lims_biller_data->country }}@endif
                    @if(filled($sellerTaxId))<br>{{ $bilingual ? 'VAT No. / الرقم الضريبي' : 'Tax ID' }}: <span class="number">{{ $sellerTaxId }}</span>@endif
                @endif
            </div></div>
            <div class="panel"><h2>{{ $bilingual ? 'Buyer / المشتري' : 'Buyer' }}</h2><div class="panel-body">
                @if(!empty($zatcaInvoice))
                    @include('backend.setting.invoice_setting.zatca_buyer')
                @else
                    <strong>{{ $buyerName }}</strong><br>
                    {{ $lims_customer_data->address }}@if(filled($lims_customer_data->city)), {{ $lims_customer_data->city }}@endif
                    @if(filled($lims_customer_data->postal_code ?? null)) {{ $lims_customer_data->postal_code }}@endif
                    @if(filled($lims_customer_data->country ?? null)), {{ $lims_customer_data->country }}@endif
                    @if(filled($lims_customer_data->tax_no))<br>{{ $bilingual ? 'VAT No. / الرقم الضريبي' : 'Tax ID' }}: <span class="number">{{ $lims_customer_data->tax_no }}</span>@endif
                    @if(filled($lims_customer_data->zatca_registration_number))<br>{{ $bilingual ? 'Registration / السجل التجاري' : 'Registration' }}: <span class="number">{{ $lims_customer_data->zatca_registration_number }}</span>@endif
                @endif
            </div></div>
        </section>
        <section class="meta">
            <div class="row"><span class="label">{{ $bilingual ? 'Invoice No. / رقم الفاتورة' : 'Invoice No.' }}</span><span class="value number">{{ $lims_sale_data->reference_no }}</span></div>
            <div class="row"><span class="label">{{ $bilingual ? 'Invoice Date / تاريخ الفاتورة' : 'Invoice Date' }}</span><span class="value number">{{ \Carbon\Carbon::parse($lims_sale_data->created_at)->format('Y-m-d') }}</span></div>
            @if(filled($lims_sale_data->due_date))<div class="row"><span class="label">{{ $bilingual ? 'Due Date / تاريخ الاستحقاق' : 'Due Date' }}</span><span class="value number">{{ \Carbon\Carbon::parse($lims_sale_data->due_date)->format('Y-m-d') }}</span></div>@endif
            @foreach($sale_custom_fields as $fieldName)
                @php
                    $fieldKey = str_replace(' ', '_', strtolower($fieldName));
                    $fieldValue = $lims_sale_data->$fieldKey ?? null;
                @endphp
                @if(filled($fieldValue))<div class="row"><span class="label">{{ $fieldName }}</span><span class="value">{{ $fieldValue }}</span></div>@endif
            @endforeach
        </section>
        <table class="items"><thead><tr>
            <th style="width:4%">#</th><th style="width:9%">{{ $bilingual ? 'Code / الرمز' : 'Code' }}</th>
            <th style="width:30%">{{ $bilingual ? 'Description / الوصف' : 'Description' }}</th>
            <th style="width:7%">{{ $bilingual ? 'Qty / الكمية' : 'Qty' }}</th>
            <th style="width:7%">{{ $bilingual ? 'Unit / الوحدة' : 'Unit' }}</th>
            <th style="width:13%">{{ $bilingual ? 'Unit Price / سعر الوحدة' : 'Unit Price' }}</th>
            <th style="width:8%">{{ $bilingual ? 'Tax % / الضريبة' : 'Tax %' }}</th>
            <th style="width:10%">{{ $bilingual ? 'Tax Amt / مبلغ الضريبة' : 'Tax Amt' }}</th>
            <th style="width:12%">{{ $bilingual ? 'Total / الإجمالي' : 'Total' }}</th>
        </tr></thead><tbody>
            @forelse($line_items as $index => $item)
                <tr><td class="center">{{ $index + 1 }}</td><td>{{ $item->product_code ?? '' }}</td><td>{{ $item->product_name }}@if(filled($item->variant_name))<br><small>{{ $item->variant_name }}</small>@endif</td>
                    <td class="num">{{ $item->qty }}</td><td class="center">{{ $item->unit_code }}</td>
                    <td class="num">{{ format_currency($item->net_unit_price, $symbol) }}</td>
                    <td class="num">{{ $item->tax_rate }}%</td>
                    <td class="num">{{ format_currency($item->tax, $symbol) }}</td>
                    <td class="num">{{ format_currency($item->subtotal, $symbol) }}</td></tr>
            @empty
                <tr><td colspan="9" class="center">{{ $bilingual ? 'No items / لا توجد أصناف' : 'No items' }}</td></tr>
            @endforelse
        </tbody></table>
        <section class="summary">
            <div class="row"><span>{{ $bilingual ? 'Subtotal before tax / المجموع قبل الضريبة' : 'Subtotal before tax' }}</span><span class="number">{{ format_currency($lims_sale_data->total_price - $lims_sale_data->total_tax, $symbol) }}</span></div>
            <div class="row"><span>{{ $bilingual ? 'Tax / الضريبة' : 'Tax' }}</span><span class="number">{{ format_currency($lims_sale_data->total_tax + $lims_sale_data->order_tax, $symbol) }}</span></div>
            @if(($lims_sale_data->order_discount + $lims_sale_data->coupon_discount) > 0)<div class="row"><span>{{ $bilingual ? 'Invoice Discount / خصم الفاتورة' : 'Invoice Discount' }}</span><span class="number">{{ format_currency($lims_sale_data->order_discount + $lims_sale_data->coupon_discount, $symbol) }}</span></div>@endif
            @if($lims_sale_data->shipping_cost > 0)<div class="row"><span>{{ $bilingual ? 'Shipping / الشحن' : 'Shipping' }}</span><span class="number">{{ format_currency($lims_sale_data->shipping_cost, $symbol) }}</span></div>@endif
            <div class="row grand"><span>{{ $bilingual ? 'Grand Total / الإجمالي النهائي' : 'Grand Total' }}</span><span class="number">{{ format_currency($lims_sale_data->grand_total, $symbol) }}</span></div>
            <div class="row"><span>{{ $bilingual ? 'Paid / المدفوع' : 'Paid' }}</span><span class="number">{{ format_currency($lims_sale_data->paid_amount, $symbol) }}</span></div>
            <div class="row"><span>{{ $bilingual ? 'Balance Due / الرصيد المستحق' : 'Balance Due' }}</span><span class="number">{{ format_currency($due, $symbol) }}</span></div>
        </section>
        @if(collect($bank)->only(['bank_name', 'account_name', 'account_number', 'iban', 'swift_code'])->filter(fn ($value) => filled($value))->isNotEmpty())
            <section class="panel note"><h2>{{ $bilingual ? 'Payment Details / بيانات الدفع' : 'Payment Details' }}</h2><div class="panel-body">
                @foreach(['bank_name' => ['Bank Name', 'اسم البنك'], 'account_name' => ['Account Name', 'اسم الحساب'], 'account_number' => ['Account No.', 'رقم الحساب'], 'iban' => ['IBAN', 'آيبان'], 'swift_code' => ['SWIFT', 'سويفت']] as $field => [$english, $arabic])
                    @if(filled($bank[$field] ?? null))<div class="row"><span class="label">{{ $english }}@if($bilingual) / <span class="ar">{{ $arabic }}</span>@endif</span><span class="value number">{{ $bank[$field] }}</span></div>@endif
                @endforeach
            </div></section>
        @endif
        @if(!empty($return_summary['has_returns']))<p class="note">{{ $bilingual ? 'Linked returns / المرتجعات المرتبطة' : 'Linked returns' }}: {{ format_currency($return_summary['total_returned_amount'], $symbol) }}</p>@endif
        @if(filled($lims_sale_data->payment_note ?? null))<p class="note"><strong>{{ $bilingual ? 'Payment Note / ملاحظة الدفع' : 'Payment Note' }}:</strong> {{ $lims_sale_data->payment_note }}</p>@endif
        @if(filled($lims_sale_data->sale_note ?? null))<p class="note"><strong>{{ $bilingual ? 'Notes / ملاحظات' : 'Notes' }}:</strong> {{ $lims_sale_data->sale_note }}</p>@endif
        @include('backend.setting.invoice_setting.partials.signature', ['invoice_settings' => $invoice_settings, 'lims_sale_data' => $lims_sale_data, 'layout' => 'a4'])
        @if(!empty($zatcaInvoice) && filled($qrText))<div class="fiscal-qr"><img src="data:image/png;base64,{{ DNS2D::getBarcodePNG($qrText, 'QRCODE') }}" alt="ZATCA QR code"></div>@endif
        @if(!empty($show->show_footer_text) && filled($invoice_settings->footer_text))<footer class="footer">{{ $invoice_settings->footer_text }}</footer>@endif
    </main>
</body>
</html>
