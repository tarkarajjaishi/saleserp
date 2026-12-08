<?php

/*
 * Supermarket vertical demo definition. All names are fictional.
 */
return [
    'key' => 'supermarket',
    'label' => 'Supermarket',
    'seed' => 2606,
    'business' => [
        'company_name' => 'FreshCart Neighbourhood Market',
        'site_title' => 'FreshCart Market',
        'initials' => 'FC',
        'color' => '#c2410c',
        'currency' => ['code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$'],
        'date_format' => 'd-m-Y',
        'invoice_size' => '80mm',
        'phone' => '+1 555 0166 100',
        'email' => 'hello@freshcart-market.example',
        'address' => '88 Station Parade',
        'city' => 'Westmere',
        'vat_number' => 'FCM-901233',
    ],
    'pos' => ['pos_type' => 'regular', 'presentation' => 'barcode'],
    'modules' => ['ecommerce'],
    'taxes' => [['name' => 'VAT 5%', 'rate' => 5]],
    'units' => [
        ['code' => 'pc', 'name' => 'Piece'],
        ['code' => 'kg', 'name' => 'Kilogram'],
    ],
    'opening_balances' => ['cash' => 2500, 'bank' => 90000],
    'loyalty' => ['per_point_amount' => 10, 'minimum_amount' => 5, 'redeem_amount_per_unit_rp' => 0.05,
        'min_order_total_for_redeem' => 10, 'min_redeem_point' => 50],
    'warehouses' => [
        ['name' => 'FreshCart Westmere Store', 'address' => '88 Station Parade, Westmere', 'phone' => '+1 555 0166 100'],
        ['name' => 'FreshCart Lakeford Express', 'address' => '5 Saffron Court, Lakeford', 'phone' => '+1 555 0166 200'],
    ],
    'customer_groups' => [
        ['name' => 'General', 'percentage' => 0],
        ['name' => 'Loyalty members', 'percentage' => 0],
        ['name' => 'Business accounts', 'percentage' => 0],
    ],
    'customers' => [
        ['name' => 'Westmere Community Cafe', 'group' => 'Business accounts', 'company' => 'Westmere Community Cafe', 'credit' => true],
        ['name' => 'Hillcrest Primary School PTA', 'group' => 'Business accounts', 'company' => 'Hillcrest Primary School PTA', 'credit' => true, 'deposit' => 150],
        ['count' => 30, 'group' => 'Loyalty members'],
        ['count' => 4, 'group' => 'Loyalty members', 'deposit' => 25],
    ],
    'suppliers' => [
        ['company' => 'Greenacre Growers Co-op', 'categories' => ['Fresh fruit', 'Fresh vegetables'], 'brands' => ['Greenacre Growers']],
        ['company' => 'Meadowbrook Dairies', 'brands' => ['Meadowbrook', 'Sunny Coop', 'Littlesprout'], 'categories' => ['Meat and fish', 'Deli']],
        ['company' => 'Harvest Hearth Bakery Supply', 'brands' => ['Harvest Hearth', 'Sunrise Mill', 'Highland Bean']],
        ['company' => 'Northvale Grocery Wholesale', 'brands' => ['Golden Field', 'Casa Lumi', 'Lotus Garden', 'Spice Route', 'Bluewave', 'Polar Pantry'], 'credit' => true],
        ['company' => 'Fizzbay Beverage Distributors', 'brands' => ['Fizzbay', 'Clearspring', 'Orchard Gold', 'Crunchwell', 'Cocoa Lane']],
        ['company' => 'Brightnest Home Supplies', 'brands' => ['Brightnest', 'Softhaven', 'Purelle', 'Voltline', 'Paws and Whiskers']],
    ],
    'expenses' => [
        ['category' => 'Rent', 'amount' => 4200, 'every_days' => 30],
        ['category' => 'Electricity and refrigeration', 'amount' => 980, 'every_days' => 30],
        ['category' => 'Waste and packaging', 'amount' => 160, 'every_days' => 7],
    ],
    'history' => [
        'days' => 90,
        'sales_per_day' => [40, 80],
        'lines' => [1, 6],
        'qty' => [1, 3],
        'named_customer_share' => 0.3,
        'payment_mix' => ['cash' => 0.5, 'card' => 0.47, 'credit' => 0.03],
        'restock_every_days' => 7,
        'second_branch_share' => 0.3,
        'transfer_every_days' => 10,
        'returns' => 3,
        'exchanges' => 2,
        'purchase_returns' => 1,
        'adjustments' => 2,
    ],
    'features' => [
        // WhatsApp/Catalogue QR store: /menu/{store} with orders sent to the store's WhatsApp number.
        'qr_catalogue' => true,
    ],
];
