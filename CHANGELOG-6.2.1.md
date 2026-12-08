# SalePro 6.2.1

This update improves everyday sales and store workflows and fixes several issues found in 6.2.0.

## What changed

- The dashboard, product list, POS, and sales report now make substantially fewer database queries.
- The POS opens with the available warehouse products, even when none are marked Featured. Category badges match the products available in the selected warehouse.
- A domain that is not authorized for an installation now receives a clear access error instead of a misleading database error.
- Products created by an administrator can appear in the online store with usable links. Store settings also accept an empty theme color and apply the standard color.
- Restaurant orders in a hybrid warehouse can be found and taken through kitchen preparation and settlement.
- Card details are no longer stored as raw numbers. Existing stored card numbers are masked during the upgrade.
- POS and customer phone fields no longer contact a third-party country lookup service when opened.
- Sale exchanges start with one replacement item and show the same total that is submitted.

## Updating

Back up your files and database, replace the application files with the 6.2.1 package, and follow `UPGRADE-6.2.1.md` for the migration and cache steps. The card-number masking in this update cannot be reversed.
