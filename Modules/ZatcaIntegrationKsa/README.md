# SalePro ZATCA Integration KSA

This isolated SalePro module provides an explicit `disabled`, `phase1`, or
`phase2` mode. Phase 1 remains powered by the existing `salla/zatca` package.
Phase 2 uses `corecave/laravel-zatca` 1.2.0 behind a SalePro-owned adapter.

The CoreCave service provider is deliberately excluded from Composer package
discovery. Its global certificate and hash tables are not suitable for
SalePro's tenant- and warehouse-specific EGS state. This module owns encrypted
credentials, one atomic counter/hash chain per warehouse EGS, immutable source
snapshots, and the submission audit log.

## Laravel 13 and the pinned 1.2.0 engine

Upstream `corecave/laravel-zatca` 1.2.0 declares Laravel 10–12 only, and
upstream 2.x is an incompatible rewrite that this module cannot use. SalePro
therefore installs 1.2.0 from the tracked local copy in
`packages/corecave/laravel-zatca` (a Composer path repository, pinned to
`1.2.0` in the root `composer.json`). The only change to that copy is the
widened `illuminate/*` version constraint; see its `SALEPRO-CHANGES.md`.

`Tests/Unit/ZatcaLaravel13ParityTest.php` proves offline that the installed
source is byte-identical to upstream 1.2.0 and that XML, invoice hash, signed
XML structure and QR output for invoices, credit notes and debit notes (B2B and
B2C) equal the fixture in `Tests/Fixtures/corecave-1.2.0`. The key and
certificate in that folder are throwaway test material, not ZATCA credentials.

Do not replace this with `composer require corecave/laravel-zatca:^2.0`.

## Safe rollout

1. Back up the application and every tenant database.
2. Deploy the code and run the normal SalePro/module migrations for each tenant.
3. Keep the existing mode on Phase 1 while configuring every Saudi warehouse.
4. Complete Developer/Sandbox onboarding, then use **Prepare Simulation** so
   the Sandbox credentials and document history remain immutable.
5. Obtain the Simulation compliance CSID using a fresh ZATCA OTP, run all six
   checks, and request the operational CSID for that environment.
6. Activate Simulation and validate at least one reported Simplified/B2C and
   one cleared Standard/B2B document when the EGS supports both types.
7. Use **Prepare Production**. Review the cloned legal identity and onboard it
   with a new OTP. Production credentials are never copied from Simulation.
8. Set an intentional activation time for the Production EGS.
9. Set `ZATCA_PRODUCTION_ENABLED=true` only after simulation evidence and the
   generated XML/QR have been independently validated against the official
   ZATCA SDK/validator. Clear the Laravel configuration cache afterward.
10. Select the Production EGS using **Use this EGS**, then switch SalePro to
    Phase 2 and perform one controlled genuine transaction.

ZATCA functionality-map codes are enforced as `1000` Standard/B2B, `0100`
Simplified/B2C, and `1100` both.

## Retry worker

Temporary API failures remain in the immutable document log. The module
registers `zatca:retry-pending` in Laravel's scheduler every minute and retries
documents in EGS/ICV order with capped exponential backoff. The production server must run Laravel's scheduler,
for example with the platform's normal once-per-minute `php artisan schedule:run`
cron entry. `php artisan schedule:list` must show `zatca:retry-pending`.
On SalePro SaaS, the registered schedule uses `tenants:run` so each tenant's
database and independent EGS hash chains are processed in tenant context.

This is a scheduled command, not a Laravel queued job. Setting
`ZATCA_QUEUE_CONNECTION` or `ZATCA_QUEUE_NAME`, or starting `queue:work`, does
not activate this module's retries. Confirm the scheduler actually executes
on the target server; listing its schedule is not execution evidence. Review
other registered tasks before running the entire scheduler (demo deployments
may contain data-reset tasks). For a scoped manual run use
`php artisan zatca:retry-pending --limit=1`.

Invoice creation and retries use the separate `ZATCA_LOCK_STORE` cache store,
defaulting to `file` on a single server even when the application's default
cache is `array`. Array/null stores are refused. Configure a shared atomic-lock
store such as Redis or database for multiple application servers and verify
that all processes use the same store. Store setup, permissions, database cache
tables and tenant connections must be checked on the actual deployment.
Lock keys include the database and warehouse. Stale signing/submission states
are eligible for recovery; already accepted documents are not resubmitted.

Standard/B2B invoices remain blocked from issue/printing until the API outcome
is `CLEARED`. A signed Simplified/B2C invoice can be printed during a temporary
reporting outage and is retried for reporting within the legal reporting window.

## Credential renewal

Use **Renew operational CSID** with a fresh OTP before certificate expiry. The
module refuses renewal while the EGS has unresolved documents, generates fresh
key material, and replaces the operational certificate only after ZATCA accepts
the renewal request.

The module intentionally blocks unsupported cases rather than sending a
possibly incorrect invoice. The current adapter accepts SAR documents with
positive standard-rate VAT lines. Foreign currencies, exemption reasons, and
SalePro order-level adjustments must pass the totals preflight before any API
submission. Failed documents remain visible and retryable in the document log.

Never copy production secrets into logs, support tickets, screenshots, or
source control. The database columns are encrypted with SalePro's `APP_KEY`;
losing that key makes the credentials unrecoverable.
