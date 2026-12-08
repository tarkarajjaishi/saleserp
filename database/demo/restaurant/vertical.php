<?php

/*
 * Restaurant vertical demo definition. All names are fictional.
 * One site (a second branch would not add anything to a restaurant demo).
 */
return [
    'key' => 'restaurant',
    'label' => 'Restaurant',
    'seed' => 2603,
    'business' => [
        'company_name' => 'Olive and Ember Kitchen',
        'site_title' => 'Olive and Ember',
        'biller_name' => 'Olive and Ember front of house',
        'initials' => 'OE',
        'color' => '#8d4e2a',
        'currency' => ['code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$'],
        'date_format' => 'd-m-Y',
        'invoice_size' => '80mm',
        'phone' => '+1 555 0177 100',
        'email' => 'table@oliveandember.example',
        'address' => '7 Old Mill Street',
        'city' => 'Lakeford',
        'vat_number' => 'OEK-552190',
    ],
    'pos' => ['pos_type' => 'restaurant', 'presentation' => 'touch'],
    'modules' => ['restaurant'],
    'taxes' => [['name' => 'VAT 5%', 'rate' => 5]],
    'units' => [
        ['code' => 'pc', 'name' => 'Piece'],
        ['code' => 'kg', 'name' => 'Kilogram'],
        ['code' => 'L', 'name' => 'Litre'],
        ['code' => 'g', 'name' => 'Gram'],
    ],
    'opening_balances' => ['cash' => 2000, 'bank' => 50000],
    'warehouses' => [
        ['name' => 'Olive and Ember Lakeford', 'address' => '7 Old Mill Street, Lakeford', 'phone' => '+1 555 0177 100'],
    ],
    'customer_groups' => [['name' => 'General', 'percentage' => 0], ['name' => 'Corporate accounts', 'percentage' => 0]],
    'customers' => [
        ['name' => 'Lakeford Business Park Events', 'group' => 'Corporate accounts', 'company' => 'Lakeford Business Park', 'credit' => true, 'credit_limit' => 3000],
        ['name' => 'Copperleaf Studio', 'group' => 'Corporate accounts', 'company' => 'Copperleaf Studio', 'credit' => true, 'deposit' => 200],
        ['count' => 18, 'group' => 'General'],
        ['count' => 2, 'group' => 'General', 'deposit' => 50],
    ],
    'suppliers' => [
        ['company' => 'Oakhurst Butchers and Fishmongers', 'categories' => ['Ingredients: Meat and poultry', 'Ingredients: Fish and seafood']],
        ['company' => 'Greenvale Produce Market', 'categories' => ['Ingredients: Vegetables', 'Ingredients: Dessert stock']],
        ['company' => 'Northvale Catering Wholesale', 'categories' => ['Ingredients: Dry store', 'Ingredients: Sauces', 'Ingredients: Bakery'], 'credit' => true],
        ['company' => 'Meadowfield Dairy Co.', 'categories' => ['Ingredients: Dairy']],
        ['company' => 'Clearbrook Drinks and Coffee', 'categories' => ['Ingredients: Beverage stock', 'Cold drinks'], 'brands' => ['Clearbrook Drinks']],
    ],
    'expenses' => [
        ['category' => 'Rent', 'amount' => 3800, 'every_days' => 30],
        ['category' => 'Gas and electricity', 'amount' => 760, 'every_days' => 30],
        ['category' => 'Kitchen cleaning and laundry', 'amount' => 120, 'every_days' => 7],
    ],
    'history' => [
        'days' => 90,
        'sales_per_day' => [30, 55],
        'lines' => [1, 4],
        'qty' => [1, 2],
        'named_customer_share' => 0.12,
        'payment_mix' => ['cash' => 0.42, 'card' => 0.55, 'credit' => 0.03],
        'restock_every_days' => 3,
        'second_branch_share' => 0,
        'returns' => 2,
        'exchanges' => 1,
        'purchase_returns' => 1,
        'adjustments' => 2,
    ],
    'features' => [
        // WhatsApp/Catalogue QR menu: a QR code per table and for the restaurant.
        'qr_catalogue' => true,
        'restaurant' => [
            'kitchen' => 'Main kitchen',
            'floors' => ['Main hall' => 10, 'Terrace' => 6],
            'service_mix' => [1 => 0.55, 2 => 0.3, 3 => 0.15],
        ],
    ],
];
