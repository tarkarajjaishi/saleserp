# SalePro 6.3.2

## New

- Install the SalePro SaaS add-on by uploading its package in Settings → Addon List. SalePro checks that the package matches this version and is complete, backs up every file it replaces, and undoes everything if the installation fails. The SaaS setup wizard then opens for your SaaS purchase code and a new landlord database. The old install-by-purchase-code button is gone.
- PayDunya POS payments (West African CFA franc, whole amounts). Off after upgrade: add your PayDunya Master Key, Private Key and Token in Settings → Payment Gateways, set Mode to live when ready, then enable it for POS. PayDunya is not offered at eCommerce checkout.
- eCommerce customers can sign in with Google or Facebook on the login, registration, checkout and product pages. Off by default: turn each provider on in eCommerce Settings and add its client ID, secret and callback URL to `.env` (`GOOGLE_*`, `FB_*`). New accounts confirm their email first, and an existing customer links a provider only after entering their password.
- New A4 B2B and A4 B2B (English / Arabic) invoice templates with buyer tax ID, due date, item code, per-line tax, balance due and optional bank details (Settings → Invoice).
- POS shows the item's MRP under the selling price when MRP is enabled for the product.
- Mark a product as internal use. Internal-use stock stays available for purchasing and recipes, but POS and sales refuse to sell it.
- Print a gift card receipt (58 mm or 80 mm) right after issuing a card, or any time from the gift card list.
- Set any currency as the default in one step. Other exchange rates are recalculated against it, and the default currency can now be edited.
- Balance Sheet by warehouse moves stock value between warehouses for completed transfers, as of the report date.
- New `ecommerce.manage` permission for storefront settings, theme, content, reviews and delivery areas. Admin and Owner get it on upgrade.
- New `production-override-recipe` permission for producing with quantities that differ from the recipe.
- `php artisan accounting:post-backdated` lists and posts backdated entries that a new-business accounting setup made before 6.3.2 kept out of the ledger. It posts only the IDs you confirm.
- Optional per-sale inventory posting (COGS with each sale). Off by default; see below.

## Improved

- MRP receipts read Price, Discount and Total Discount, and drop the duplicate Selling Price line and the "MRP items only" note. On the POS, Price and Quantity stay aligned on MRP items.
- Receipts and A4 invoices show an overpaid balance as a Credit balance instead of a negative due.
- Profitability reports estimate product cost from the latest purchase cost in that warehouse at the time of the sale.
- Clearer sidebar labels: POS - Counter sale and Sales invoice.
- Dashboard cards read Net Sale and Net Purchase, with explanations.
- The POS on-screen keyboard opens when tapped, not on every focus.
- Clearer messages for negative quantities, storefront stock limits and staff checkout.
- Fewer cache writes on each page load.
- Customer, biller and supplier names show the phone number only when one is saved.
- The dashboard reminds owners to add business details while the default biller has no address or phone.
- ZATCA (Saudi Arabia) module update from our integration partner.

## Fixed

- Adding a courier without a phone number or address no longer shows a server error. Pathao/Paperfly login details are saved when the courier is created, and the Redx API token is stored.
- The fashion, electronics and grocery storefront home pages, and a few other storefront views, no longer fail with a server error.
- The restaurant QR menu shows combo dishes and hides products marked not for sale, such as kitchen ingredients.
- POS on phones shows the product list in the main area again, so products can be tapped without searching.
- New installations no longer show "Not configured" or "Your Business" on POS, lists, reports and receipts. The upgrade clears these placeholder values, and receipts skip empty address and phone lines.
- A fresh install no longer fails with "Please provide a valid cache path".
- Sale returns are valued from the original sale lines, including tax and discount, so a return can no longer be worth more than what was sold.
- On the Fast Retail POS layout, the Pay button now follows the cart's pricing state after a quantity change.
- Printing an invoice or receipt no longer clears the offline POS sale queue, and offline sync removes only the sales it sent.
- References for returns, payments, transfers and other documents no longer collide when two are created in the same second.
- Uploaded file names no longer collide.
- A repair job total can no longer go negative or drop below what has been paid.
- Production uses the components' carrying cost and must follow the recipe unless the user has the override permission.
- Installment due dates no longer skip months that end early, and 3-decimal currency schedules add up to the financed amount.
- Discount edit no longer fails when a product in the discount was deleted, and saving a product-specific discount requires at least one product.
- Editing the default currency no longer fails on its exchange rate or blank minor-unit names.
- Missing decimal settings fall back to 2 places instead of breaking sale scripts.
- Accounting started from 6.3.2 on records which entries already existed. Backdated entries made after activation are posted, and editing an old entry no longer changes how it is treated. Entry forms warn when a date is before the accounting start or in a closed period.
- The Omani rial sign shows correctly with every theme font, and the UAE dirham sign is supported.
- Modules that are not part of the package no longer appear as enabled.

## Security

- Staff with own or warehouse sale access can no longer view, edit, void, pay or email other users' sales through direct links.
- Product cost is shown only to Admin, Owner and roles with product cost history permission, including in lists, exports, the API and POS.
- Permission checks no longer use a role-ID cache that could keep revoked access.
- Courier management requires the delivery permission.
- A provider payment method (such as PayDunya) is accepted only with a server-verified gateway payment.
- State-changing links for storefront, restaurant and project items refuse cross-site requests.
- Server-side permission lists replace values sent by the browser.
- Internal QA commands run only in testing.

## Optional per-sale inventory posting

Off by default. Installations stay on `periodic`, where every journal is exactly as before and COGS comes from the periodic inventory close.

- **Enabling.** Database setting only, with no screen: set `accounting_configs.inventory_posting_mode` to `per_sale` (row `id = 1`). Use `periodic` to switch back.
- **What it posts.** Each completed sale gets a separate `sale_cogs` journal (source subtype `inventory_cost`, same date as the sale) that debits Cost of Goods Sold and credits Inventory. The revenue journal is unchanged.
  - Sale returns post `sale_return_cogs`. A return linked to a sale restores that sale line's saved cost, pro rata, and the final return restores exactly what remains.
  - A return without a sale restores Inventory at the current weighted cost.
  - Exchanges post `sale_exchange_cogs` for items going out and items coming back.
  - Purchase returns credit Inventory with the returned lines' cost instead of Purchase Returns.
  - Pending and draft sales post no COGS.
- **Supported items.** Standard stock products only. Digital and service lines carry no cost.
- **Rejected items.** Combo products, restaurant ingredient consumption, imported stock layers, and products with no known cost. For these only the COGS journal fails, with the product or reason named. Revenue and receivable still post.
- **Retrying failures.** Failed COGS journals are listed under Accounting Health → technical details, with a Retry button. You can also run `php artisan accounting:retry-cogs`, or add `--list` to only list them.
- **Edits.** Editing, voiding or deleting a sale reverses its COGS journal. An edited sale is re-costed at the then-current weighted receipt cost, not its original cost.
- **Reconciliation.** Costs use the weighted receipt cost (purchases, production and positive adjustments) at posting time, which is not a full perpetual moving-average ledger. A periodic inventory close still works in per-sale mode and posts only the difference between book inventory and stock valuation, so it reconciles any drift.
