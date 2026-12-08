# Upgrade SalePro 6.3.2 to 6.3.3

6.3.3 moves SalePro to Laravel 13. PHP 8.3 or newer is still required.

1. Back up the database, application files, uploads, and `.env`. Test the upgrade on a copy first.
2. Replace the application files with the 6.3.3 package, including `vendor/` and the new `packages/` folder. Preserve the installation's `.env`, `storage`, and uploaded files under `public`.
3. Run `php artisan migrate --force` from the application directory. This adds two inactive rows to `external_services` for the Google and Facebook sign-in keys.
4. Run `php artisan optimize:clear`, restart PHP to refresh OPcache, set `VERSION=6.3.3` in `.env`, and check the dashboard, POS, receipts, eCommerce Settings and the storefront login.

If Google or Facebook sign-in was set up through `GOOGLE_*` / `FB_*` in `.env`, enter the client ID and secret again in eCommerce Settings → Customer sign-in. Those `.env` entries are no longer read and can be removed. The callback URLs stay the same.

If you changed SalePro's code, read `docs/laravel-13-upgrade.md` for the Laravel 13 changes (CSRF middleware, module loading, queue contract, PHPUnit 12).

To upgrade from 6.3.0, follow `UPGRADE-6.3.2.md` first.

## Converting to SalePro SaaS

Use `salepro-saas-addon.zip` for 6.3.3. An add-on built for another SalePro version is refused.

1. SalePro must run at the root of a domain (for example `example.com`), not in a sub-folder or on a sub-domain. Back up the files and the database.
2. Sign in as the owner. Open Settings → Addon List → SaleProSaaS → Install, choose the package and confirm the backup. If the package is larger than PHP's upload limit, copy it to `storage/app/addon-upload/salepro-saas-addon.zip` and choose that option instead.
3. Files the add-on replaces, and core migrations that SaaS keeps elsewhere, are saved under `storage/app/addon-installations/<date>/backup`. If anything fails, every change is undone.
4. The SaaS setup wizard opens next. Enter your SaleProSaaS purchase code and a new, empty landlord database.
5. Your existing business data stays in its database. After setup, create a client and import that data into the client's database.
