<?php

/*
 * Electronics and mobile shop vertical demo definition. All names are fictional.
 */
return [
    'key' => 'electronics',
    'label' => 'Electronics and mobile shop',
    'seed' => 2604,
    'business' => [
        'company_name' => 'Voltway Mobile and Electronics',
        'site_title' => 'Voltway Electronics',
        'initials' => 'VW',
        'color' => '#3559c7',
        'currency' => ['code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$'],
        'date_format' => 'd-m-Y',
        'invoice_size' => 'a4',
        'phone' => '+1 555 0144 100',
        'email' => 'sales@voltway.example',
        'address' => '21 Kingsfold Row',
        'city' => 'Southbridge',
        'vat_number' => 'VWE-305517',
    ],
    'pos' => ['pos_type' => 'regular', 'presentation' => 'touch'],
    // Installments are a core feature; repair is optional for this vertical.
    'modules' => ['cheque'],
    'taxes' => [['name' => 'VAT 5%', 'rate' => 5]],
    'units' => [['code' => 'pc', 'name' => 'Piece']],
    'opening_balances' => ['cash' => 3000, 'bank' => 140000],
    'warehouses' => [
        ['name' => 'Voltway Southbridge Store', 'address' => '21 Kingsfold Row, Southbridge', 'phone' => '+1 555 0144 100'],
        ['name' => 'Voltway Hillcrest Kiosk', 'address' => 'Unit 4, Hillcrest Park Mall', 'phone' => '+1 555 0144 200'],
    ],
    'customer_groups' => [
        ['name' => 'General', 'percentage' => 0],
        ['name' => 'Corporate', 'percentage' => 0],
    ],
    'customers' => [
        ['name' => 'Lakeford Logistics Ltd', 'group' => 'Corporate', 'company' => 'Lakeford Logistics Ltd', 'credit' => true, 'credit_limit' => 8000],
        ['name' => 'Northvale Realty Partners', 'group' => 'Corporate', 'company' => 'Northvale Realty Partners', 'credit' => true, 'credit_limit' => 6000, 'deposit' => 500],
        ['count' => 16, 'group' => 'General', 'credit' => true, 'credit_limit' => 2500],
        ['count' => 3, 'group' => 'General', 'deposit' => 60],
    ],
    'suppliers' => [
        ['company' => 'Orbix and Zentrix Distribution', 'brands' => ['Orbix', 'Zentrix']],
        ['company' => 'Lumora Authorised Supply', 'brands' => ['Lumora']],
        ['company' => 'Kairo Mobile Wholesale', 'brands' => ['Kairo Mobile'], 'credit' => true],
        ['company' => 'Chargely Accessories Trading', 'brands' => ['Chargely', 'Tunewave', 'Veltron']],
        ['company' => 'Brisa Home Appliances', 'brands' => ['Brisa Home']],
    ],
    'expenses' => [
        ['category' => 'Rent', 'amount' => 3200, 'every_days' => 30],
        ['category' => 'Utilities', 'amount' => 380, 'every_days' => 30],
        ['category' => 'Marketing and social media', 'amount' => 140, 'every_days' => 7],
    ],
    'history' => [
        'days' => 90,
        'sales_per_day' => [12, 24],
        'lines' => [1, 3],
        'qty' => [1, 2],
        'named_customer_share' => 0.35,
        'payment_mix' => ['cash' => 0.4, 'card' => 0.5, 'credit' => 0.1],
        'restock_every_days' => 10,
        'second_branch_share' => 0.3,
        'transfer_every_days' => 12,
        'returns' => 2,
        'exchanges' => 2,
        'purchase_returns' => 1,
        'scenarios' => ['installment_sale' => 6],
    ],
];
