# Laravel 13 upgrade (feature/laravel-13)

Branch `feature/laravel-13` starts at `cf26361bc` (6.3.2 release candidate) and was merged into `develop` on 1 December 2026 (after 6.3.2; `main` stays on 6.3.2 and Laravel 12). PHP stays at `^8.3`; the branch was built and tested on PHP 8.3.26.

**Status:** core SalePro boots and runs on Laravel 13.44.1. The ZATCA (Saudi Arabia) module runs on Laravel 13 with its original `corecave/laravel-zatca` 1.2.0 engine, installed from a tracked local copy whose only change is the widened `illuminate/*` constraint (see [ZATCA](#zatca)).

## Packages

| Package | Before | After | Needed for Laravel 13 | Breaking changes for SalePro | Action |
|---|---|---|---|---|---|
| laravel/framework | 12.69.2 (`^12.0`) | 13.44.1 (`^13.0`) | — | See [upgrade guide items](#upgrade-guide-items) | Bumped |
| nwidart/laravel-modules | 10.0.6 (`^10.0`) | 13.6.0 (`^13.0`) | v13 is the first release for Laravel 13 | Command classes renamed; new `app_folder` and `auto-discover` settings; needs `wikimedia/composer-merge-plugin`; writes `bootstrap/cache/modules.php` | Bumped; `config/modules.php` updated; plugin allowed |
| corecave/laravel-zatca | 1.2.0 (pinned) | 1.2.0 (local copy in `packages/corecave/laravel-zatca`) | 1.2.0 allows only `illuminate/*` ^10–^12; 2.x requires ^13 but is an incompatible rewrite | None: 1.2.0 source unchanged | `illuminate/*` widened to `^13.0` in the local copy; see [ZATCA](#zatca) |
| laravel/tinker | 2.11.1 (`^2.9`) | 3.2.0 (`^3.0`) | 2.x stops at Laravel 12 | None in app code | Bumped |
| barryvdh/laravel-debugbar | 3.16.5 (`^3.16`) | 4.4.5 (`^4.0`) | 3.x stops at Laravel 12 | Package is now `fruitcake/laravel-debugbar` (namespace `Fruitcake\LaravelDebugbar`); dev only | Bumped; package manifests regenerated |
| brick/math | 0.12.0 (pinned `0.12`) | 0.14.8 (`^0.14.2`) | Laravel 13 requires ^0.14.2 | None found in app code | Bumped |
| phpunit/phpunit | 11.5.55 (`^11.0`) | 12.5.45 (`^12.0`) | Laravel 13 guide moves to PHPUnit 12 | Docblock annotations removed (none used); `sebastian/code-unit*` dropped | Bumped |
| spatie/laravel-permission | 6.25.0 | 6.25.0 | Already allows 13 | — | None |
| maatwebsite/excel | 3.1.70 | 3.1.70 | 3.1.68+ | — | None |
| barryvdh/laravel-dompdf | 3.1.2 | 3.1.2 | Already allows 13 | — | None |
| laravel/ui | 4.6.x | 4.6.x | 4.6.3+ | — | None |
| laravel/socialite | 5.30.0 | 5.30.0 | 5.24.3+ | — | None |
| laravel/sanctum | 4.5.0 | 4.5.0 | 4.3.1+ | — | None |
| orangehill/iseed | 3.8.x | 3.8.x | 3.8.0+ | — | None |
| srmklive/paypal | 3.1.1 | 3.1.1 | 3.1.0+ | — | None |
| milon/barcode | 13.x | 13.x | 13.0+ | — | None |
| simplesoftwareio/simple-qrcode, doctrine/dbal, salla/zatca, payment SDKs (stripe, razorpay, xendit, twilio, woocommerce) | — | unchanged | No Laravel constraint | — | None |
| spatie/laravel-ignition, nunomaduro/collision | 2.12.1 / 8.9.6 | unchanged | Resolved under Laravel 13 | — | None |

Transitive changes include `guzzlehttp/uri-template` 2.x, `hamcrest/hamcrest-php` 3.x, `php-debugbar/php-debugbar` 3.x, the PHPUnit 12 `sebastian/*` family, and new `symfony/polyfill-php86`, `symfony/polyfill-time` and `wikimedia/composer-merge-plugin`.

### SaaS (stancl/tenancy)

SalePro SaaS needs the same bumps plus `stancl/tenancy`. The first release that allows Laravel 13 is **3.10.0**. Both 3.10.0 and 3.10.1 require `php ^8.0`, so PHP 8.3 is fine; the SaaS branch resolves 3.10.1. The SaaS add-on installer checks `minimum_php` from the add-on manifest, so a Laravel 13 add-on must state the PHP version its vendor needs. The SaaS conversion is on the saleprosaas repository's own `feature/laravel-13` branch, with its own `docs/laravel-13-upgrade.md` (tests, route probe, landlord and tenant smoke test).

## Upgrade guide items

| Guide item | SalePro code | Result |
|---|---|---|
| `VerifyCsrfToken` renamed to `PreventRequestForgery`; same-origin requests (`Sec-Fetch-Site`) pass without a token | `app/Http/Middleware/VerifyCsrfToken.php`, referenced in `app/Http/Kernel.php:37`, `config/sanctum.php:80`, `routes/web.php:172,181,188`, `Modules/Ecommerce/Routes/web.php:48` | Parent changed to `PreventRequestForgery`; class name kept so references still work. Token mismatches still throw `TokenMismatchException`, so the localization 419 handling is unchanged. Origin-only mode is not enabled. |
| Queue contract adds `pendingSize`, `delayedSize`, `reservedSize`, `creationTimeOfOldestPendingJob` | `Modules/Woocommerce/Tests/Feature/WooCommerceWebhookTrustBoundaryTest.php:267` (test double) | Methods added. No production queue implementation exists. |
| `Connection::select()` gains `array $fetchUsing = []` | `Modules/ZatcaIntegrationKsa/Tests/Unit/ZatcaPricingPlanStoreTest.php:235`, `Modules/ZatcaIntegrationKsa/Tests/Unit/ZatcaTenantModeTest.php:27` (test fixtures) | Signatures updated |
| Cache `serializable_classes` | `config/cache.php` has no `serializable_classes` key; about 35 call sites cache Eloquent models (for example `app/Helpers/helpers.php:223-250`, `app/Http/Controllers/SaleController.php` 2099-2343, `app/Models/Language.php:19`, `app/Models/Translation.php:20`, Ecommerce and Restaurant middleware) | Laravel 13 reads `null` when the key is absent, so cached models still unserialize. Do **not** add `serializable_classes => false` without first replacing those cached models with arrays. |
| Global scopes inside nested `where` closures | `app/Http/Controllers/ReportController.php:3477,3490` (`withTrashed` inside `whereHas`) | Low risk; covered by report tests |
| `Js::from` escaping | `resources/views/localization/widgets.blade.php` | No change needed |
| Cache/session/database prefix defaults | `config/cache.php`, `config/session.php`, `config/database.php` set their own prefixes | Existing keys keep their names |
| PHPUnit 12: docblock annotations removed | `Modules/Ecommerce/Tests/Feature/HomepageWidgetSettingsTest.php:11`, `Modules/Ecommerce/Tests/Feature/StorefrontCatalogFoundationTest.php:70` used `@dataProvider` | Converted to `#[DataProvider]` attributes; no other annotations remain |
| Not used by SalePro | `upsert` changes, `pagination::default`, `array_first`, `JobAttempted`/`QueueBusy`, joined deletes, model instantiation inside `boot`, custom contract implementations | — |

### laravel-modules 13

`config/modules.php` now loads `ConsoleServiceProvider::defaultCommands()` (several v10 command classes no longer exist). It sets `app_folder` to `''` because SalePro modules keep classes at the module root (`Modules\Name\Http\...`). It turns `auto-discover.migrations` and `translations` off because each module's provider already loads `Database/Migrations` and its translations. Module statuses still come from `modules_statuses.json`.

**Module load order.** laravel-modules 13 registers module service providers while the package itself registers (v10 did it on boot). Module routes then loaded before SalePro's own. The eCommerce storefront's catch-all routes `{slug}` and `products/{collection}` answered 94 core admin URLs such as `/couriers`, `/products/create` and `/login` with the storefront page (503 while the storefront is off). The package is now excluded from discovery (`composer.json` `dont-discover`). `app/Providers/ModulesServiceProvider.php`, listed in `config/app.php` with the `Module` alias, registers modules on boot as v10 did. A route probe shows the same two shadowed URIs as on Laravel 12 (`/manufacturing` and `/socialcommerce`, both answered by the storefront `{slug}` route, which was already so on 6.3.2). Recheck this provider when moving to laravel-modules 14.

laravel-modules 13 writes a module manifest to `bootstrap/cache/modules.php`. It is generated, so it is not committed; installers and the auto-updater must leave `bootstrap/cache` writable. `bootstrap/cache/packages.php` and `services.php` are regenerated in the dependency commit for the debugbar rename.

## ZATCA

`corecave/laravel-zatca` 1.2.0 caps at Laravel 12, and 2.x (the only line that allows Laravel 13) is a rewrite: its `Invoice` returns `string` amounts from `getSubtotal()`, `getTotalVat()` and `getTotalWithVat()`, adds `getTotals(): DocumentTotals` and drops `getTotalDiscount()`. SalePro subclasses `Invoice` (`ZatcaAdjustedInvoice`, `ZatcaCategorizedInvoice`) and `UblGenerator` (`SaleProUblGenerator`), so 2.x is a fatal error or silently loses SalePro's XML corrections.

The branch therefore keeps 1.2.0 (from a colleague's Laravel 13 ZATCA update, also on the saleprosaas `feature/laravel-13` branch):

- `packages/corecave/laravel-zatca` is upstream v1.2.0 (MIT, licence kept), installed through a Composer `path` repository with `symlink: false` and pinned to `1.2.0` in `composer.json`. Only its `composer.json` changed (`illuminate/*` adds `^13.0`, and `"version": "1.2.0"`); `SALEPRO-CHANGES.md` records this. `src/` is identical to the Packagist 1.2.0 release SalePro used on Laravel 12. The folder must ship with the application, because `composer install` copies it into `vendor/`.
- `Modules/ZatcaIntegrationKsa/Tests/Unit/ZatcaLaravel13ParityTest.php` fails if any `src/` file differs from upstream 1.2.0 (recorded SHA-256), if the package `composer.json` changes beyond those two items, or if XML, invoice hash, signed-XML structure or QR output differ from the recorded 1.2.0 fixtures (`Tests/Fixtures/corecave-1.2.0`, test-only key and certificate).
- `ZatcaSalePreflightTest`'s offline-queue assertion now matches the current queue code (synced entries are removed; held Phase 2 sales stay queued). It had failed on develop since the partner's ZATCA update.

ZATCA module suite on Laravel 13 (MySQL): 509 tests; the only failures are the 21 in `ZatcaPlannedAccountingDatabaseTest`, the same set that fails on Laravel 12 develop. Moving to corecave 2.x is a separate project that needs ZATCA Simulation re-validation.

## Tests

Run on a dedicated test database (`salepro_dev_testing`), PHP 8.3.26.

| Run | Tests | Failures + errors | Notes |
|---|---|---|---|
| Baseline, Laravel 12 (`cf26361bc`), full suite | 1768 | 172 | 150 are ZATCA module tests; 22 outside ZATCA |
| Laravel 13 (`1e6bfcc01`), ZATCA tests excluded | 1283 | 21 | All 21 also fail on the baseline; nothing new |

Comparing by test name: no test fails on Laravel 13 that passed on Laravel 12. One baseline failure (`NotificationDeliveryJobTest::test_job_transitions_pending_to_sent_on_success`) passes. The 21 remaining failures are environment- or order-dependent: database fixtures shared with other tests, `PaymentGatewayRegistryTest` passes when run alone, and several Woo and Ecommerce consistency checks. They need fixing on `develop` regardless of Laravel 13.

The ZATCA module tests are excluded because loading the module's invoice classes is a fatal error under corecave 2.x (see above); they need the partner's port first.

The first Laravel 13 run before the load-order and data-provider fixes had 38 failures; 17 were new (storefront routes answering admin URLs, and PHPUnit 12 data providers).

Smoke test on a clean install built from this branch (demo data, one sale through `SaleCommandService`): dashboard, POS, sales, sale invoice, sale returns, products, product create, couriers, payment gateways, add-ons and the stock alert report return 200 with no logged errors. `/manufacturing` is answered by the storefront, as on 6.3.2.

## Commits

- `56c4f7ef2` Dependencies: Laravel 13 (composer.json, composer.lock, vendor, package manifests)
- `6678c6bb0` Modules config: laravel-modules 13 commands and layout
- `d71521868` CSRF middleware: extend PreventRequestForgery
- `942477ea8` Woo test queue: implement the Laravel 13 Queue contract
- `40817106d` ZATCA test fixtures: Laravel 13 Connection::select signature
- `2d882d5ad` Ecommerce tests: PHPUnit 12 data provider attributes
- `cb6f106c7` Dependencies: register laravel-modules from the app, not discovery
- `1e6bfcc01` Modules: load module providers on boot, after core routes
