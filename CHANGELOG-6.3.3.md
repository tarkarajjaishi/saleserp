# SalePro 6.3.3

## New

- SalePro now runs on Laravel 13. PHP 8.3 or newer is still required, as in 6.3.2.
- eCommerce Google and Facebook sign-in keys are entered in eCommerce Settings → Customer sign-in, with the callback URL shown ready to copy. They are saved in this installation's database and the client secret is stored encrypted. The `GOOGLE_*` and `FB_*` entries in `.env` are no longer used.

## Improved

- eCommerce Settings is grouped into sections (Store, Appearance, Contact, Orders & checkout, Payment QR codes, Customer sign-in, Marketing & tracking, Advanced) with links to each section at the top.
- The customer login page shows "Resend verification email" only when it is needed: right after registering, after a failed login, or when the customer opens "Didn't get the verification email?".
- ZATCA (Saudi Arabia) keeps the same invoice signing engine (corecave/laravel-zatca 1.2.0) on Laravel 13. It is bundled under `packages/corecave/laravel-zatca`; the XML, invoice hash, signature and QR output are unchanged.
- The page that asks a social sign-in customer for an email no longer mentions SalePro.
- Invoice Settings → Add Invoice no longer offers the A4 B2B invoice types or the B2B payment details fields.

## Fixed

- A new customer who signs up with Google or Facebook is signed in after clicking the verification link and returned to where they started, such as checkout with their cart. Before, they were sent to the login page.
- A Facebook customer who had to type an email is linked to their Facebook account after verifying, so the next "Continue with Facebook" signs them straight in.
- The eCommerce Settings favicon preview shows the favicon instead of depending on the logo.
- The Add Product and Edit Product pages list your categories again. A category list cached while no categories existed stayed empty; saving, editing or deleting a category now refreshes it.
- POS sales saved while offline are no longer lost or stuck when the connection returns. Each offline sale now has its own duplicate-protection key; before, a second identical sale was dropped and a different one was refused. Sales already waiting in a browser's offline queue are recovered too.
- Offline sales sync only under the cashier who made them. A sale the server refuses (for example, no stock) is kept with the reason and is retried from the cloud icon, not every 10 seconds.
- General Setting can be opened only by roles with the General Setting permission. Before, the page could be viewed (not saved) without it.
- Pages opened for a record that does not exist show "not found" instead of a server error (barcode, custom field, damage stock, discount plan, income, challan, packing slip, recipe, production, storefront collection, blog post and menu pages).
- WooCommerce Sync Log has its search, sorting and paging again.
- The Warehouse Stock report chart no longer raises a script error.
- With demo mode on, Edit Product says the change is not allowed instead of reporting success.
