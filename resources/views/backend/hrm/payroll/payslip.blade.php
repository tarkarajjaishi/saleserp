<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ ($documents[0]['rtl'] ?? false) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Payslip') }}</title>
    <style>
        @page { size: A4; margin: 12mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #eef1f5; color: #1f2937; font-family: dejavusans, DejaVu Sans, Arial, sans-serif; font-size: 12px; }
        .toolbar { position: sticky; top: 0; z-index: 2; padding: 10px; text-align: center; background: #182433; }
        .toolbar button { margin: 0 4px; padding: 8px 16px; border: 0; border-radius: 4px; cursor: pointer; font-weight: 700; }
        .sheet { width: 186mm; max-width: calc(100% - 24px); margin: 12px auto; padding: 12mm; background: #fff; border: 1px solid #d8dee8; }
        .header, .meta, .columns, .summary { width: 100%; border-collapse: collapse; }
        .header { table-layout: fixed; }
        .header td:first-child { width: 72%; }
        .header .title { width: 28%; }
        .header td { vertical-align: top; padding-bottom: 12px; border-bottom: 2px solid #26364a; }
        .logo { width: 52mm; height: auto; max-height: 19mm; }
        .company { font-size: 20px; font-weight: 800; color: #16283f; }
        .muted { color: #657286; }
        .title { text-align: right; font-size: 22px; font-weight: 800; letter-spacing: 1px; }
        [dir="rtl"] .title { text-align: left; }
        .meta { margin: 13px 0; }
        .meta td { width: 50%; padding: 4px 8px; vertical-align: top; }
        .meta strong { display: inline-block; min-width: 105px; }
        .section-title { margin-top: 10px; padding: 7px 9px; color: #fff; background: #26364a; font-size: 12px; font-weight: 800; text-transform: uppercase; letter-spacing: .5px; }
        .columns td { width: 50%; vertical-align: top; padding: 0 5px; }
        .components { width: 100%; border-collapse: collapse; }
        .components th, .components td { padding: 7px 8px; border-bottom: 1px solid #dfe4eb; }
        .components th { text-align: left; background: #f3f5f8; }
        .amount { text-align: right !important; white-space: nowrap; }
        [dir="rtl"] .components th { text-align: right; }
        .bidi { unicode-bidi: isolate; }
        .code, .date, .amount-value { direction: ltr; unicode-bidi: isolate; }
        .empty { padding: 12px 8px; color: #758196; font-style: italic; }
        .summary { width: 52%; margin: 15px 0 0 auto; }
        [dir="rtl"] .summary { margin-left: auto; margin-right: 0; }
        .summary td { padding: 6px 9px; border-bottom: 1px solid #dfe4eb; }
        .summary .net td { border-top: 2px solid #26364a; border-bottom: 2px solid #26364a; font-size: 14px; font-weight: 800; }
        .status { display: inline-block; padding: 3px 8px; border: 1px solid #26364a; border-radius: 10px; font-weight: 700; }
        .note { margin-top: 12px; padding: 8px; border-left: 3px solid #9aa6b5; background: #f6f7f9; font-size: 10px; }
        .footer { margin-top: 25px; padding-top: 8px; border-top: 1px solid #cfd6df; color: #697586; text-align: center; font-size: 9px; }
        body.pdf-mode { background: #fff; }
        body.pdf-mode .sheet { width: auto; max-width: none; margin: 0; padding: 0; border: 0; }
        @media print {
            body { background: #fff; }
            .toolbar { display: none !important; }
            .sheet { width: auto; max-width: none; min-height: 0; margin: 0; padding: 0; border: 0; }
        }
    </style>
</head>
<body class="{{ $pdfMode ? 'pdf-mode' : '' }}">
@unless($pdfMode)
    <div class="toolbar"><button type="button" onclick="window.print()">{{ __('Print Payslip') }}</button></div>
@endunless
@foreach($documents as $document)
    @php
        $money = static function ($amount) use ($document) {
            $number = number_format((float) $amount, $document['decimal'], '.', ',');
            return $document['currency_position'] === 'prefix'
                ? $document['currency'].' '.$number
                : $number.' '.$document['currency'];
        };
        $employee = $document['employee'];
    @endphp
    <article class="sheet" data-payroll-id="{{ $document['payroll']->id }}">
        <table class="header"><tr>
            <td>
                @php($logo = $pdfMode ? $document['company']['pdf_logo'] : $document['company']['logo'])
                @if($logo)<img class="logo" src="{{ $logo }}" alt="">@endif
                <div class="company bidi" dir="{{ $document['company']['direction'] }}">{{ $document['company']['name'] }}</div>
                @if($document['company']['display_name'] && $document['company']['display_name'] !== $document['company']['name'])
                    <div class="muted">{{ $document['company']['display_name'] }}</div>
                @endif
                @if($document['company']['phone'])<div class="code" dir="ltr">{{ $document['company']['phone'] }}</div>@endif
                @if($document['company']['email'])<div class="code" dir="ltr">{{ $document['company']['email'] }}</div>@endif
                @if($document['company']['address'])<div class="bidi" dir="{{ $document['company']['address_direction'] }}">{{ $document['company']['address'] }}</div>@endif
            </td>
            <td class="title">{{ __('PAYSLIP') }}<div class="muted code" style="font-size:11px;letter-spacing:0">{{ $document['payroll']->reference_no }}</div></td>
        </tr></table>
        <table class="meta"><tr>
            <td><strong>{{ __('db.Employee') }}:</strong> <span class="bidi" dir="{{ $document['employee_name_direction'] }}">{{ $employee?->name ?: __('Not recorded') }}</span></td>
            <td><strong>{{ __('Employee ID') }}:</strong> <span class="code">{{ $employee?->staff_id ?: ($employee?->id ?: __('Not recorded')) }}</span></td>
        </tr><tr>
            <td><strong>{{ __('Department') }}:</strong> {{ $employee?->department?->name ?: __('Not recorded') }}</td>
            <td><strong>{{ __('Designation') }}:</strong> {{ $employee?->designation?->name ?: __('Not recorded') }}</td>
        </tr><tr>
            <td><strong>{{ __('Payroll period') }}:</strong> {{ $document['period'] }}</td>
            <td><strong>{{ __('Payroll date') }}:</strong> <span class="date">{{ $document['record_date'] ?: __('Not recorded') }}</span></td>
        </tr><tr>
            <td><strong>{{ __('Warehouse') }}:</strong> {{ $employee?->warehouse?->name ?: __('Not recorded') }}</td>
            <td><strong>{{ __('Processing status') }}:</strong> <span class="status">{{ ucfirst($document['processing_status']) }}</span></td>
        </tr><tr>
            <td><strong>{{ __('Payment status') }}:</strong> <span class="status">{{ $document['payment_status'] }}</span></td>
            <td><strong>{{ __('Payment date') }}:</strong> <span class="date">{{ $document['payment_date'] ?: __('Not recorded') }}</span></td>
        </tr></table>

        <table class="columns"><tr><td>
            <div class="section-title">{{ __('Earnings') }}</div>
            <table class="components"><thead><tr><th>{{ __('Description') }}</th><th class="amount">{{ __('Amount') }}</th></tr></thead><tbody>
            @forelse($document['earnings'] as $component)
                <tr><td>{{ $component['label'] }}</td><td class="amount"><span class="amount-value">{{ $money($component['amount']) }}</span></td></tr>
            @empty
                <tr><td colspan="2" class="empty">{{ __('Historical component detail was not recorded.') }}</td></tr>
            @endforelse
            </tbody></table>
        </td><td>
            <div class="section-title">{{ __('Deductions') }}</div>
            <table class="components"><thead><tr><th>{{ __('Description') }}</th><th class="amount">{{ __('Amount') }}</th></tr></thead><tbody>
            @forelse($document['deductions'] as $component)
                <tr><td>{{ $component['label'] }}</td><td class="amount"><span class="amount-value">{{ $money($component['amount']) }}</span></td></tr>
            @empty
                <tr><td colspan="2" class="empty">{{ __('No recorded deductions') }}</td></tr>
            @endforelse
            </tbody></table>
        </td></tr></table>

        <table class="summary">
            <tr><td>{{ __('Gross earnings') }}</td><td class="amount"><span class="amount-value">{{ $money($document['gross']) }}</span></td></tr>
            <tr><td>{{ __('Total deductions') }}</td><td class="amount"><span class="amount-value">{{ $money($document['deduction_total']) }}</span></td></tr>
            <tr class="net"><td>{{ __('Net payable') }}</td><td class="amount"><span class="amount-value">{{ $money($document['net']) }}</span></td></tr>
            @if($document['paid'] !== null)
                <tr><td>{{ __('Paid amount') }}</td><td class="amount"><span class="amount-value">{{ $money($document['paid']) }}</span></td></tr>
                <tr><td>{{ __('Outstanding amount') }}</td><td class="amount"><span class="amount-value">{{ $money($document['outstanding']) }}</span></td></tr>
            @endif
        </table>
        @if($document['payment_status_key'] === 'not_recorded')
            <div class="note">{{ __('This historical payroll does not contain reliable payment evidence. Paid and outstanding amounts are intentionally not stated.') }}</div>
        @endif
        @unless($document['components_complete'])
            <div class="note">{{ __('This historical payroll did not store a complete component breakdown. The net payable is shown from the authoritative saved payroll record.') }}</div>
        @endunless
        @if($document['payroll']->note)<div class="note"><strong>{{ __('Note') }}:</strong> {{ $document['payroll']->note }}</div>@endif
        <div class="footer">{{ __('Generated from the saved payroll record. Document generation does not create or modify a payment.') }}</div>
    </article>
    @unless($loop->last)<div style="page-break-after: always;"></div>@endunless
@endforeach
@if($autoPrint && !$pdfMode)<script>window.addEventListener('load', function () { window.print(); });</script>@endif
</body>
</html>
