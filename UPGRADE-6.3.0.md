# Upgrade SalePro 6.2.0 to 6.3.0

1. Back up the database, application files, uploads, and `.env`. Test the upgrade on a copy first.
2. Run `php artisan salepro:preflight-duplicate-emails` before migrating. It reads only and lists account IDs grouped by duplicate email, returning a nonzero exit code if any exist. The matching MySQL query is:

   ```sql
   SELECT duplicates.first_id, GROUP_CONCAT(u.id ORDER BY u.id SEPARATOR ', ') AS account_ids
   FROM users AS u
   JOIN (
       SELECT email, MIN(id) AS first_id
       FROM users
       WHERE COALESCE(is_deleted, 0) = 0 AND email IS NOT NULL
       GROUP BY email
       HAVING COUNT(*) > 1
   ) AS duplicates ON u.email = duplicates.email
   WHERE COALESCE(u.is_deleted, 0) = 0
   GROUP BY duplicates.first_id
   ORDER BY duplicates.first_id;
   ```

   Both checks use the existing email collation and include inactive accounts that have not been deleted. Resolve each duplicate with the account owners before rerunning the migration; it does not change their passwords or silently merge accounts.
3. Replace the application files with the 6.3.0 package. Preserve the installation's `.env`, `storage`, and uploaded files under `public`.
4. Run `php artisan migrate --force` from the application directory. The card-data migration masks legacy numbers in `payment_with_credit_card.data`. **Masking is irreversible**; use the backup if the original data is needed for a permitted purpose.
5. Run `php artisan optimize:clear`, restart PHP to refresh OPcache, set `VERSION=6.3.0` in `.env`, and check the dashboard, POS, storefront, sales, and payment settings.

New POS gateway methods start disabled and carry a beta label in Payment Gateways. Enable a provider only after testing its credentials and payment flow in its sandbox. Existing merchant settings are preserved.

The supported mobile business API is included. The mobile app is a separate product and is not included in this package.

For ZATCA onboarding on Windows, the PHP OpenSSL extension needs a readable `openssl.cnf` to generate and export the signing key. SalePro looks beside the running PHP binary (`extras/ssl/openssl.cnf` or `openssl.cnf`) and in the sibling Apache `bin` directory, as used by Laragon and XAMPP. If the file is elsewhere, set `OPENSSL_CONF` to its full path in the web and scheduled PHP environments. A missing or unreadable file now produces a specific ZATCA error instead of saving a CSR without a usable private key. Existing invoice signing uses the stored key and certificate; test onboarding and signing on the buyer's host before issuing live invoices.
