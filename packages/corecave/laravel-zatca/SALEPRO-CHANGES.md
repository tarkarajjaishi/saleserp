# SalePro local copy of corecave/laravel-zatca 1.2.0

This folder is a tracked, local copy of the upstream package, used by
`Modules/ZatcaIntegrationKsa` as its Phase 2 engine. It exists for one reason:
upstream v1.2.0 declares support for Laravel 10–12 only, and SalePro now runs
Laravel 13.

## Origin

- Package: `corecave/laravel-zatca`
- Version: `v1.2.0` (released 2025-12-16)
- Upstream repository: https://github.com/nadyshalaby/laravel-zatca
- Upstream commit: `e57754a4101fffc2a0aab7aa443b1d29ef7025d2` (the reference Packagist lists for v1.2.0)
- Licence: MIT (see `LICENSE`, kept unchanged). The MIT licence permits use,
  modification and redistribution provided the copyright and permission notice
  are retained, which they are.

## Changes from upstream

Only `composer.json` was changed. No PHP source file was touched.

| File | Change | Why |
|---|---|---|
| `composer.json` | `illuminate/support` and `illuminate/database`: `^10.0\|^11.0\|^12.0` → `^10.0\|^11.0\|^12.0\|^13.0` | Allow installation next to Laravel 13 |
| `composer.json` | Added `"version": "1.2.0"` | A path repository has no git tag to read the version from |
| `SALEPRO-CHANGES.md` | Added (this file) | Record of the above |

XML generation, signing, hashing, QR encoding, CSR generation, the API client
and all invoice arithmetic are byte-for-byte upstream v1.2.0.

## Why not upstream v2.x

Upstream v2.0.0/v2.1.0 are the only releases that declare Laravel 13 support,
but they are a rewrite with a different contract (string amounts, caller-supplied
VAT groups and totals, XML writers split into new classes, new constructor
signatures). The SalePro module extends v1.2.0 internals, so v2.x either fails
fatally or would silently drop SalePro's XML corrections. Moving to v2.x is a
separate project that needs ZATCA Simulation re-validation.

## How this is enforced

`Modules/ZatcaIntegrationKsa/Tests/Unit/ZatcaLaravel13ParityTest.php` fails if:

- any file under `src/` differs from the recorded upstream v1.2.0 hashes
  (`Tests/Fixtures/corecave-1.2.0/source-sha256.json`),
- `composer.json` here differs from upstream in anything but the two items above,
- the installed package is not this 1.2.0 copy, or
- XML, invoice hash, signature structure or QR output differ from the recorded
  v1.2.0 fixture (`Tests/Fixtures/corecave-1.2.0/parity.json`).

## Rules

- Do not edit anything under `src/`. A fiscal behaviour change belongs in the
  SalePro module and needs ZATCA Simulation validation.
- Do not run `composer update corecave/laravel-zatca` expecting a newer
  release; the root `composer.json` pins `1.2.0` from this folder on purpose.
- This folder must be deployed with the application. `composer install` copies
  it into `vendor/` and fails if it is missing.
