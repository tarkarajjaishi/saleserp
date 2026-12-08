@php
    $accountingDateNotice = null;
    try {
        $accountingConfigForNotice = \Illuminate\Support\Facades\Schema::hasTable('accounting_configs')
            ? \App\Models\AccountingConfig::find(1)
            : null;
        if ($accountingConfigForNotice?->enabled && $accountingConfigForNotice->status === 'active' && $accountingConfigForNotice->cutover_at) {
            $accountingNoticeStart = $accountingConfigForNotice->cutover_at->copy()->setTimezone(config('app.timezone'));
            $accountingNoticeStartLabel = $accountingNoticeStart->format(gen_setting()->date_format ?? 'Y-m-d');
            $accountingNoticePostsBackdated = is_array($accountingConfigForNotice->cutover_source_ids ?? null)
                && array_key_exists('sales', $accountingConfigForNotice->cutover_source_ids);
            $accountingClosedPeriods = \Illuminate\Support\Facades\Schema::hasTable('accounting_periods')
                ? \App\Models\AccountingPeriod::where('is_closed', true)->get(['start_date', 'end_date'])
                    ->map(fn ($period) => [
                        \Carbon\Carbon::parse($period->start_date)->toDateString(),
                        \Carbon\Carbon::parse($period->end_date)->toDateString(),
                    ])->values()->all()
                : [];
            $accountingDateNotice = [
                'start' => $accountingNoticeStart->toDateString(),
                'format' => gen_setting()->date_format ?? 'Y-m-d',
                'closed' => $accountingClosedPeriods,
                'before' => $accountingNoticePostsBackdated
                    ? __('This date is before your accounting start (:date). It will be posted to the ledger as a backdated entry.', ['date' => $accountingNoticeStartLabel])
                    : __('This date is before your accounting start (:date). This entry will not be posted to the ledger. Use a later date, or ask your administrator.', ['date' => $accountingNoticeStartLabel]),
                'closedText' => __('This date is in a closed accounting period, so it cannot be posted to the ledger.'),
            ];
        }
    } catch (\Throwable $accountingNoticeError) {
        $accountingDateNotice = null;
    }
@endphp
@if ($accountingDateNotice)
<script>
(function () {
    var notice = @json($accountingDateNotice);

    function parseDate(value, format) {
        var parts = { Y: null, m: null, d: null };
        var pattern = '';
        var order = [];
        for (var i = 0; i < format.length; i++) {
            var token = format.charAt(i);
            if (token === 'Y') { pattern += '(\\d{4})'; order.push('Y'); }
            else if (token === 'y') { pattern += '(\\d{2})'; order.push('y'); }
            else if (token === 'm' || token === 'n') { pattern += '(\\d{1,2})'; order.push('m'); }
            else if (token === 'd' || token === 'j') { pattern += '(\\d{1,2})'; order.push('d'); }
            else { pattern += token.replace(/[.*+?^${}()|[\]\\\/]/g, '\\$&'); }
        }
        var match = String(value || '').trim().match(new RegExp('^' + pattern));
        if (!match) return null;
        order.forEach(function (key, index) {
            var number = parseInt(match[index + 1], 10);
            if (key === 'y') { parts.Y = 2000 + number; } else { parts[key] = number; }
        });
        if (!parts.Y || !parts.m || !parts.d) return null;
        return parts.Y + '-' + String(parts.m).padStart(2, '0') + '-' + String(parts.d).padStart(2, '0');
    }

    function messageFor(isoDate) {
        if (!isoDate) return '';
        for (var i = 0; i < notice.closed.length; i++) {
            if (isoDate >= notice.closed[i][0] && isoDate <= notice.closed[i][1]) return notice.closedText;
        }
        return isoDate < notice.start ? notice.before : '';
    }

    function isEditForm(input) {
        var form = input.form;
        var method = form ? form.querySelector('input[name="_method"]') : null;
        return !!(method && /^(put|patch)$/i.test(method.value));
    }

    function refresh(input) {
        // Only new entries are judged by the date; an edited record keeps its
        // original accounting treatment.
        if (!input || input.readOnly || input.disabled || isEditForm(input)) return;
        var text = messageFor(parseDate(input.value, notice.format));
        var holder = input.parentNode;
        var existing = holder ? holder.querySelector('.accounting-date-notice') : null;
        if (!text) {
            if (existing) existing.remove();
            return;
        }
        if (!existing) {
            existing = document.createElement('small');
            existing.className = 'accounting-date-notice text-warning d-block mt-1';
            existing.setAttribute('role', 'status');
            input.insertAdjacentElement('afterend', existing);
        }
        existing.textContent = text;
    }

    function bind(root) {
        (root || document).querySelectorAll('input[name="created_at"]').forEach(function (input) {
            if (input.dataset.accountingDateNotice) return;
            input.dataset.accountingDateNotice = '1';
            ['change', 'input', 'blur'].forEach(function (event) {
                input.addEventListener(event, function () { refresh(input); });
            });
            if (window.jQuery) {
                window.jQuery(input).on('changeDate dp.change', function () { refresh(input); });
            }
            refresh(input);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { bind(document); });
    } else {
        bind(document);
    }
    document.addEventListener('shown.bs.modal', function (event) { bind(event.target); });
    if (window.jQuery) {
        window.jQuery(document).on('shown.bs.modal', function (event) { bind(event.target); });
    }
})();
</script>
@endif
