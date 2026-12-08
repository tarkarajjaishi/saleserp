# SalePro 6.3.0

## New

- Added recurring invoices with scheduled billing and installment plans.
- Added supported mobile business API endpoints. The mobile app is separate.
- Added asset and cheque management.
- Added POS payment gateway options with per-module controls. New POS gateway connections start disabled and are marked beta until tested with a provider.
- Added product MRP and sale savings on receipts.

## Improved

- Improved storefront search, checkout, stock handling, and product availability.
- Added tracked IMEI selection and stock checks in POS.
- Added currency precision and amount-in-words settings for currencies with zero, two, or three decimal places.
- Improved restaurant kitchen routing, modifiers, and stock handling.

## Fixed

- Fixed an empty POS product grid and category counts on warehouses with ordinary stock.
- Fixed sale, due-payment, receipt, and quotation edge cases.
- Restored the Addon List route and Settings menu entry.
- Show configured payment methods when converting quotations to sales.
- Corrected Sale List payment-method footer totals across method-name capitalization.
- Fixed recurring invoice due dates across business time zones.
- Reduced repeated data queries and removed an unnecessary external IP lookup.
- Fixed a misleading dashboard database error when the installation domain is not authorized.

## Security

- Strengthened account access, email uniqueness, and notification permissions.
- Masked legacy stored card numbers during upgrade. This change cannot be reversed without a backup.
