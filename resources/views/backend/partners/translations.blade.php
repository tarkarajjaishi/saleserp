@php
    /*
     * Keep this surface usable when an incremental updater deploys the views
     * before the optional partners language file or database catalogue.
     */
    $partnerFallbackLabels = [
        'current_page' => 'current page',
        'overview' => 'Account overview', 'back' => 'Back to directory', 'activity' => 'Account activity',
        'ledger' => 'Ledger', 'supplier_balance_hint' => 'Current payable using the supplier account balance rules. Review transaction currencies in purchase history.',
        'pdf' => 'PDF', 'csv' => 'CSV',
        'due' => 'Outstanding balance', 'credit' => 'Credit balance', 'transactions' => 'Transactions', 'returns' => 'Returns',
        'balance_hint' => 'Current balance in base currency. Activity filters do not change this balance.',
        'all_scope' => 'All authorized warehouses', 'warehouse_scope' => 'Assigned warehouse only',
        'last_activity' => 'Latest transaction', 'no_activity' => 'No transactions yet',
        'search' => 'Search references', 'from' => 'From date', 'to' => 'To date', 'reset' => 'Reset filters',
        'filter_hint' => 'Filters apply to all rows in each history. The ledger preserves historical transaction amounts; use the overview for the current account balance.',
        'loading' => 'Loading account activity…', 'empty' => 'No activity in this history yet.',
        'no_matches' => 'No matching activity. Try another date range or reset the filters.',
        'error' => 'Could not load this history. Please retry.', 'retry' => 'Retry',
        'invalid_dates' => 'The end date must be on or after the start date.',
        'source' => 'Source transaction', 'view' => 'View transaction', 'edit' => 'Edit', 'document' => 'Document',
        'showing' => 'Showing _START_–_END_ of _TOTAL_', 'no_rows' => '0 transactions', 'length' => 'Rows _MENU_',
        'next' => 'Next', 'previous' => 'Previous', 'filtered' => '(filtered from _MAX_)',
    ];
    $partnerTranslatedLabels = trans('partners');
    $partnerLabels = array_replace(
        $partnerFallbackLabels,
        is_array($partnerTranslatedLabels) ? $partnerTranslatedLabels : []
    );
    $pt = static fn (string $key): string => (string) ($partnerLabels[$key] ?? $partnerFallbackLabels[$key] ?? $key);
@endphp
