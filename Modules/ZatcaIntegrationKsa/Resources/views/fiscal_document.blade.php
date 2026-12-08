<!doctype html>
@php
    $paper = in_array($paper ?? 'a4', ['a4', '80mm', '58mm'], true) ? ($paper ?? 'a4') : 'a4';
    $b2bA4 = $paper === 'a4' && $document->invoice_subtype === 'standard';
@endphp
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>{{ $document->document_type === 'credit_note' ? 'Credit Note' : 'Tax Invoice' }} {{ $document->invoice_number }}</title>
    <style>
        body{font-family:Arial,sans-serif;color:#172033;margin:0;background:#f5f7fa}.bar{padding:16px;text-align:center}.bar a,.bar button{padding:9px 14px;margin:0 4px;border-radius:5px;border:1px solid #7456c8;background:#fff;color:#5d3eb4;font-weight:bold;text-decoration:none}.sheet{background:#fff;max-width:800px;margin:0 auto 30px;padding:36px;box-shadow:0 1px 5px #ccd2dc}.test{border:2px solid #a76500;padding:9px;font-weight:bold;color:#7a4d00;margin-bottom:16px}.heading{display:flex;justify-content:space-between;gap:24px;border-bottom:2px solid #7456c8;padding-bottom:14px}.heading h1{margin:0;font-size:24px}.muted{color:#596579;font-size:13px}.party{display:grid;grid-template-columns:1fr 1fr;gap:24px;margin:22px 0}.party div{overflow-wrap:anywhere}.table{width:100%;border-collapse:collapse}.table th,.table td{border:1px solid #c8ced8;padding:8px;text-align:right}.table th:nth-child(2),.table td:nth-child(2){text-align:left}.table th{background:#f0edfc}.totals{margin-left:auto;width:320px;margin-top:16px}.totals div{display:flex;justify-content:space-between;padding:6px;border-bottom:1px solid #dbe0e8}.qr{text-align:center;margin-top:22px}.qr img{width:160px;height:160px;max-width:100%;image-rendering:auto}.notice{margin-top:20px;padding:10px;background:#eef6f2;color:#245b45;font-size:13px}@media print{body{background:#fff}.bar{display:none}.sheet{box-shadow:none;margin:0;max-width:none;padding:0}.test{border-color:#777;color:#222}}
        .bar form{display:inline-flex;align-items:center;gap:8px;flex-wrap:wrap;margin-top:8px}.bar select{padding:8px}.sheet{box-sizing:border-box;overflow-wrap:anywhere}.qr img{height:auto}.thermal-lines{display:none}.line-values{display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap}.thermal-line{padding:8px 0;border-bottom:1px dashed #999}
        @if($b2bA4)
        .sheet{border-top:4px solid #263f73}.heading{border-bottom-color:#263f73}.heading h1{color:#263f73}.party>div{border:1px solid #c8d3e4;padding:12px;background:#fafbfe}.table th{background:#e9eef7;color:#263f73}.totals div{flex-wrap:wrap}.totals small{flex-basis:100%;text-align:left}.totals div:last-child{background:#e9eef7;color:#263f73;font-weight:bold}.ar{direction:rtl;unicode-bidi:isolate;display:inline-block}.ltr{direction:ltr;unicode-bidi:isolate;display:inline-block}
        @endif
        @if($paper !== 'a4')
        .sheet{width:{{ $paper === '80mm' ? '72mm' : '50mm' }};max-width:100%;padding:3mm;font-size:11px}.heading{display:block}.heading h1{font-size:17px;margin-bottom:8px}.party{display:block;margin:12px 0}.party>div{margin:10px 0}.muted{font-size:10px}.table{display:none}.thermal-lines{display:block}.totals{width:100%;font-size:11px}.qr img{width:{{ $paper === '80mm' ? '42mm' : '38mm' }};max-width:100%}.notice{font-size:10px;padding:5px}.test{padding:5px;font-size:11px}
        @media print{@page{size:auto;margin:0}.sheet{width:{{ $paper === '80mm' ? '72mm' : '50mm' }};max-width:100%;margin:0 auto;padding:2mm}}
        @else
        @media print{@page{size:A4;margin:12mm}}
        @endif
        @media print{.heading,.party,.thermal-line,.totals,.qr,tr{break-inside:avoid}thead{display:table-header-group}}
    </style>
</head>
<body>
    <div class="bar"><a href="{{ route('zatca.ksa.documents') }}">Back to log</a><button type="button" onclick="window.print()">Print</button>
        <form method="get" action="{{ route('zatca.ksa.documents.print', $document) }}"><label for="paper">Paper size</label><select id="paper" name="paper">@foreach(['a4' => 'A4', '80mm' => '80 mm', '58mm' => '58 mm'] as $value => $label)<option value="{{ $value }}" @selected($paper === $value)>{{ $label }}</option>@endforeach</select><button type="submit">Apply</button></form>
        <p class="muted">Choose the same paper size in your printer settings. Use 100% scale and disable browser headers and footers. Check the QR scans on a printed sample.</p>
    </div>
    <main class="sheet">
        @if($seller['is_test'])<div class="test">{{ strtoupper($seller['environment']) }} — TEST ONLY / للاختبار فقط<br>Not a real tax invoice</div>@endif
        <div class="heading"><div>@if($b2bA4)<strong>{{ $seller['seller_name'] }}</strong><br>@endif<h1>{{ $document->document_type === 'credit_note' ? 'Credit Note / إشعار دائن' : 'Tax Invoice / فاتورة ضريبية' }}</h1><div class="muted">{{ $document->invoice_subtype === 'standard' ? 'Standard / B2B' : 'Simplified / B2C' }}</div></div><div><strong>{{ $document->invoice_number }}</strong><br><span class="muted">ICV: {{ $document->icv }}<br>Issued / تاريخ الإصدار: <span class="ltr">{{ $snapshot['issue_at'] ?? $document->created_at->format('Y-m-d H:i:s') }}</span></span></div></div>
        <section class="party"><div><strong>Seller / البائع</strong><br>{{ $seller['seller_name'] }}<br>{{ $seller['seller_address'] }}<br>VAT: {{ $seller['seller_vat'] }}<br>Registration: {{ $seller['seller_registration'] }}</div><div><strong>Customer / العميل</strong><br>@if(!empty($snapshot['buyer'])){{ $snapshot['buyer']['name'] }}<br>{{ data_get($snapshot,'buyer.address.street') }}, {{ data_get($snapshot,'buyer.address.building') }}, {{ data_get($snapshot,'buyer.address.additional_number') }}, {{ data_get($snapshot,'buyer.address.district') }}, {{ data_get($snapshot,'buyer.address.city') }}, {{ data_get($snapshot,'buyer.address.postal_code') }}, {{ data_get($snapshot,'buyer.address.country') }}<br>VAT: {{ data_get($snapshot,'buyer.vat_number') }}<br>Registration: {{ data_get($snapshot,'buyer.registration_number') }}@else Walk-in / individual customer @endif</div></section>
        @if($document->document_type === 'credit_note')<p><strong>Original invoice:</strong> {{ $snapshot['original_invoice_number'] ?? '—' }}<br><strong>Reason:</strong> {{ $snapshot['reason'] ?? '—' }}</p>@endif
        @if(in_array($snapshot['schema_version'] ?? null, [4, 5, 6, 7, 8, 9], true))
        <section aria-label="VAT categories" class="muted">
            @foreach($amounts['vat_breakdown'] as $group)
            <p><strong>{{ ['S' => 'Standard', 'Z' => 'Zero rated', 'E' => 'Exempt', 'O' => 'Outside scope'][$group['tax']['category']] }} ({{ $group['tax']['rate'] }}%)</strong>
                — Net: {{ $group['taxable_amount'] }} SAR; VAT: {{ $group['vat_amount'] }} SAR
                @if($group['tax']['reason_code'])<br>{{ $group['tax']['reason_code'] }} — {{ $group['tax']['reason_text'] }}@endif</p>
            @endforeach
        </section>
        @endif
        @if($amounts['adjustments'])<p class="muted">Item amounts below are before document discounts and charges. Final VAT and total include the adjustments shown in the summary.</p>@endif
        <table class="table"><thead><tr><th>#</th><th>{{ $b2bA4 ? 'Description / الوصف' : 'Description' }}</th><th>{{ $b2bA4 ? 'Qty / الكمية' : 'Qty' }}</th><th>{{ $b2bA4 ? 'Unit price / سعر الوحدة (excl. VAT)' : 'Unit price (excl. VAT)' }}</th><th>{{ $b2bA4 ? 'Taxable / الخاضع للضريبة' : 'Taxable' }}</th><th>{{ $b2bA4 ? 'VAT / ضريبة القيمة المضافة' : 'VAT' }}</th><th>{{ $b2bA4 ? 'Total / الإجمالي' : 'Total' }}</th></tr></thead><tbody>@foreach($snapshot['lines'] as $index => $line)<tr><td>{{ $index + 1 }}</td><td>{{ $line['name'] }}</td><td>{{ $line['quantity'] }} {{ $line['unit_code'] }}</td><td>{{ $amounts['unit_prices'][$index] }}</td><td>{{ number_format((float)$line['taxable_amount'], 2) }}</td><td>{{ number_format((float)$line['vat_amount'], 2) }}</td><td>{{ number_format((float)$line['line_total'], 2) }}</td></tr>@endforeach</tbody></table>
        <section class="thermal-lines" aria-label="Invoice items">
            @foreach($snapshot['lines'] as $index => $line)
            <div class="thermal-line">
                <strong>{{ $index + 1 }}. {{ $line['name'] }}</strong>
                <div>{{ $line['quantity'] }} {{ $line['unit_code'] }} × {{ $amounts['unit_prices'][$index] }} SAR (excl. VAT)</div>
                <div class="line-values"><span>Taxable: {{ number_format((float)$line['taxable_amount'], 2) }}</span><span>VAT {{ $line['vat_rate'] ?? '' }}%: {{ number_format((float)$line['vat_amount'], 2) }}</span></div>
                <div class="line-values"><span>Total</span><strong>{{ number_format((float)$line['line_total'], 2) }} SAR</strong></div>
            </div>
            @endforeach
        </section>
        <section class="totals">
            @if($amounts['adjustments'])
            <div><span>Subtotal (excl. VAT)</span><strong>{{ $amounts['line_extension_amount'] }} SAR</strong></div>
            @foreach($amounts['adjustments'] as $adjustment)
            <div><span>{{ $adjustment['reason'] }}{{ $document->document_type === 'credit_note' && $adjustment['kind'] === 'charge' ? ' refunded' : '' }} (excl. VAT, {{ $adjustment['vat_rate'] }}%)</span><strong>{{ $adjustment['kind'] === 'charge' ? '+' : '−' }}{{ $adjustment['amount'] }} SAR</strong></div>
            @endforeach
            @endif
            <div><span>Taxable total</span><strong>{{ $amounts['tax_exclusive_amount'] }} SAR</strong>@if($b2bA4)<small class="ar">الإجمالي الخاضع للضريبة</small>@endif</div>
            <div><span>VAT</span><strong>{{ $amounts['vat_total'] }} SAR</strong>@if($b2bA4)<small class="ar">ضريبة القيمة المضافة</small>@endif</div>
            <div><span>Grand total</span><strong>{{ $amounts['tax_inclusive_amount'] }} SAR</strong>@if($b2bA4)<small class="ar">الإجمالي النهائي</small>@endif</div>
        </section>
        @if($amounts['adjustments'])<p class="muted">Discount including VAT: {{ $amounts['gross_discount_total'] }} SAR — already included in the grand total.</p>@endif
        @if(($amounts['gross_charge_total'] ?? '0.00') !== '0.00')<p class="muted">Charges including VAT: {{ $amounts['gross_charge_total'] }} SAR — already included in the grand total.</p>@endif
        <div class="qr"><img src="data:image/png;base64,{{ DNS2D::getBarcodePNG($document->qr_code, 'QRCODE') }}" alt="ZATCA QR code"><div class="muted">ZATCA QR</div></div>
        <div class="notice">Accepted fiscal copy. Reprinting does not create a new transaction.</div>
    </main>
</body>
</html>
