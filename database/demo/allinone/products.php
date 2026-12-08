<?php

/*
 * All-in-one demo catalogue (~150 items): slices of the other vertical
 * catalogues (grocery, electronics, pharmacy, repair services) plus a
 * clothing range with size/colour variants and a few combos. Codes keep
 * their source prefixes, so they stay unique.
 */

$pick = function (array $rows, callable $filter, int $limit) {
    return array_slice(array_values(array_filter($rows, $filter)), 0, $limit);
};
$supermarket = require __DIR__.'/../supermarket/products.php';
$electronics = require __DIR__.'/../electronics/products.php';
$pharmacy = require __DIR__.'/../pharmacy/products.php';

$rows = [];
// Grocery: weighed produce (scale barcodes) and packaged goods with promotions.
$rows = array_merge($rows, $pick($supermarket, fn ($r) => !empty($r['flags']['embedded']), 8));
$rows = array_merge($rows, $pick($supermarket, fn ($r) => empty($r['flags']['embedded']) && ($r['type'] ?? 'standard') === 'standard'
    && in_array($r['category'], ['Dairy and eggs', 'Bakery', 'Pantry', 'Beverages', 'Snacks and confectionery', 'Household'], true), 58));
// Electronics: IMEI phones, variant accessories, warranties.
$rows = array_merge($rows, $pick($electronics, fn ($r) => !empty($r['flags']['imei']), 8));
$rows = array_merge($rows, $pick($electronics, fn ($r) => !empty($r['variants']), 4));
$rows = array_merge($rows, $pick($electronics, fn ($r) => empty($r['flags']['imei']) && empty($r['variants']) && ($r['type'] ?? 'standard') === 'standard', 30));
// Pharmacy: batch and expiry tracked medicines.
$rows = array_merge($rows, $pick($pharmacy, fn ($r) => !empty($r['flags']['batch']) && $r['unit'] === 'pc', 24));

// Clothing with size and colour variants.
$clothing = [
    ['Cotton crew-neck T-shirt', 'Clothing: Tops', 'Northline Apparel', 3.20, 12.99, ['Size' => ['S', 'M', 'L', 'XL'], 'Colour' => ['White', 'Black', 'Navy']], 5],
    ['Oxford button-down shirt', 'Clothing: Tops', 'Northline Apparel', 7.50, 29.99, ['Size' => ['S', 'M', 'L', 'XL'], 'Colour' => ['White', 'Light blue']], 3],
    ['Zip-up hoodie', 'Clothing: Tops', 'Northline Apparel', 9.80, 34.99, ['Size' => ['S', 'M', 'L', 'XL'], 'Colour' => ['Grey', 'Black']], 3],
    ['Slim-fit chinos', 'Clothing: Bottoms', 'Northline Apparel', 8.40, 32.99, ['Size' => ['30', '32', '34', '36'], 'Colour' => ['Khaki', 'Navy']], 3],
    ['Stretch denim jeans', 'Clothing: Bottoms', 'Northline Apparel', 10.20, 39.99, ['Size' => ['30', '32', '34', '36'], 'Colour' => ['Indigo', 'Black']], 4],
    ['Running shorts', 'Clothing: Bottoms', 'Stridewell', 4.10, 16.99, ['Size' => ['S', 'M', 'L'], 'Colour' => ['Black', 'Red']], 2],
    ['Canvas trainers', 'Clothing: Footwear', 'Stridewell', 11.00, 39.99, ['Size' => ['40', '41', '42', '43', '44'], 'Colour' => ['White', 'Black']], 3],
    ['Lightweight rain jacket', 'Clothing: Outerwear', 'Stridewell', 14.50, 54.99, ['Size' => ['S', 'M', 'L', 'XL'], 'Colour' => ['Olive', 'Navy']], 2],
    ['Wool-blend beanie', 'Clothing: Accessories', 'Northline Apparel', 2.10, 9.99, ['Colour' => ['Grey', 'Black', 'Mustard']], 2],
    ['Leather belt', 'Clothing: Accessories', 'Northline Apparel', 4.80, 19.99, ['Size' => ['M', 'L', 'XL'], 'Colour' => ['Brown', 'Black']], 2],
];
foreach ($clothing as $i => [$name, $category, $brand, $cost, $price, $options, $weight]) {
    $variants = array_product(array_map('count', $options));
    $rows[] = [
        'code' => sprintf('AC%04d', $i + 1), 'name' => $name, 'category' => $category, 'brand' => $brand, 'unit' => 'pc',
        'cost' => $cost, 'price' => $price, 'stock' => 4 * $variants, 'alert' => 3, 'weight' => $weight,
        'variants' => ['options' => $options, 'extra' => []],
        'flags' => $i === 9 ? ['promo' => 15.99] : [],
    ];
}

// Services and combos
foreach ([
    ['AS0001', 'Gift wrapping', 1.50, 2], ['AS0002', 'Local delivery', 3.00, 2], ['AS0003', 'Phone setup and data transfer', 9.00, 1],
    ['AS0004', 'Garment alteration (hem)', 6.00, 1], ['AS0005', 'Blood pressure check', 1.50, 1],
] as [$code, $name, $price, $weight]) {
    $rows[] = ['code' => $code, 'name' => $name, 'category' => 'Services', 'brand' => null, 'unit' => 'pc',
        'type' => 'service', 'cost' => 0, 'price' => $price, 'weight' => $weight];
}
$codes = array_column($rows, 'code');
$firstOf = function (string $prefix, string $category) use ($rows): string {
    foreach ($rows as $row) {
        if (str_starts_with($row['code'], $prefix) && $row['category'] === $category && empty($row['variants'])
            && ($row['type'] ?? 'standard') === 'standard' && empty($row['flags']['batch']) && empty($row['flags']['imei'])) {
            return $row['code'];
        }
    }
    throw new RuntimeException("All-in-one combo component not found: {$prefix} {$category}");
};
$rows[] = ['code' => 'AB0001', 'name' => 'Breakfast pair combo', 'category' => 'Combos', 'brand' => null, 'unit' => 'pc', 'type' => 'combo',
    'cost' => 0, 'price' => 3.49, 'weight' => 2,
    'components' => [[$firstOf('SM', 'Bakery'), 1], [$firstOf('SM', 'Dairy and eggs'), 2]]];
$rows[] = ['code' => 'AB0002', 'name' => 'Phone starter kit (cable and charger)', 'category' => 'Combos', 'brand' => null, 'unit' => 'pc', 'type' => 'combo',
    'cost' => 0, 'price' => 15.99, 'weight' => 2,
    'components' => [[$firstOf('EL', 'Cables'), 1], [$firstOf('EL', 'Chargers and power'), 1]]];

return $rows;
