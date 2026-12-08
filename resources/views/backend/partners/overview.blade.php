<section class="partner-overview" aria-label="{{ $pt('overview') }}">
    <div class="partner-section-heading">
        <h2>{{ $pt('overview') }}</h2>
        <span class="partner-scope">{{ $warehouse_restricted ? $pt('warehouse_scope') : $pt('all_scope') }}</span>
    </div>
    <div class="partner-stats">
        <div class="partner-stat partner-balance">
            <span>{{ $balance_due < 0 ? $pt('credit') : $pt('due') }}</span>
            <strong><bdi>{{ number_format(abs($balance_due), (int) config('decimal', 2)) }}</bdi> @if(isset($lims_customer_data))<small>{{ config('currency') }}</small>@endif</strong>
            <p>{{ isset($lims_customer_data) ? $pt('balance_hint') : $pt('supplier_balance_hint') }}</p>
        </div>
        <div class="partner-stat"><span>{{ $pt('transactions') }}</span><strong>{{ number_format($transaction_count) }}</strong>
            <p>{{ $pt('last_activity') }}: <bdi>{{ $last_activity ? substr((string) $last_activity, 0, 10) : $pt('no_activity') }}</bdi></p>
        </div>
        <div class="partner-stat"><span>{{ $pt('returns') }}</span><strong>{{ number_format($return_count) }}</strong></div>
    </div>
</section>
