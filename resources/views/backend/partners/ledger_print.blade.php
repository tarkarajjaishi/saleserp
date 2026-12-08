<!doctype html>
@php
    $tr = fn ($key, $fallback) => __($key) === $key ? $fallback : __($key);
@endphp
<html lang="{{ app()->getLocale() }}" dir="{{ config('localization.direction', 'ltr') }}">
<head>
    <meta charset="utf-8">
    <title>{{ $ledgerTitle }} — {{ $partner->name }}</title>
    <link rel="stylesheet" href="{{ global_asset('css/omr-symbol.css') }}" type="text/css">
    <style>
        body { font-family: 'SalePro OMR', Arial, sans-serif; font-size: 12px; color: #222; margin: 20px; }
        h2 { margin-bottom: 4px; }
        .muted { color: #555; margin: 4px 0; }
        table { border-collapse: collapse; width: 100%; margin-top: 16px; }
        th, td { border: 1px solid #aaa; padding: 6px; vertical-align: top; }
        th { background: #eee; }
        .num { text-align: right; white-space: nowrap; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
    <button type="button" class="no-print" onclick="window.print()">{{ __('db.print') }}</button>
    <h2>{{ $ledgerTitle }}</h2>
    <div>{{ $partner->name }}</div>
    @if($partner->company_name && $partner->company_name !== $partner->name)
        <div>{{ $partner->company_name }}</div>
    @endif
    @if($partner->phone_number)
        <div>{{ $partner->phone_number }}</div>
    @endif
    @if(!empty($filters['from']) || !empty($filters['to']))
        <div class="muted">{{ $filters['from'] ?? '…' }} — {{ $filters['to'] ?? '…' }}</div>
    @endif
    @if(!empty($filters['search']))
        <div class="muted">{{ $tr('db.Search', 'Search') }}: {{ $filters['search'] }}</div>
    @endif
    <div class="muted">{{ $entries->count() }} {{ $tr('db.Entries', 'entries') }}</div>
    <table>
        <thead>
            <tr>
                <th>{{ __('db.date') }}</th>
                <th>{{ $tr('db.Type', 'Type') }}</th>
                <th>{{ __('db.reference') }}</th>
                <th class="num">{{ $tr('db.Debit', 'Debit') }}</th>
                <th class="num">{{ $tr('db.Credit', 'Credit') }}</th>
                <th class="num">{{ $tr('db.Balance', 'Balance') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($entries as $entry)
                <tr>
                    <td>{{ $entry->date }}</td>
                    <td>{{ $entry->type }}</td>
                    <td>{{ $entry->reference }}</td>
                    <td class="num">{{ number_format((float) $entry->debit, 2) }}</td>
                    <td class="num">{{ number_format((float) $entry->credit, 2) }}</td>
                    <td class="num">{{ number_format((float) $entry->balance, 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="6">{{ $tr('db.No data available', 'No ledger entries match these filters.') }}</td></tr>
            @endforelse
        </tbody>
    </table>
    <script>window.addEventListener('load', function () { window.print(); });</script>
</body>
</html>
