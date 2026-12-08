<?php

/*
 * Service/repair centre vertical demo definition. All names are fictional.
 * Repair jobs move through pending -> diagnosed -> in_progress -> completed
 * -> delivered across the history; the newest jobs stay at earlier statuses.
 */
$phone = fn (string $brand, string $model) => ['Smartphone', $brand, $model];
$laptop = fn (string $brand, string $model) => ['Laptop', $brand, $model];

return [
    'key' => 'repair',
    'label' => 'Service and repair centre',
    'seed' => 2605,
    'business' => [
        'company_name' => 'FixPoint Device Repair Centre',
        'site_title' => 'FixPoint Repairs',
        'initials' => 'FP',
        'color' => '#0f7c8c',
        'currency' => ['code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$'],
        'date_format' => 'd-m-Y',
        'invoice_size' => 'a4',
        'phone' => '+1 555 0188 100',
        'email' => 'bookings@fixpoint.example',
        'address' => '12 Linden Avenue',
        'city' => 'Easthollow',
        'vat_number' => 'FPR-778104',
    ],
    'pos' => ['pos_type' => 'regular', 'presentation' => 'barcode'],
    'modules' => ['repair'],
    'taxes' => [['name' => 'VAT 5%', 'rate' => 5]],
    'units' => [['code' => 'pc', 'name' => 'Piece']],
    'opening_balances' => ['cash' => 1200, 'bank' => 30000],
    'warehouses' => [
        ['name' => 'FixPoint Easthollow Workshop', 'address' => '12 Linden Avenue, Easthollow', 'phone' => '+1 555 0188 100'],
        ['name' => 'FixPoint Northvale Drop-off', 'address' => '40 Marigold Close, Northvale', 'phone' => '+1 555 0188 200'],
    ],
    'customer_groups' => [['name' => 'General', 'percentage' => 0], ['name' => 'Business clients', 'percentage' => 0]],
    'customers' => [
        ['name' => 'Southbridge Taxi Co-op', 'group' => 'Business clients', 'company' => 'Southbridge Taxi Co-op', 'credit' => true, 'credit_limit' => 2500],
        ['name' => 'Easthollow Dental Practice', 'group' => 'Business clients', 'company' => 'Easthollow Dental Practice', 'credit' => true, 'deposit' => 150],
        ['count' => 24, 'group' => 'General'],
    ],
    'suppliers' => [
        ['company' => 'PartsPro Components Ltd', 'brands' => ['PartsPro'], 'credit' => true],
        ['company' => 'CellCore Battery Supply', 'brands' => ['CellCore']],
        ['company' => 'OptiFix Camera Parts', 'brands' => ['OptiFix', 'Veltron']],
        ['company' => 'Chargely Accessories Trading', 'brands' => ['Chargely', 'Tunewave']],
    ],
    'expenses' => [
        ['category' => 'Workshop rent', 'amount' => 1400, 'every_days' => 30],
        ['category' => 'Utilities', 'amount' => 210, 'every_days' => 30],
        ['category' => 'Tools and consumables', 'amount' => 45, 'every_days' => 7],
    ],
    'history' => [
        'days' => 90,
        'sales_per_day' => [4, 10],
        'lines' => [1, 2],
        'qty' => [1, 1],
        'named_customer_share' => 0.4,
        'payment_mix' => ['cash' => 0.55, 'card' => 0.4, 'credit' => 0.05],
        'restock_every_days' => 10,
        'second_branch_share' => 0.15,
        'transfer_every_days' => 14,
        'returns' => 2,
        'exchanges' => 1,
        'purchase_returns' => 1,
    ],
    'features' => [
        'repair' => [
            'jobs_per_day' => [2, 5],
            'issues' => [
                ['title' => 'Cracked screen', 'charge' => 25, 'parts' => ['RP0001', 'RP0038'], 'device' => $phone('Orbix', 'S9')],
                ['title' => 'Cracked screen', 'charge' => 25, 'parts' => ['RP0002', 'RP0038'], 'device' => $phone('Orbix', 'A5')],
                ['title' => 'Cracked screen', 'charge' => 25, 'parts' => ['RP0003', 'RP0038'], 'device' => $phone('Lumora', '14')],
                ['title' => 'Display not working', 'charge' => 25, 'parts' => ['RP0004', 'RP0038'], 'device' => $phone('Lumora', '13')],
                ['title' => 'Cracked screen', 'charge' => 25, 'parts' => ['RP0005', 'RP0038'], 'device' => $phone('Kairo', 'Note 12')],
                ['title' => 'Touch not responding', 'charge' => 25, 'parts' => ['RP0006'], 'device' => $phone('Zentrix', 'Edge 5')],
                ['title' => 'Battery drains quickly', 'charge' => 15, 'parts' => ['RP0009', 'RP0038'], 'device' => $phone('Orbix', 'S9')],
                ['title' => 'Battery swollen', 'charge' => 15, 'parts' => ['RP0011', 'RP0038'], 'device' => $phone('Lumora', '14')],
                ['title' => 'Phone will not hold charge', 'charge' => 15, 'parts' => ['RP0013'], 'device' => $phone('Kairo', 'Note 12')],
                ['title' => 'Not charging', 'charge' => 18, 'parts' => ['RP0016'], 'device' => $phone('Orbix', 'S9')],
                ['title' => 'Loose charging port', 'charge' => 18, 'parts' => ['RP0017'], 'device' => $phone('Lumora', '14')],
                ['title' => 'Blurry rear camera', 'charge' => 20, 'parts' => ['RP0021'], 'device' => $phone('Orbix', 'S9')],
                ['title' => 'Cracked camera lens', 'charge' => 10, 'parts' => ['RP0024'], 'device' => $phone('Orbix', 'S9')],
                ['title' => 'No sound on calls', 'charge' => 15, 'parts' => ['RP0026'], 'device' => $phone('Kairo', 'Note 12')],
                ['title' => 'Cracked back glass', 'charge' => 22, 'parts' => ['RP0028', 'RP0038'], 'device' => $phone('Orbix', 'S9')],
                ['title' => 'Water damage', 'charge' => 35, 'parts' => ['RP0039'], 'device' => $phone('Zentrix', 'Edge 5')],
                ['title' => 'Slow and freezing', 'charge' => 20, 'parts' => [], 'device' => $phone('Kairo', 'Go')],
                ['title' => 'Overheating and loud fan', 'charge' => 28, 'parts' => ['RP0033', 'RP0037'], 'device' => $laptop('Veltron', 'BookAir 15')],
                ['title' => 'Keys not working', 'charge' => 25, 'parts' => ['RP0032'], 'device' => $laptop('Veltron', 'BookAir 15')],
                ['title' => 'Upgrade to SSD', 'charge' => 30, 'parts' => ['RP0035'], 'device' => $laptop('Zentrix', 'WorkPad 14')],
                ['title' => 'Will not power on', 'charge' => 18, 'parts' => ['RP0034'], 'device' => $laptop('Zentrix', 'WorkPad 14')],
                ['title' => 'Virus pop-ups', 'charge' => 30, 'parts' => [], 'device' => $laptop('Veltron', 'BookAir 15')],
            ],
        ],
    ],
];
