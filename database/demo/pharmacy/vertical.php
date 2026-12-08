<?php

/*
 * Pharmacy vertical demo definition. All names are fictional.
 * See database/demo/README.md for the meaning of each key.
 */
return [
    'key' => 'pharmacy',
    'label' => 'Pharmacy',
    'seed' => 2602,
    'business' => [
        'company_name' => 'Greenleaf Community Pharmacy',
        'site_title' => 'Greenleaf Pharmacy',
        'initials' => 'GP',
        'color' => '#2e7d5b',
        'currency' => ['code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$'],
        'date_format' => 'd-m-Y',
        'invoice_size' => '80mm',
        'phone' => '+1 555 0142 100',
        'email' => 'hello@greenleaf-pharmacy.example',
        'address' => '14 Juniper Lane',
        'city' => 'Northvale',
        'vat_number' => 'GLP-448210',
    ],
    'pos' => ['pos_type' => 'regular', 'presentation' => 'barcode'],
    // Core and accounting are always on; these are the optional modules.
    'modules' => ['cheque'],
    'taxes' => [['name' => 'No VAT (medicines)', 'rate' => 0], ['name' => 'VAT 5%', 'rate' => 5]],
    'units' => [
        ['code' => 'pc', 'name' => 'Piece'],
        ['code' => 'strip', 'name' => 'Strip'],
        ['code' => 'box10', 'name' => 'Box (10 strips)', 'base' => 'strip', 'operator' => '*', 'value' => 10],
    ],
    'warehouses' => [
        ['name' => 'Greenleaf Main Branch', 'address' => '14 Juniper Lane, Northvale', 'phone' => '+1 555 0142 100'],
        ['name' => 'Greenleaf Riverside Branch', 'address' => '3 Harbour View, Easthollow', 'phone' => '+1 555 0142 200'],
    ],
    'customer_groups' => [
        ['name' => 'General', 'percentage' => 0],
        ['name' => 'Clinics and doctors', 'percentage' => 0],
    ],
    // Named customers; walk-in is the seeded default customer.
    'customers' => [
        ['name' => 'Northvale Family Clinic', 'group' => 'Clinics and doctors', 'company' => 'Northvale Family Clinic', 'credit' => true],
        ['name' => 'Dr. Leon Fairbank', 'group' => 'Clinics and doctors', 'credit' => true],
        ['name' => 'Lakeford Care Home', 'group' => 'Clinics and doctors', 'company' => 'Lakeford Care Home', 'credit' => true, 'deposit' => 300],
        ['count' => 14, 'group' => 'General'],
        ['count' => 3, 'group' => 'General', 'deposit' => 40],
    ],
    'suppliers' => [
        ['company' => 'Medivale Distribution', 'brands' => ['Medivale', 'Brightcare', 'Vitalis Devices']],
        ['company' => 'Corvane Wholesale Pharma', 'brands' => ['Corvane Labs', 'Pharmaline', 'Asteris Health']],
        ['company' => 'Novacura Supply Co.', 'brands' => ['Novacura', 'Kelden Pharma'], 'credit' => true],
        ['company' => 'Sunmeadow and Littlenest Traders', 'brands' => ['Sunmeadow Nutrition', 'Littlenest']],
    ],
    'expenses' => [
        ['category' => 'Rent', 'amount' => 1800, 'every_days' => 30],
        ['category' => 'Utilities', 'amount' => 240, 'every_days' => 30],
        ['category' => 'Cold-chain and cleaning', 'amount' => 90, 'every_days' => 7],
    ],
    'history' => [
        'days' => 90,
        'sales_per_day' => [22, 38],
        'lines' => [1, 4],
        'qty' => [1, 3],
        'named_customer_share' => 0.25,
        'payment_mix' => ['cash' => 0.62, 'card' => 0.30, 'credit' => 0.08],
        'restock_every_days' => 14,
        'second_branch_share' => 0.35,
        'transfer_every_days' => 15,
        'returns' => 3,
        'exchanges' => 2,
        'purchase_returns' => 1,
        'sale_notes' => [
            'Prescription from Northvale Family Clinic reviewed by pharmacist.',
            'Rx: take one tablet twice daily after food for 5 days.',
            'Rx: complete the full antibiotic course.',
            'Counselled on dosage and storage.',
        ],
    ],
    'features' => [
        'batches' => ['near_expiry' => 4, 'expired' => 1],
    ],
];
