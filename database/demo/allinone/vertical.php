<?php

/*
 * All-in-one vertical demo definition: every core feature and every
 * installed module except Tailoring (Hisabi-only; not installed in core).
 * All names are fictional.
 */
return [
    'key' => 'allinone',
    'label' => 'All-in-one store',
    'seed' => 2601,
    'business' => [
        'company_name' => 'Brightway General Store',
        'site_title' => 'Brightway Store',
        'initials' => 'BW',
        'color' => '#5643d2',
        'currency' => ['code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$'],
        'date_format' => 'd-m-Y',
        'invoice_size' => '80mm',
        'phone' => '+1 555 0111 100',
        'email' => 'hello@brightway-store.example',
        'address' => '1 Copperleaf Road',
        'city' => 'Northvale',
        'vat_number' => 'BWS-120044',
    ],
    'pos' => ['pos_type' => 'regular', 'presentation' => 'barcode'],
    'modules' => [
        'ecommerce', 'woocommerce', 'asset', 'cheque', 'manufacturing', 'repair', 'project', 'restaurant',
        'socialcommerce', 'aiassistant', 'vcardnfc', 'indiagst', 'zatcaintegrationksa',
    ],
    'taxes' => [['name' => 'VAT 5%', 'rate' => 5]],
    'units' => [
        ['code' => 'pc', 'name' => 'Piece'],
        ['code' => 'kg', 'name' => 'Kilogram'],
        ['code' => 'strip', 'name' => 'Strip'],
        ['code' => 'box10', 'name' => 'Box (10 strips)', 'base' => 'strip', 'operator' => '*', 'value' => 10],
    ],
    'opening_balances' => ['cash' => 3000, 'bank' => 120000],
    'loyalty' => ['per_point_amount' => 10, 'minimum_amount' => 5, 'redeem_amount_per_unit_rp' => 0.05,
        'min_order_total_for_redeem' => 10, 'min_redeem_point' => 50],
    'warehouses' => [
        ['name' => 'Brightway Northvale Superstore', 'address' => '1 Copperleaf Road, Northvale', 'phone' => '+1 555 0111 100'],
        ['name' => 'Brightway Westmere Outlet', 'address' => '19 Willowbrook Way, Westmere', 'phone' => '+1 555 0111 200'],
    ],
    'customer_groups' => [
        ['name' => 'General', 'percentage' => 0],
        ['name' => 'Members', 'percentage' => 0],
        ['name' => 'Trade accounts', 'percentage' => 0],
    ],
    'customers' => [
        ['name' => 'Northvale Office Supplies Co.', 'group' => 'Trade accounts', 'company' => 'Northvale Office Supplies Co.', 'credit' => true, 'credit_limit' => 6000],
        ['name' => 'Lakeford Youth Club', 'group' => 'Trade accounts', 'company' => 'Lakeford Youth Club', 'credit' => true, 'deposit' => 250],
        ['count' => 20, 'group' => 'Members', 'credit' => true, 'credit_limit' => 1500],
        ['count' => 4, 'group' => 'General', 'deposit' => 50],
    ],
    'suppliers' => [
        ['company' => 'Northvale Grocery Wholesale', 'brands' => ['Golden Field', 'Casa Lumi', 'Meadowbrook', 'Sunny Coop', 'Harvest Hearth', 'Fizzbay', 'Clearspring', 'Orchard Gold', 'Crunchwell', 'Cocoa Lane', 'Brightnest', 'Softhaven'], 'categories' => ['Fresh fruit', 'Fresh vegetables', 'Meat and fish', 'Deli']],
        ['company' => 'Orbix and Zentrix Distribution', 'brands' => ['Orbix', 'Zentrix', 'Lumora', 'Kairo Mobile'], 'credit' => true],
        ['company' => 'Chargely Accessories Trading', 'brands' => ['Chargely', 'Tunewave', 'Veltron', 'Brisa Home']],
        ['company' => 'Medivale Distribution', 'brands' => ['Medivale', 'Corvane Labs', 'Pharmaline', 'Asteris Health', 'Novacura', 'Kelden Pharma', 'Sunmeadow Nutrition', 'Littlenest', 'Brightcare', 'Vitalis Devices']],
        ['company' => 'Northline Apparel Wholesale', 'brands' => ['Northline Apparel', 'Stridewell']],
    ],
    'expenses' => [
        ['category' => 'Rent', 'amount' => 4800, 'every_days' => 30],
        ['category' => 'Utilities', 'amount' => 620, 'every_days' => 30],
        ['category' => 'Marketing', 'amount' => 150, 'every_days' => 7],
    ],
    'history' => [
        'days' => 90,
        'sales_per_day' => [25, 45],
        'lines' => [1, 4],
        'qty' => [1, 2],
        'named_customer_share' => 0.3,
        'payment_mix' => ['cash' => 0.45, 'card' => 0.45, 'credit' => 0.1],
        'restock_every_days' => 10,
        'second_branch_share' => 0.3,
        'transfer_every_days' => 10,
        'returns' => 3,
        'exchanges' => 2,
        'purchase_returns' => 1,
        'adjustments' => 2,
        'scenarios' => ['installment_sale' => 4],
        'sale_notes' => ['Gift receipt requested.', 'Customer collecting the rest of the order next week.'],
    ],
    'features' => [
        'batches' => ['near_expiry' => 2, 'expired' => 1],
        'repair' => [
            'jobs_per_day' => [0, 1],
            'devices' => [['Smartphone', 'Orbix', 'S9'], ['Smartphone', 'Kairo', 'Note 12'], ['Tablet', 'Lumora', 'Pad 11']],
            'issues' => [
                ['title' => 'Software reinstall', 'charge' => 20, 'parts' => []],
                ['title' => 'Battery health check and calibration', 'charge' => 12, 'parts' => []],
                ['title' => 'Charging port cleaning', 'charge' => 10, 'parts' => []],
            ],
        ],
    ],
];
