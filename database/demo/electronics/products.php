<?php

/*
 * Electronics and mobile shop demo catalogue (~120 items). Brands and model
 * names are fictional. Phones and tablets are IMEI-tracked (one product per
 * storage size); accessories carry colour or storage variants.
 */

$rows = [];
$n = 0;
$add = function (array $row) use (&$rows, &$n) {
    $n++;
    $rows[] = $row + ['code' => sprintf('EL%04d', $n)];
};

// Phones: brand => [[model, [storage => cost]], ...]
$phones = [
    'Orbix' => [['Orbix S9', ['128 GB' => 410, '256 GB' => 470]], ['Orbix A5', ['64 GB' => 150, '128 GB' => 175]], ['Orbix Fold Z', ['256 GB' => 890, '512 GB' => 980]]],
    'Lumora' => [['Lumora 14', ['128 GB' => 520, '256 GB' => 590]], ['Lumora 14 Lite', ['128 GB' => 360]], ['Lumora 13', ['128 GB' => 430]]],
    'Kairo Mobile' => [['Kairo Note 12', ['128 GB' => 210, '256 GB' => 245]], ['Kairo 11 Pro', ['256 GB' => 330]], ['Kairo Go', ['32 GB' => 75, '64 GB' => 90]]],
    'Zentrix' => [['Zentrix Edge 5', ['128 GB' => 280, '256 GB' => 320]], ['Zentrix Play', ['64 GB' => 120]]],
];
foreach ($phones as $brand => $models) {
    foreach ($models as [$model, $storages]) {
        foreach ($storages as $storage => $cost) {
            $add([
                'name' => "{$model} {$storage} smartphone", 'category' => 'Smartphones', 'brand' => $brand, 'unit' => 'pc',
                'cost' => $cost, 'price' => round($cost * 1.16 / 5) * 5 - 1, 'stock' => 8, 'alert' => 2,
                'weight' => $cost < 200 ? 4 : ($cost < 450 ? 3 : 1), 'qty' => [1, 1],
                'details' => "{$model}, {$storage} storage, dual SIM, 12-month manufacturer warranty.",
                'flags' => ['imei' => true, 'warranty' => [12, 'months'], 'installment' => $cost >= 200],
            ]);
        }
    }
}
foreach ([['Orbix Tab 8', 'Orbix', 190], ['Lumora Pad 11', 'Lumora', 380], ['Kairo Tab Kids', 'Kairo Mobile', 95]] as [$model, $brand, $cost]) {
    $add([
        'name' => "{$model} tablet 64 GB", 'category' => 'Tablets', 'brand' => $brand, 'unit' => 'pc',
        'cost' => $cost, 'price' => round($cost * 1.18 / 5) * 5 - 1, 'stock' => 5, 'alert' => 2, 'weight' => 1, 'qty' => [1, 1],
        'details' => "{$model}, 64 GB, Wi-Fi + LTE.", 'flags' => ['imei' => true, 'warranty' => [12, 'months'], 'installment' => $cost >= 150],
    ]);
}
foreach ([['Kairo Classic 2G', 22], ['Zentrix Senior Phone', 30], ['Orbix Flip 4G', 45]] as [$model, $cost]) {
    $add([
        'name' => "{$model} feature phone", 'category' => 'Feature phones', 'brand' => explode(' ', $model)[0] === 'Kairo' ? 'Kairo Mobile' : explode(' ', $model)[0],
        'unit' => 'pc', 'cost' => $cost, 'price' => round($cost * 1.35) - 0.01, 'stock' => 10, 'alert' => 3, 'weight' => 2, 'qty' => [1, 1],
        'flags' => ['imei' => true, 'warranty' => [6, 'months']],
    ]);
}

// Accessories with variants
$variantItems = [
    ['Silicone phone case', 'Mobile accessories', 'Chargely', 2.10, 6.99, ['Colour' => ['Black', 'Blue', 'Red', 'Clear']], [], 5],
    ['Leather wallet phone case', 'Mobile accessories', 'Chargely', 4.50, 12.99, ['Colour' => ['Black', 'Brown']], [], 2],
    ['Power bank', 'Chargers and power', 'Chargely', 9.50, 19.99, ['Capacity' => ['10000 mAh', '20000 mAh']], ['20000 mAh' => 8.00], 4],
    ['USB flash drive', 'Storage', 'Veltron', 3.20, 6.99, ['Storage' => ['32 GB', '64 GB', '128 GB']], ['64 GB' => 3.00, '128 GB' => 7.00], 3],
    ['microSD memory card', 'Storage', 'Veltron', 4.00, 8.99, ['Storage' => ['64 GB', '128 GB', '256 GB']], ['128 GB' => 5.00, '256 GB' => 14.00], 3],
    ['Smartwatch Fit 3', 'Wearables', 'Orbix', 38.00, 69.00, ['Colour' => ['Black', 'Silver', 'Rose']], [], 2],
    ['Wireless earbuds Pro', 'Audio', 'Tunewave', 18.00, 39.00, ['Colour' => ['Black', 'White']], [], 4],
    ['Over-ear headphones', 'Audio', 'Tunewave', 22.00, 49.00, ['Colour' => ['Black', 'Navy']], [], 2],
];
foreach ($variantItems as [$name, $category, $brand, $cost, $price, $options, $extra, $weight]) {
    $add([
        'name' => $name, 'category' => $category, 'brand' => $brand, 'unit' => 'pc', 'cost' => $cost, 'price' => $price,
        'stock' => 12 * count(reset($options)) + 6 * $weight, 'alert' => 4, 'weight' => $weight,
        'variants' => ['options' => $options, 'extra' => $extra],
        'flags' => $brand === 'Orbix' ? ['warranty' => [12, 'months']] : ['warranty' => [6, 'months']],
    ]);
}

// Plain accessories: [name, category, brand, cost, price, weight, warranty months|null, flags]
$accessories = [
    ['USB-C charging cable 1 m', 'Cables', 'Chargely', 1.20, 4.99, 5, null],
    ['USB-C charging cable 2 m', 'Cables', 'Chargely', 1.60, 6.49, 4, null],
    ['USB-C to USB-C fast cable 1 m', 'Cables', 'Chargely', 2.10, 7.99, 3, null],
    ['Micro-USB cable 1 m', 'Cables', 'Chargely', 0.90, 3.49, 3, null],
    ['8-pin phone cable 1 m', 'Cables', 'Chargely', 1.40, 5.99, 4, null],
    ['HDMI cable 2 m', 'Cables', 'Veltron', 2.20, 7.99, 2, null],
    ['Braided USB-C cable 3 m', 'Cables', 'Chargely', 2.60, 9.99, 2, null],
    ['20 W USB-C wall charger', 'Chargers and power', 'Chargely', 4.20, 12.99, 5, 6],
    ['65 W GaN laptop charger', 'Chargers and power', 'Chargely', 11.00, 29.99, 2, 12],
    ['Dual-port car charger', 'Chargers and power', 'Chargely', 2.40, 8.99, 3, 6],
    ['Wireless charging pad 15 W', 'Chargers and power', 'Chargely', 5.80, 16.99, 2, 6],
    ['Travel adapter universal', 'Chargers and power', 'Chargely', 3.90, 11.99, 2, 6],
    ['Tempered glass screen protector Orbix S9', 'Screen protection', 'Chargely', 0.70, 7.99, 4, null],
    ['Tempered glass screen protector Lumora 14', 'Screen protection', 'Chargely', 0.70, 7.99, 4, null],
    ['Tempered glass screen protector Kairo Note 12', 'Screen protection', 'Chargely', 0.70, 6.99, 3, null],
    ['Privacy screen protector universal 6.5"', 'Screen protection', 'Chargely', 1.10, 9.99, 2, null],
    ['Camera lens protector', 'Screen protection', 'Chargely', 0.50, 4.99, 2, null],
    ['Wired earphones with mic', 'Audio', 'Tunewave', 1.80, 6.99, 4, 3],
    ['Bluetooth neckband earphones', 'Audio', 'Tunewave', 6.50, 17.99, 2, 6],
    ['Portable Bluetooth speaker Mini', 'Audio', 'Tunewave', 9.00, 22.99, 3, 12],
    ['Portable Bluetooth speaker Max', 'Audio', 'Tunewave', 28.00, 59.00, 1, 12],
    ['Soundbar 2.1 channel', 'Audio', 'Tunewave', 55.00, 109.00, 1, 12],
    ['Car phone holder magnetic', 'Mobile accessories', 'Chargely', 2.30, 8.99, 3, null],
    ['Bike phone mount', 'Mobile accessories', 'Chargely', 3.10, 10.99, 1, null],
    ['Selfie stick tripod', 'Mobile accessories', 'Chargely', 4.20, 13.99, 2, null],
    ['Ring light 10 inch', 'Mobile accessories', 'Veltron', 8.50, 21.99, 1, 6],
    ['Phone stand aluminium', 'Mobile accessories', 'Chargely', 2.60, 9.49, 2, null],
    ['SIM ejector tool pack', 'Mobile accessories', 'Chargely', 0.10, 0.99, 2, null],
    ['Stylus pen universal', 'Mobile accessories', 'Chargely', 1.60, 6.99, 1, null],
    ['Fitness band Lite', 'Wearables', 'Zentrix', 12.00, 27.99, 2, 6],
    ['Kids GPS watch', 'Wearables', 'Kairo Mobile', 21.00, 44.99, 1, 6, ['low_stock' => true]],
    ['Wireless mouse', 'Computer accessories', 'Veltron', 3.40, 10.99, 3, 12],
    ['Wireless keyboard and mouse set', 'Computer accessories', 'Veltron', 9.80, 24.99, 2, 12],
    ['USB-C hub 6-in-1', 'Computer accessories', 'Veltron', 9.20, 24.99, 2, 12],
    ['Laptop sleeve 15.6"', 'Computer accessories', 'Veltron', 4.10, 12.99, 2, null],
    ['Webcam 1080p', 'Computer accessories', 'Veltron', 11.00, 27.99, 1, 12],
    ['Portable SSD 500 GB', 'Storage', 'Veltron', 32.00, 59.00, 1, 24],
    ['External hard drive 1 TB', 'Storage', 'Veltron', 36.00, 64.00, 1, 24, ['low_stock' => true]],
    ['Wi-Fi router dual band', 'Networking', 'Veltron', 18.00, 39.00, 1, 12],
    ['Wi-Fi range extender', 'Networking', 'Veltron', 11.00, 24.99, 1, 12],
    ['Smart plug Wi-Fi', 'Smart home', 'Brisa Home', 4.20, 11.99, 2, 12],
    ['Smart LED bulb colour', 'Smart home', 'Brisa Home', 3.60, 9.99, 2, 12],
    ['Indoor security camera', 'Smart home', 'Brisa Home', 14.00, 32.99, 1, 12],
    ['Video doorbell', 'Smart home', 'Brisa Home', 26.00, 54.99, 1, 12],
    ['Phone cleaning kit', 'Mobile accessories', 'Chargely', 0.90, 4.99, 2, null],
    ['AA rechargeable batteries 4 pack', 'Chargers and power', 'Veltron', 3.20, 8.99, 2, null],
    ['Gaming controller wireless', 'Gaming', 'Zentrix', 15.00, 34.99, 1, 12],
    ['Gaming headset', 'Gaming', 'Tunewave', 13.00, 29.99, 1, 12],
    ['Mouse pad XL', 'Gaming', 'Zentrix', 2.40, 8.99, 1, null],
];
foreach ($accessories as $item) {
    [$name, $category, $brand, $cost, $price, $weight, $warranty] = $item;
    $flags = $item[7] ?? [];
    if ($warranty) {
        $flags['warranty'] = [$warranty, 'months'];
    }
    $add([
        'name' => $name, 'category' => $category, 'brand' => $brand, 'unit' => 'pc', 'cost' => $cost, 'price' => $price,
        'stock' => !empty($flags['low_stock']) ? 2 : 10 + 8 * $weight, 'alert' => 3 + $weight, 'weight' => $weight, 'flags' => $flags,
    ]);
}

// Small appliances: [name, cost, price, weight, warranty months]
$appliances = [
    ['Electric kettle 1.7 L', 11.00, 24.99, 3, 12], ['Steam iron 2400 W', 13.00, 27.99, 2, 12],
    ['Hair dryer 2000 W', 10.50, 22.99, 2, 12], ['Hair straightener', 9.80, 21.99, 2, 12],
    ['Pop-up toaster 2 slice', 12.00, 25.99, 2, 12], ['Countertop blender 1.5 L', 19.00, 39.99, 2, 24],
    ['Hand blender set', 14.00, 29.99, 1, 12], ['Rice cooker 1.8 L', 17.00, 34.99, 2, 12],
    ['Air fryer 4 L', 34.00, 69.00, 2, 24], ['Microwave oven 20 L', 46.00, 89.00, 1, 24],
    ['Coffee maker drip', 16.00, 32.99, 1, 12], ['Sandwich maker', 9.50, 19.99, 1, 12],
    ['Stick vacuum cleaner', 58.00, 115.00, 1, 24], ['Pedestal fan 16 inch', 17.00, 34.99, 2, 12],
    ['Desk fan 12 inch', 10.00, 21.99, 2, 12], ['Space heater 2000 W', 18.00, 36.99, 1, 12],
    ['Electric shaver', 15.00, 32.99, 1, 24], ['Beard trimmer', 9.00, 19.99, 2, 12],
    ['Digital bathroom scale', 6.50, 14.99, 1, 12], ['Kitchen scale digital', 5.00, 11.99, 1, 12],
    ['Food processor', 31.00, 62.00, 1, 24], ['Juicer centrifugal', 24.00, 49.00, 1, 12],
    ['Electric toothbrush', 12.00, 27.99, 2, 24], ['Water dispenser hot and cold', 62.00, 119.00, 1, 24],
];
foreach ($appliances as [$name, $cost, $price, $weight, $warranty]) {
    $add([
        'name' => $name, 'category' => 'Small appliances', 'brand' => 'Brisa Home', 'unit' => 'pc', 'cost' => $cost, 'price' => $price,
        'stock' => 4 + 3 * $weight, 'alert' => 2, 'weight' => $weight, 'qty' => [1, 1],
        'flags' => ['warranty' => [$warranty, 'months']],
    ]);
}

// Services
foreach ([['Screen protector fitting', 2.00, 4], ['Phone setup and data transfer', 9.00, 2], ['Extended warranty 12 months (phones)', 25.00, 1]] as [$name, $price, $weight]) {
    $add(['name' => $name, 'category' => 'Services', 'brand' => null, 'unit' => 'pc', 'type' => 'service', 'cost' => 0, 'price' => $price, 'weight' => $weight]);
}

return $rows;
