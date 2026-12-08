<style>
    .receipt-item-row { break-inside: avoid; page-break-inside: avoid; }
    .table-data .receipt-item-cell { width: 100%; padding-block: 7px; }
    .receipt-product-name { display: block; text-transform: none; overflow-wrap: anywhere; }
    .receipt-item-cell .metadata { display: block; margin: 0; text-transform: none; }
    .receipt-item-pricing,
    .receipt-summary-line,
    .receipt-savings-total {
        display: flex;
        flex-wrap: wrap;
        align-items: baseline;
        justify-content: space-between;
        gap: 2px 2mm;
        direction: ltr;
    }
    .receipt-quantity-price { min-width: 0; overflow-wrap: anywhere; }
    .receipt-line-amount { margin-left: auto; text-align: right; overflow-wrap: anywhere; }
    .receipt-summary-label { min-width: 0; max-width: 100%; text-align: left; }
    .receipt-summary-amount { margin-left: auto; text-align: right; white-space: nowrap; direction: ltr; unicode-bidi: isolate; }
    .receipt-item-discounts { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 2px 2mm; }
    .receipt-secondary,
    .receipt-secondary * { font-size: 11px; line-height: 1.3; text-transform: none; }
    .receipt-regular-price,
    .receipt-item-saving { overflow-wrap: anywhere; }
    .receipt-tax-basis { margin-top: 2px; }
    .receipt-savings-total > strong:first-child { text-transform: uppercase; }
    .receipt-savings-note { margin-top: 2px; }
    .receipt-payment-row { background-color: #ddd; }
    .receipt-payment-fields { display: flex; flex-wrap: wrap; gap: 3px 3mm; justify-content: space-between; }
    .receipt-payment-fields > span { min-width: 0; max-width: 100%; }
    .receipt-payment-fields bdi { display: inline-block; white-space: nowrap; unicode-bidi: isolate; }
    .receipt-item-pricing bdi,
    .receipt-item-discounts bdi,
    .receipt-savings-total bdi { unicode-bidi: isolate; }
    [dir="rtl"] .receipt-item-cell { text-align: right; }
    [dir="rtl"] .receipt-summary-label { direction: rtl; text-align: right; }
    [dir="rtl"] .receipt-savings-total > strong:first-child { direction: rtl; }
    @media print {
        .table-data .receipt-item-cell { padding-block: 3px; }
        .receipt-product-name { font-size: 12px; line-height: 15px; }
        .receipt-secondary,
        .receipt-secondary * { font-size: 9px !important; line-height: 12px !important; }
        .receipt-item-pricing,
        .receipt-summary-line,
        .receipt-savings-total { line-height: 15px; }
    }
</style>
