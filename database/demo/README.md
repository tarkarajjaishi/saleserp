# Vertical demo data files

Each folder under `database/demo/` defines one vertical demo, built by
`php artisan salepro:demo-vertical {vertical}`. Edit these files to change a
demo's catalogue or business without changing code. The builder uses a fixed
seed per vertical, so a rebuild on the same date produces the same data.

```
database/demo/
  shared/people.php        fictional first/last names, streets, cities
  {vertical}/vertical.php  business, modules, people, history profile, features
  {vertical}/products.php  the catalogue (returns a list of product rows)
  IMAGE-LICENSES.md        image and font licences
```

## vertical.php keys

| Key | Meaning |
|---|---|
| `key`, `label`, `seed` | Vertical id, display name, random seed (change it to get different but still repeatable data). |
| `business` | `company_name`, `site_title`, `initials` and `color` (generated logo), `currency`, `date_format`, `invoice_size` (`a4`, `80mm`, `58mm`), `phone`, `email`, `address`, `city`, `vat_number`, optional `biller_name`, `bank_name`. |
| `pos` | `pos_type` for the warehouses (`regular`, `restaurant`, `both`) and the suggested `presentation` (`barcode` or `touch`; SalePro does not store it, see docs/vertical-demos.md). |
| `modules` | Optional modules switched on through `ModuleAccessService`. Everything else is switched off. Core and accounting are always on. |
| `taxes`, `units` | Tax rates and units. A unit with `base`, `operator`, `value` converts to its base unit (for example a box of 10 strips). |
| `opening_balances` | Opening cash and bank, posted against opening equity when accounting is activated. |
| `loyalty` | Optional reward-point settings (points are then earned automatically on sales). |
| `warehouses` | First entry renames the seeded warehouse; the rest are created. |
| `customer_groups`, `customers` | Named customers (`name`) or generated ones (`count`). `credit` allows credit sales, `deposit` adds an opening deposit. |
| `suppliers` | `company` plus the `brands` and/or `categories` it supplies. `credit: true` leaves part of its purchases unpaid. |
| `expenses` | Recurring expenses: `category`, `amount`, `every_days`. |
| `history` | `days` (default 90, ending yesterday), `sales_per_day` [min, max], `lines` and `qty` per sale, `named_customer_share`, `payment_mix`, `restock_every_days`, `second_branch_share`, `transfer_every_days`, counts of `returns`, `exchanges`, `purchase_returns`, `adjustments`, extra `scenarios`, and optional `sale_notes`. |
| `features` | `batches` (near-expiry and expired batches), `restaurant` (kitchen, floors and tables, order-type mix), `repair` (jobs per day, devices, issues with parts and labour charge). |

## products.php rows

| Field | Meaning |
|---|---|
| `code`, `name`, `category`, `brand` | Identity. Codes must be unique within the vertical. Weighed items use 7-digit codes (scale barcodes). |
| `unit`, `purchase_unit` | Unit codes from `vertical.php`. |
| `cost`, `price` | Per sale unit, before tax. |
| `tax` | Optional tax name. |
| `stock`, `alert` | Opening and restock target (base units, across branches) and alert quantity. |
| `weight` | Popularity 1-5 for the random sales. `qty` overrides the quantity range. |
| `type` | `standard` (default), `service`, or `combo` with `components` [[code, qty], ...]. Combo components are deducted on sale; the restaurant uses this for recipes. |
| `variants` | `options` (for example Size and Colour lists) and optional `extra` price per first-option value. |
| `details` | Product details. The pharmacy keeps `Generic: ... | Strength: ... | Form: ... | Rx: yes/no` here until the 6.5 generic-name field exists. |
| `flags` | `batch`, `imei`, `warranty` [n, unit], `embedded` (sold by weight), `decimal`, `promo` (promotion price), `featured`, `kitchen`, `low_stock` (starts at its alert level, never restocked), `not_for_sale` (ingredients), `installment`. |
