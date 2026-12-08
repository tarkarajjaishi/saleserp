<?php

return [
    'enabled' => env('DEMO_SEEDER_ENABLED', true),

    // Data Volume Limits
    'product_count' => 1000,
    'customer_count' => 300,
    'supplier_count' => 80,
    'sales_months' => 12,
    'warehouse_count' => 7,

    // Image Configuration
    'use_placeholders' => true,
    'placeholder_url' => 'https://placehold.co/600x400/eeeeee/333333?text=',

    // Seed Flags
    'truncate_tables' => true, // Warning: This will delete existing data

    /*
    |--------------------------------------------------------------------------
    | Login-page demo picker
    |--------------------------------------------------------------------------
    | Shown only on public demo installs, by the existing rule: USER_VERIFIED
    | unset or false and not a SaaS landlord. The URLs are placeholders until
    | the real demo addresses are set in each install's .env.
    */

    // The vertical this install demonstrates (allinone, pharmacy, restaurant,
    // electronics, repair, supermarket, ecommerce). Empty for a generic demo.
    'current' => env('DEMO_VERTICAL', ''),

    'sites' => [
        'allinone' => env('DEMO_URL_ALLINONE', 'https://demo.salepropos.com'),
        'pharmacy' => env('DEMO_URL_PHARMACY', 'https://pharmacy.demo.salepropos.com'),
        'restaurant' => env('DEMO_URL_RESTAURANT', 'https://restaurant.demo.salepropos.com'),
        'electronics' => env('DEMO_URL_ELECTRONICS', 'https://electronics.demo.salepropos.com'),
        'repair' => env('DEMO_URL_REPAIR', 'https://repair.demo.salepropos.com'),
        'supermarket' => env('DEMO_URL_SUPERMARKET', 'https://supermarket.demo.salepropos.com'),
        'ecommerce_store' => env('DEMO_URL_ECOMMERCE_STORE', 'https://shop.demo.salepropos.com'),
        'ecommerce_admin' => env('DEMO_URL_ECOMMERCE_ADMIN', 'https://shop.demo.salepropos.com/login'),
        'saas' => env('DEMO_URL_SAAS', 'https://saleprosaas.com/'),
    ],

    // WooCommerce walkthrough video; the card is hidden while this is empty.
    'woocommerce_video' => env('DEMO_WOOCOMMERCE_VIDEO_URL', ''),

    // Logins filled in by the picker. Vertical demos built by
    // salepro:demo-vertical share one demo password; a generic demo keeps its
    // historical admin/staff logins.
    'logins' => [
        'vertical' => [
            'admin' => ['name' => 'admin', 'password' => env('DEMO_PASSWORD', 'SaleProDemo#2026')],
            'cashier' => ['name' => 'cashier', 'password' => env('DEMO_PASSWORD', 'SaleProDemo#2026')],
        ],
        'generic' => [
            'admin' => ['name' => 'admin', 'password' => 'admin'],
            'cashier' => ['name' => 'staff', 'password' => 'staff'],
        ],
    ],
];
