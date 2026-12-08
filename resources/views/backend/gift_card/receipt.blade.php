<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ (gen_setting()->is_rtl ?? false) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Gift card receipt') }} - {{ $giftCard->card_no }}</title>
    <style>
        @page { margin: 3mm; }
        * { box-sizing: border-box; }
        body { margin: 0; color: #111; background: #fff; font: 12px/1.45 Arial, sans-serif; }
        main { width: {{ $paperWidth === '58' ? '52' : '74' }}mm; margin: 8mm auto; }
        h1 { font-size: 17px; text-align: center; margin: 0 0 4mm; }
        h2 { font-size: 14px; text-align: center; margin: 0 0 4mm; }
        p { margin: 2mm 0; overflow-wrap: anywhere; }
        dl { margin: 4mm 0; border-top: 1px dashed #555; padding-top: 3mm; }
        dt { font-weight: bold; margin-top: 2mm; }
        dd { margin: 0; overflow-wrap: anywhere; }
        .balance { border-top: 1px dashed #555; padding-top: 3mm; font-size: 14px; font-weight: bold; }
        nav { text-align: center; padding: 12px; }
        nav a, nav button { display: inline-block; padding: 8px; margin: 3px; }
        @media print { nav { display: none; } main { margin: 0; } }
    </style>
</head>
<body>
    <nav>
        <button type="button" onclick="window.print()">{{ __('db.print') }}</button>
        <a href="{{ route('gift_cards.receipt', [$giftCard->id, 'paper' => '58']) }}">58 mm</a>
        <a href="{{ route('gift_cards.receipt', [$giftCard->id, 'paper' => '80']) }}">80 mm</a>
    </nav>
    <main>
        <h1>{{ gen_setting()->site_title }}</h1>
        <h2>{{ __('Gift card receipt') }}</h2>
        <p>{{ __('db.Card No') }}: {{ $giftCard->card_no }}</p>
        <p>{{ __('Issued') }}: {{ $giftCard->created_at?->format('Y-m-d H:i') }}</p>
        <p>{{ __('db.customer') }}: {{ $giftCard->customer?->name ?? $giftCard->user?->name ?? __('Not assigned') }}</p>
        @if($giftCard->expired_date)
            <p>{{ __('db.Expired Date') }}: {{ $giftCard->expired_date }}</p>
        @endif
        <dl>
            <dt>{{ __('Issued value') }}</dt>
            <dd>{{ config('currency') }} {{ number_format((float) $issuedAmount, (int) config('decimal', 2)) }}</dd>
            @if(bccomp($rechargedAmount, '0', 4) > 0)
                <dt>{{ __('Total recharges') }}</dt>
                <dd>{{ config('currency') }} {{ number_format((float) $rechargedAmount, (int) config('decimal', 2)) }}</dd>
            @endif
            <dt>{{ __('Redeemed value') }}</dt>
            <dd>{{ config('currency') }} {{ number_format((float) $giftCard->expense, (int) config('decimal', 2)) }}</dd>
        </dl>
        <p class="balance">{{ __('Remaining balance') }}: {{ config('currency') }} {{ number_format((float) $remainingBalance, (int) config('decimal', 2)) }}</p>
        <p>{{ __('Balance as of') }} {{ now()->format('Y-m-d H:i') }}</p>
    </main>
</body>
</html>
