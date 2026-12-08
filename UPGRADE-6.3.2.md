# Upgrade SalePro 6.3.0 to 6.3.2

1. Back up the database, application files, uploads, and `.env`. Test the upgrade on a copy first.
2. Replace the application files with the 6.3.2 package. Preserve the installation's `.env`, `storage`, and uploaded files under `public`.
3. Run `php artisan migrate --force` from the application directory. This adds the internal-use product flag, a record of which entries existed when accounting is activated, a completion date on stock transfers (filled in for past transfers), eCommerce social sign-in columns, the optional per-sale inventory posting columns, and an inactive PayDunya gateway. It makes courier phone and address optional, widens installment amounts to four decimals, clears the seeded "Not configured" / "Your Business" placeholder contact values, adds new translations, and grants the new `ecommerce.manage` and `production-override-recipe` permissions to Admin and Owner.
4. Run `php artisan optimize:clear`, restart PHP to refresh OPcache, set `VERSION=6.3.2` in `.env`, and check the dashboard, POS, sale returns, receipts, storefront settings, and production.

Accounting that is already active keeps its current rules. If you set up accounting as a new business and later entered backdated sales or purchases, run `php artisan accounting:post-backdated` to list them, then post the ones you confirm with `--type`, `--ids` and `--post`. It is a dry run until you add `--post`.

Other roles do not get the new permissions automatically. Grant `ecommerce.manage` to staff who manage the storefront, and `production-override-recipe` to staff who may produce outside the recipe.

Product cost is now hidden from roles without product cost history permission. Grant that permission to any role that should keep seeing cost.

PayDunya and Google/Facebook sign-in stay off until you configure them. PayDunya needs a sale currency of XOF (or FCFA/CFA) and whole amounts.

To upgrade from 6.2.0, follow `UPGRADE-6.3.0.md` first.

## Converting to SalePro SaaS

Use `salepro-saas-addon.zip` for 6.3.2. An add-on built for another SalePro version is refused.

1. SalePro must run at the root of a domain (for example `example.com`), not in a sub-folder or on a sub-domain. Back up the files and the database.
2. Sign in as the owner. Open Settings → Addon List → SaleProSaaS → Install, choose the package and confirm the backup. If the package is larger than PHP's upload limit, copy it to `storage/app/addon-upload/salepro-saas-addon.zip` and choose that option instead.
3. Files the add-on replaces, and core migrations that SaaS keeps elsewhere, are saved under `storage/app/addon-installations/<date>/backup`. If anything fails, every change is undone.
4. The SaaS setup wizard opens next. Enter your SaleProSaaS purchase code and a new, empty landlord database.
5. Your existing business data stays in its database. After setup, create a client and import that data into the client's database.

## Optional per-sale inventory posting

`php artisan migrate --force` adds `accounting_configs.inventory_posting_mode` (default `periodic`), cost snapshot columns `product_sales.accounting_cogs` and `product_returns.accounting_cogs`, and the `accounting_cogs_queue` table. The migration skips columns that already exist, so it is safe on a database that received them from an earlier hotfix.

Nothing changes unless you enable the mode. There is no screen for it. Enable it in the database only after a periodic inventory close or an equivalent opening reconciliation:

```sql
UPDATE accounting_configs SET inventory_posting_mode = 'per_sale' WHERE id = 1;
```

Per-sale mode supports standard stock products. It refuses combo products, restaurant ingredient consumption, imported stock layers and products with no known cost. For those, only the COGS journal fails; revenue still posts. Review failed postings under Accounting Health → technical details, fix the cause (for example, record the purchase cost), then retry there or run `php artisan accounting:retry-cogs`. An edited sale is re-costed at the current weighted cost. Run a periodic inventory close when you want to reconcile book inventory with the stock valuation.
