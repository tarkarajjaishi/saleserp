{{--
    Login-page demo picker. Included only on public demo installs
    (USER_VERIFIED unset/false and not a SaaS landlord). Card links come from
    config('demo.sites.*'); config('demo.current') marks "You are here".
    $compact: phone layout (icon and name; nothing hidden).
--}}
@php
    $demoCurrent = (string) config('demo.current', '');
    $demoSites = (array) config('demo.sites', []);
    $demoIcons = [
        'allinone' => '<path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 0 1 6 3.75h2.25A2.25 2.25 0 0 1 10.5 6v2.25a2.25 2.25 0 0 1-2.25 2.25H6a2.25 2.25 0 0 1-2.25-2.25V6Zm0 9.75A2.25 2.25 0 0 1 6 13.5h2.25a2.25 2.25 0 0 1 2.25 2.25V18a2.25 2.25 0 0 1-2.25 2.25H6A2.25 2.25 0 0 1 3.75 18v-2.25ZM13.5 6a2.25 2.25 0 0 1 2.25-2.25H18A2.25 2.25 0 0 1 20.25 6v2.25A2.25 2.25 0 0 1 18 10.5h-2.25a2.25 2.25 0 0 1-2.25-2.25V6Zm0 9.75a2.25 2.25 0 0 1 2.25-2.25H18a2.25 2.25 0 0 1 2.25 2.25V18A2.25 2.25 0 0 1 18 20.25h-2.25A2.25 2.25 0 0 1 13.5 18v-2.25Z" />',
        'pharmacy' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15M6 3h12a3 3 0 0 1 3 3v12a3 3 0 0 1-3 3H6a3 3 0 0 1-3-3V6a3 3 0 0 1 3-3Z" />',
        'restaurant' => '<path stroke-linecap="round" stroke-linejoin="round" d="M3 2v8a3 3 0 0 0 3 3h1V2M5 2v11M7 2v11M17 2v20M17 2c2.4 1.5 4 4.2 4 7 0 2.2-1.8 4-4 4" />',
        'electronics' => '<path stroke-linecap="round" stroke-linejoin="round" d="M10.5 1.5H8.25A2.25 2.25 0 0 0 6 3.75v16.5a2.25 2.25 0 0 0 2.25 2.25h7.5A2.25 2.25 0 0 0 18 20.25V3.75a2.25 2.25 0 0 0-2.25-2.25H13.5m-3 0V3h3V1.5m-3 0h3m-3 18.75h3" />',
        'repair' => '<path stroke-linecap="round" stroke-linejoin="round" d="M11.42 15.17 17.25 21A2.652 2.652 0 0 0 21 17.25l-5.877-5.877M11.42 15.17l2.496-3.03c.317-.384.74-.626 1.208-.766M11.42 15.17l-4.655 5.653a2.548 2.548 0 1 1-3.586-3.586l6.837-5.63m5.108-.233c.55-.164 1.163-.188 1.743-.14a4.5 4.5 0 0 0 4.486-6.336l-3.276 3.277a3.004 3.004 0 0 1-2.25-2.25l3.276-3.276a4.5 4.5 0 0 0-6.336 4.486c.091 1.076-.071 2.264-.904 2.95l-.102.085" />',
        'supermarket' => '<path stroke-linecap="round" stroke-linejoin="round" d="M2.25 3h1.386c.51 0 .955.343 1.087.835l.383 1.437M7.5 14.25a3 3 0 0 0-3 3h15.75m-12.75-3h11.218c1.121-2.3 2.1-4.684 2.924-7.138a60.114 60.114 0 0 0-16.536-1.84M7.5 14.25 5.106 5.272M6 20.25a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0Zm12.75 0a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0Z" />',
        'ecommerce' => '<path stroke-linecap="round" stroke-linejoin="round" d="M15.75 10.5V6a3.75 3.75 0 1 0-7.5 0v4.5m11.356-1.993 1.263 12c.07.665-.45 1.243-1.119 1.243H4.25a1.125 1.125 0 0 1-1.12-1.243l1.264-12A1.125 1.125 0 0 1 5.513 7.5h12.974c.576 0 1.059.435 1.119 1.007Z" />',
        'saas' => '<path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15a4.5 4.5 0 0 0 4.5 4.5h10.5a4.5 4.5 0 0 0 .745-8.938 6 6 0 0 0-11.49-2.003A4.5 4.5 0 0 0 2.25 13.5V15Z" />',
        'woocommerce' => '<path stroke-linecap="round" stroke-linejoin="round" d="M5.25 5.653c0-.856.917-1.398 1.667-.986l11.54 6.347a1.125 1.125 0 0 1 0 1.972l-11.54 6.347a1.125 1.125 0 0 1-1.667-.986V5.653Z" />',
    ];
    $demoCards = [
        ['key' => 'allinone', 'name' => 'All-in-one', 'desc' => 'Grocery, electronics, clothing and services in one store', 'url' => $demoSites['allinone'] ?? ''],
        ['key' => 'pharmacy', 'name' => 'Pharmacy', 'desc' => 'Batches, expiry dates and strip or box units', 'url' => $demoSites['pharmacy'] ?? ''],
        ['key' => 'restaurant', 'name' => 'Restaurant', 'desc' => 'Tables, kitchen orders and dine-in, takeaway or delivery', 'url' => $demoSites['restaurant'] ?? ''],
        ['key' => 'electronics', 'name' => 'Electronics & Mobile', 'desc' => 'IMEI numbers, warranties and installment sales', 'url' => $demoSites['electronics'] ?? ''],
        ['key' => 'repair', 'name' => 'Service / Repair Centre', 'desc' => 'Repair jobs from booking to pickup, with parts', 'url' => $demoSites['repair'] ?? ''],
        ['key' => 'supermarket', 'name' => 'Supermarket', 'desc' => 'Scale barcodes, promotions and loyalty points', 'url' => $demoSites['supermarket'] ?? ''],
        ['key' => 'ecommerce', 'name' => 'eCommerce Store', 'desc' => 'Online fashion store and its admin on the same data', 'badge' => 'Included',
            'buttons' => [['label' => 'Visit store', 'url' => $demoSites['ecommerce_store'] ?? ''], ['label' => 'Open admin', 'url' => $demoSites['ecommerce_admin'] ?? '']]],
        ['key' => 'saas', 'name' => 'SalePro SaaS', 'desc' => 'Multi-tenant SaaS edition', 'badge' => 'SaaS edition', 'url' => $demoSites['saas'] ?? ''],
        ['key' => 'woocommerce', 'name' => 'WooCommerce', 'desc' => 'Watch 2-min video', 'badge' => 'Included', 'url' => (string) config('demo.woocommerce_video', '')],
    ];
    // The WooCommerce card only shows when its video URL is configured.
    $demoCards = array_values(array_filter($demoCards, fn ($card) => $card['key'] !== 'woocommerce' || $card['url'] !== ''));
    $compact = $compact ?? false;
@endphp
<section class="dp {{ $compact ? 'dp--compact' : 'dp--panel' }}" aria-label="SalePro demos" data-demo-picker>
    @if($compact)
        <h2 class="dp-title">Try a demo</h2>
    @else
        <p class="dp-eyebrow">SalePro demos</p>
        <h2 class="dp-title">See a business like yours</h2>
    @endif
    <div class="dp-grid">
        @foreach($demoCards as $card)
            @php
                $isHere = $demoCurrent !== '' && $demoCurrent === $card['key'];
            @endphp
            @if(!empty($card['buttons']))
                <div class="dp-card dp-card--split{{ $isHere ? ' dp-card--here' : '' }}" data-demo-card="{{ $card['key'] }}">
                    <span class="dp-icon" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor">{!! $demoIcons[$card['key']] !!}</svg></span>
                    <span class="dp-body">
                        <strong class="dp-name">{{ $card['name'] }}</strong>
                        @unless($compact)
                            <small class="dp-desc">{{ $card['desc'] }}</small>
                        @endunless
                        <span class="dp-actions">
                            @foreach($card['buttons'] as $button)
                                <a class="dp-action" href="{{ $button['url'] }}" target="_blank" rel="noopener noreferrer">{{ $button['label'] }}</a>
                            @endforeach
                        </span>
                    </span>
                    @if($isHere)
                        <span class="dp-here">You are here</span>
                    @elseif(!empty($card['badge']) && !$compact)
                        <span class="dp-badge">{{ $card['badge'] }}</span>
                    @endif
                </div>
            @else
                <a class="dp-card{{ $isHere ? ' dp-card--here' : '' }}" href="{{ $card['url'] }}" @unless($isHere) target="_blank" rel="noopener noreferrer" @endunless
                    data-demo-card="{{ $card['key'] }}" @if($isHere) aria-current="page" @endif>
                    <span class="dp-icon" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor">{!! $demoIcons[$card['key']] !!}</svg></span>
                    <span class="dp-body">
                        <strong class="dp-name">{{ $card['name'] }}</strong>
                        @unless($compact)
                            <small class="dp-desc">{{ $card['desc'] }}</small>
                        @endunless
                    </span>
                    @if($isHere)
                        <span class="dp-here">You are here</span>
                    @elseif(!empty($card['badge']) && !$compact)
                        <span class="dp-badge">{{ $card['badge'] }}</span>
                    @endif
                    @unless($compact)
                        <span class="dp-arrow" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" /></svg></span>
                    @endunless
                </a>
            @endif
        @endforeach
    </div>
</section>
