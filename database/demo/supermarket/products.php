<?php

/*
 * Supermarket demo catalogue (~300 items). Brands are fictional.
 * Weighed produce, meat and deli use 7-digit codes for weighing-scale
 * barcodes (POS reads 7-digit code + 5-digit grams + check digit) and are
 * sold by kg. Household and personal care carry 5% VAT; food is zero-rated.
 */

$rows = [];
$seq = [];
$add = function (string $prefix, array $row) use (&$rows, &$seq) {
    $seq[$prefix] = ($seq[$prefix] ?? 0) + 1;
    $rows[] = $row + ['code' => sprintf('%s%04d', $prefix, $seq[$prefix])];
};

// Weighed items: code is a 7-digit scale PLU, unit kg.
$weighed = [
    'Fresh fruit' => [
        ['Bananas', 0.55, 1.19, 5], ['Red apples', 1.10, 2.29, 5], ['Green apples', 1.15, 2.39, 3], ['Oranges', 0.95, 1.99, 4],
        ['Lemons', 1.30, 2.69, 3], ['Limes', 1.60, 3.29, 2], ['Pears', 1.25, 2.59, 2], ['Seedless grapes', 2.40, 4.49, 3],
        ['Watermelon', 0.45, 0.99, 3], ['Pineapple', 1.10, 2.19, 2], ['Mangoes', 1.90, 3.79, 3], ['Kiwi fruit', 2.10, 4.19, 2],
        ['Strawberries', 3.40, 6.49, 3], ['Plums', 1.80, 3.49, 1], ['Peaches', 1.95, 3.79, 1],
    ],
    'Fresh vegetables' => [
        ['Potatoes', 0.40, 0.89, 5], ['Onions', 0.45, 0.99, 5], ['Tomatoes', 1.05, 2.19, 5], ['Carrots', 0.50, 1.09, 4],
        ['Cucumbers', 0.80, 1.69, 4], ['Bell peppers mixed', 1.90, 3.79, 3], ['Broccoli', 1.40, 2.89, 3], ['Cauliflower', 1.10, 2.29, 2],
        ['Cabbage', 0.50, 1.09, 2], ['Garlic', 2.60, 4.99, 3], ['Ginger root', 2.40, 4.79, 2], ['Green beans', 1.80, 3.59, 2],
        ['Courgettes', 1.20, 2.49, 2], ['Aubergines', 1.10, 2.29, 1], ['Sweet potatoes', 0.90, 1.89, 2], ['Mushrooms', 2.80, 5.39, 3],
        ['Spinach', 2.20, 4.29, 2], ['Lettuce', 1.30, 2.69, 3],
    ],
    'Meat and fish' => [
        ['Chicken breast fillets', 4.20, 7.49, 5], ['Whole chicken', 2.30, 4.29, 3], ['Beef mince', 5.10, 8.99, 4],
        ['Beef steak', 9.80, 16.49, 2], ['Lamb chops', 8.90, 14.99, 2], ['Salmon fillets', 10.50, 17.99, 2], ['White fish fillets', 7.20, 12.49, 2],
    ],
    'Deli' => [
        ['Sliced turkey breast', 6.10, 10.99, 3], ['Mild cheddar (deli counter)', 5.20, 8.99, 3], ['Green olives', 3.80, 6.99, 2],
        ['Hummus (deli counter)', 3.10, 5.79, 2], ['Mixed salad bar', 3.40, 6.49, 2],
    ],
];
$plu = 2100000;
foreach ($weighed as $category => $items) {
    foreach ($items as [$name, $cost, $price, $weight]) {
        $plu += 10;
        $rows[] = [
            'code' => (string) $plu, 'name' => $name.' (per kg)', 'category' => $category, 'brand' => null,
            'unit' => 'kg', 'cost' => $cost, 'price' => $price, 'stock' => 40 + 25 * $weight, 'alert' => 12, 'weight' => $weight,
            'flags' => ['embedded' => true] + ($name === 'Strawberries' ? ['promo' => 5.49] : []),
        ];
    }
}

// Packaged goods: [base name, brand, sizes => [size label, cost], margin, weight, category, extra flags]
$packaged = [
    'Bakery' => [
        ['White sandwich bread', 'Harvest Hearth', [['800 g', 0.85]], 1.75, 5],
        ['Wholemeal bread', 'Harvest Hearth', [['800 g', 0.95]], 1.7, 4],
        ['Seeded rolls', 'Harvest Hearth', [['pack of 6', 1.10]], 1.7, 3],
        ['Croissants', 'Harvest Hearth', [['pack of 4', 1.30]], 1.8, 3],
        ['Pita breads', 'Harvest Hearth', [['pack of 6', 0.70]], 1.8, 2],
        ['Chocolate muffins', 'Harvest Hearth', [['pack of 4', 1.40]], 1.7, 2],
    ],
    'Dairy and eggs' => [
        ['Whole milk', 'Meadowbrook', [['1 L', 0.62], ['2 L', 1.15]], 1.45, 5],
        ['Semi-skimmed milk', 'Meadowbrook', [['1 L', 0.60], ['2 L', 1.12]], 1.45, 5],
        ['Natural yoghurt', 'Meadowbrook', [['500 g', 0.80], ['1 kg', 1.45]], 1.55, 4],
        ['Greek-style yoghurt', 'Meadowbrook', [['500 g', 1.20]], 1.55, 3],
        ['Salted butter', 'Meadowbrook', [['250 g', 1.30]], 1.5, 4],
        ['Mature cheddar', 'Meadowbrook', [['400 g', 2.30]], 1.55, 3],
        ['Mozzarella', 'Meadowbrook', [['125 g', 0.70]], 1.6, 3],
        ['Free-range eggs', 'Sunny Coop', [['6 pack', 1.10], ['12 pack', 2.05]], 1.5, 5],
        ['Single cream', 'Meadowbrook', [['300 ml', 0.75]], 1.6, 2],
        ['Fruit yoghurt multipack', 'Meadowbrook', [['4 x 125 g', 1.10]], 1.6, 3],
    ],
    'Frozen' => [
        ['Frozen peas', 'Polar Pantry', [['1 kg', 0.95]], 1.6, 3],
        ['Frozen mixed vegetables', 'Polar Pantry', [['1 kg', 1.05]], 1.6, 3],
        ['Oven chips', 'Polar Pantry', [['1.5 kg', 1.40]], 1.65, 4],
        ['Margherita pizza', 'Polar Pantry', [['400 g', 1.60]], 1.75, 3],
        ['Fish fingers', 'Polar Pantry', [['10 pack', 1.50]], 1.7, 2],
        ['Vanilla ice cream', 'Polar Pantry', [['2 L', 1.80]], 1.7, 3],
        ['Chicken nuggets', 'Polar Pantry', [['500 g', 1.70]], 1.7, 2],
    ],
    'Pantry' => [
        ['Long grain rice', 'Golden Field', [['1 kg', 0.85], ['5 kg', 3.90]], 1.45, 5],
        ['Basmati rice', 'Golden Field', [['1 kg', 1.40], ['5 kg', 6.50]], 1.45, 4],
        ['Spaghetti', 'Casa Lumi', [['500 g', 0.45]], 1.8, 4],
        ['Penne pasta', 'Casa Lumi', [['500 g', 0.45]], 1.8, 3],
        ['Chopped tomatoes tin', 'Casa Lumi', [['400 g', 0.35]], 1.8, 4],
        ['Tomato pasta sauce', 'Casa Lumi', [['500 g', 0.95]], 1.7, 3],
        ['Sunflower oil', 'Golden Field', [['1 L', 1.30], ['3 L', 3.60]], 1.4, 4],
        ['Extra virgin olive oil', 'Casa Lumi', [['500 ml', 3.20]], 1.5, 2],
        ['Plain flour', 'Golden Field', [['1.5 kg', 0.70]], 1.6, 2],
        ['White sugar', 'Golden Field', [['1 kg', 0.75]], 1.45, 4],
        ['Table salt', 'Golden Field', [['750 g', 0.30]], 1.9, 2],
        ['Red lentils', 'Golden Field', [['1 kg', 1.20]], 1.55, 2],
        ['Chickpeas tin', 'Golden Field', [['400 g', 0.40]], 1.8, 2],
        ['Baked beans tin', 'Casa Lumi', [['415 g', 0.40]], 1.8, 3],
        ['Tuna chunks tin', 'Bluewave', [['160 g', 0.70]], 1.75, 3],
        ['Sweetcorn tin', 'Golden Field', [['340 g', 0.45]], 1.75, 2],
        ['Chicken stock cubes', 'Casa Lumi', [['12 pack', 0.65]], 1.8, 2],
        ['Mayonnaise', 'Casa Lumi', [['400 ml', 1.10]], 1.65, 3],
        ['Tomato ketchup', 'Casa Lumi', [['500 g', 0.95]], 1.65, 3],
        ['Peanut butter', 'Golden Field', [['340 g', 1.30]], 1.6, 2],
        ['Strawberry jam', 'Golden Field', [['454 g', 0.95]], 1.65, 2],
        ['Clear honey', 'Golden Field', [['340 g', 2.20]], 1.55, 2],
        ['Mixed dried herbs', 'Casa Lumi', [['14 g', 0.45]], 2.0, 1],
        ['Ground black pepper', 'Casa Lumi', [['100 g', 0.90]], 1.8, 1],
        ['Curry powder', 'Golden Field', [['100 g', 0.80]], 1.8, 1],
    ],
    'Breakfast' => [
        ['Corn flakes', 'Sunrise Mill', [['500 g', 1.00]], 1.6, 4],
        ['Rolled oats', 'Sunrise Mill', [['1 kg', 0.90]], 1.6, 3],
        ['Fruit and nut muesli', 'Sunrise Mill', [['750 g', 1.70]], 1.6, 2],
        ['Chocolate breakfast cereal', 'Sunrise Mill', [['375 g', 1.30]], 1.7, 3],
        ['Instant coffee', 'Highland Bean', [['100 g', 2.40], ['200 g', 4.40]], 1.5, 3],
        ['Ground coffee', 'Highland Bean', [['227 g', 2.60]], 1.5, 2],
        ['Black tea bags', 'Highland Bean', [['80 pack', 1.40], ['160 pack', 2.60]], 1.55, 4],
        ['Green tea bags', 'Highland Bean', [['40 pack', 1.30]], 1.6, 2],
        ['Drinking chocolate', 'Highland Bean', [['400 g', 1.90]], 1.55, 2],
    ],
    'Snacks and confectionery' => [
        ['Ready salted crisps', 'Crunchwell', [['150 g', 0.75]], 1.75, 4],
        ['Cheese and onion crisps', 'Crunchwell', [['150 g', 0.75]], 1.75, 4],
        ['Tortilla chips', 'Crunchwell', [['200 g', 0.85]], 1.75, 3],
        ['Salted peanuts', 'Crunchwell', [['200 g', 0.95]], 1.7, 2],
        ['Milk chocolate bar', 'Cocoa Lane', [['100 g', 0.60]], 1.9, 5],
        ['Dark chocolate bar', 'Cocoa Lane', [['100 g', 0.75]], 1.9, 3],
        ['Digestive biscuits', 'Cocoa Lane', [['400 g', 0.70]], 1.75, 4],
        ['Chocolate chip cookies', 'Cocoa Lane', [['200 g', 0.90]], 1.75, 3],
        ['Wafer biscuits', 'Cocoa Lane', [['175 g', 0.70]], 1.8, 2],
        ['Fruit gums', 'Cocoa Lane', [['150 g', 0.60]], 1.85, 2],
        ['Microwave popcorn', 'Crunchwell', [['3 pack', 0.95]], 1.75, 2],
        ['Rice cakes', 'Crunchwell', [['130 g', 0.65]], 1.8, 1],
        ['Cereal bars', 'Sunrise Mill', [['6 pack', 1.20]], 1.7, 3],
    ],
    'Beverages' => [
        ['Still mineral water', 'Clearspring', [['500 ml', 0.18], ['1.5 L', 0.32], ['6 x 1.5 L', 1.70]], 1.9, 5],
        ['Sparkling water', 'Clearspring', [['1 L', 0.35]], 1.9, 2],
        ['Cola', 'Fizzbay', [['330 ml can', 0.30], ['1.5 L', 0.75], ['6 x 330 ml', 1.60]], 1.8, 5],
        ['Lemon-lime soda', 'Fizzbay', [['1.5 L', 0.70]], 1.8, 3],
        ['Orange soda', 'Fizzbay', [['1.5 L', 0.70]], 1.8, 3],
        ['Orange juice', 'Orchard Gold', [['1 L', 1.05]], 1.6, 4],
        ['Apple juice', 'Orchard Gold', [['1 L', 0.95]], 1.6, 3],
        ['Mango nectar', 'Orchard Gold', [['1 L', 1.10]], 1.6, 2],
        ['Energy drink', 'Fizzbay', [['250 ml', 0.55]], 1.9, 3],
        ['Iced tea peach', 'Fizzbay', [['500 ml', 0.50]], 1.9, 2],
        ['Oat drink', 'Meadowbrook', [['1 L', 0.95]], 1.6, 2],
    ],
    'Household' => [
        ['Laundry liquid', 'Brightnest', [['1.5 L', 3.10], ['3 L', 5.80]], 1.5, 4],
        ['Fabric softener', 'Brightnest', [['1 L', 1.60]], 1.6, 3],
        ['Washing-up liquid', 'Brightnest', [['500 ml', 0.70]], 1.75, 4],
        ['Dishwasher tablets', 'Brightnest', [['30 pack', 3.80]], 1.55, 2],
        ['Multi-surface cleaner', 'Brightnest', [['750 ml', 0.95]], 1.7, 3],
        ['Bathroom cleaner', 'Brightnest', [['750 ml', 1.05]], 1.7, 2],
        ['Bleach', 'Brightnest', [['1 L', 0.60]], 1.8, 2],
        ['Toilet tissue', 'Softhaven', [['9 rolls', 2.70], ['18 rolls', 5.10]], 1.5, 5],
        ['Kitchen towels', 'Softhaven', [['2 rolls', 1.10], ['4 rolls', 2.05]], 1.6, 3],
        ['Facial tissues', 'Softhaven', [['box of 100', 0.70]], 1.75, 2],
        ['Bin bags', 'Brightnest', [['pack of 20', 1.20]], 1.7, 3],
        ['Aluminium foil', 'Brightnest', [['10 m', 1.00]], 1.7, 2],
        ['Cling film', 'Brightnest', [['30 m', 0.85]], 1.7, 2],
        ['Sponge scourers', 'Brightnest', [['pack of 5', 0.60]], 1.8, 2],
        ['AA batteries', 'Voltline', [['pack of 4', 1.80]], 1.7, 2],
        ['LED light bulb E27', 'Voltline', [['9 W', 1.60]], 1.75, 1],
        ['Matches', 'Brightnest', [['pack of 10 boxes', 0.70]], 1.8, 1],
        ['Air freshener', 'Brightnest', [['300 ml', 1.10]], 1.7, 2],
    ],
    'Personal care' => [
        ['Shampoo', 'Purelle', [['400 ml', 1.60]], 1.7, 3],
        ['Conditioner', 'Purelle', [['400 ml', 1.60]], 1.7, 2],
        ['Shower gel', 'Purelle', [['500 ml', 1.30]], 1.7, 3],
        ['Bar soap', 'Purelle', [['4 x 100 g', 1.10]], 1.75, 3],
        ['Liquid hand wash', 'Purelle', [['250 ml', 0.80]], 1.75, 3],
        ['Toothpaste', 'Purelle', [['100 ml', 0.95]], 1.7, 4],
        ['Toothbrush medium', 'Purelle', [['twin pack', 1.00]], 1.8, 2],
        ['Roll-on deodorant', 'Purelle', [['50 ml', 1.10]], 1.75, 3],
        ['Disposable razors', 'Purelle', [['pack of 5', 1.40]], 1.75, 2],
        ['Cotton buds', 'Softhaven', [['pack of 200', 0.55]], 1.8, 2],
        ['Body lotion', 'Purelle', [['400 ml', 1.90]], 1.65, 2],
        ['Sanitary pads', 'Softhaven', [['pack of 14', 1.20]], 1.6, 3],
    ],
    'Baby and pet' => [
        ['Baby wipes', 'Littlesprout', [['pack of 64', 0.90]], 1.7, 4],
        ['Baby nappies size 4', 'Littlesprout', [['pack of 40', 6.20]], 1.35, 3],
        ['Baby rice cereal', 'Littlesprout', [['200 g', 1.20]], 1.6, 1],
        ['Dry dog food', 'Paws and Whiskers', [['3 kg', 5.40]], 1.45, 2],
        ['Dry cat food', 'Paws and Whiskers', [['2 kg', 4.10]], 1.45, 2],
        ['Wet cat food pouches', 'Paws and Whiskers', [['12 pack', 3.20]], 1.5, 2],
        ['Cat litter', 'Paws and Whiskers', [['10 L', 2.60]], 1.5, 1],
    ],
];
$vatCategories = ['Household', 'Personal care'];
$promoNames = ['Cola', 'Laundry liquid', 'Milk chocolate bar', 'Toilet tissue', 'Orange juice', 'Spaghetti',
    'Ready salted crisps', 'Shampoo', 'Corn flakes', 'Free-range eggs', 'Instant coffee', 'Dry dog food'];
$lowStock = ['Clear honey', 'Extra virgin olive oil', 'LED light bulb E27'];
foreach ($packaged as $category => $items) {
    foreach ($items as [$base, $brand, $sizes, $margin, $weight]) {
        foreach ($sizes as $i => [$size, $cost]) {
            $price = round($cost * $margin, 2) - 0.01 + 0.0;
            $flags = [];
            if (in_array($base, $promoNames, true) && $i === 0) {
                $flags['promo'] = round($price * 0.85, 2);
                $flags['featured'] = true;
            }
            if (in_array($base, $lowStock, true)) {
                $flags['low_stock'] = true;
            }
            $add('SM', [
                'name' => "{$base} {$size}", 'category' => $category, 'brand' => $brand, 'unit' => 'pc',
                'cost' => $cost, 'price' => max($cost + 0.05, round($price, 2)),
                'stock' => !empty($flags['low_stock']) ? 6 : 30 + 22 * $weight, 'alert' => 8 + $weight,
                'weight' => $weight, 'flags' => $flags,
                'tax' => in_array($category, $vatCategories, true) ? 'VAT 5%' : null,
            ]);
        }
    }
}

// A wider single-size range: [name, brand, cost, margin, weight, category]
$range = [
    ['Brown rice 1 kg', 'Golden Field', 1.20, 1.5, 2, 'Pantry'], ['Couscous 500 g', 'Casa Lumi', 0.80, 1.7, 1, 'Pantry'],
    ['Quinoa 500 g', 'Golden Field', 2.10, 1.55, 1, 'Pantry'], ['Egg noodles 250 g', 'Lotus Garden', 0.70, 1.75, 2, 'Pantry'],
    ['Rice noodles 400 g', 'Lotus Garden', 0.90, 1.7, 1, 'Pantry'], ['Soy sauce 150 ml', 'Lotus Garden', 0.85, 1.75, 2, 'Pantry'],
    ['Sweet chilli sauce 300 ml', 'Lotus Garden', 0.95, 1.7, 2, 'Pantry'], ['Coconut milk tin 400 ml', 'Lotus Garden', 0.80, 1.75, 2, 'Pantry'],
    ['Tikka masala paste 283 g', 'Spice Route', 1.20, 1.65, 1, 'Pantry'], ['Korma cooking sauce 500 g', 'Spice Route', 1.30, 1.65, 1, 'Pantry'],
    ['Taco kit', 'Casa Lumi', 1.70, 1.65, 1, 'Pantry'], ['Tortilla wraps 8 pack', 'Harvest Hearth', 0.95, 1.7, 3, 'Bakery'],
    ['Bagels 5 pack', 'Harvest Hearth', 1.00, 1.7, 2, 'Bakery'], ['Brioche burger buns 4 pack', 'Harvest Hearth', 1.20, 1.7, 2, 'Bakery'],
    ['Garlic baguette', 'Harvest Hearth', 0.80, 1.75, 2, 'Bakery'], ['Crumpets 6 pack', 'Harvest Hearth', 0.65, 1.8, 2, 'Bakery'],
    ['Cinnamon swirls 2 pack', 'Harvest Hearth', 1.10, 1.75, 1, 'Bakery'], ['Sourdough loaf', 'Harvest Hearth', 1.60, 1.75, 2, 'Bakery'],
    ['Cottage cheese 300 g', 'Meadowbrook', 0.95, 1.6, 1, 'Dairy and eggs'], ['Cream cheese 200 g', 'Meadowbrook', 0.90, 1.65, 2, 'Dairy and eggs'],
    ['Halloumi 225 g', 'Meadowbrook', 2.10, 1.55, 1, 'Dairy and eggs'], ['Feta cheese 200 g', 'Meadowbrook', 1.40, 1.6, 1, 'Dairy and eggs'],
    ['Grated parmesan 100 g', 'Casa Lumi', 1.70, 1.6, 1, 'Dairy and eggs'], ['Spreadable butter 500 g', 'Meadowbrook', 2.20, 1.5, 3, 'Dairy and eggs'],
    ['Chocolate milk 500 ml', 'Meadowbrook', 0.65, 1.75, 2, 'Dairy and eggs'], ['Double cream 300 ml', 'Meadowbrook', 0.95, 1.6, 1, 'Dairy and eggs'],
    ['Frozen berries 500 g', 'Polar Pantry', 1.90, 1.6, 2, 'Frozen'], ['Frozen prawns 300 g', 'Bluewave', 3.10, 1.55, 1, 'Frozen'],
    ['Frozen spinach 900 g', 'Polar Pantry', 1.10, 1.65, 1, 'Frozen'], ['Veggie burgers 4 pack', 'Polar Pantry', 1.80, 1.65, 1, 'Frozen'],
    ['Garlic bread frozen', 'Polar Pantry', 0.90, 1.7, 2, 'Frozen'], ['Ice lollies 10 pack', 'Polar Pantry', 1.40, 1.7, 2, 'Frozen'],
    ['Frozen sweetcorn 1 kg', 'Polar Pantry', 1.00, 1.6, 1, 'Frozen'], ['Hash browns 750 g', 'Polar Pantry', 1.10, 1.65, 2, 'Frozen'],
    ['Pistachios 150 g', 'Crunchwell', 2.10, 1.6, 1, 'Snacks and confectionery'], ['Mixed nuts 200 g', 'Crunchwell', 2.00, 1.6, 2, 'Snacks and confectionery'],
    ['Pretzels 175 g', 'Crunchwell', 0.80, 1.75, 2, 'Snacks and confectionery'], ['Salted caramel popcorn 100 g', 'Crunchwell', 0.90, 1.75, 2, 'Snacks and confectionery'],
    ['Chocolate coated raisins 200 g', 'Cocoa Lane', 1.20, 1.7, 1, 'Snacks and confectionery'], ['Mint sweets 150 g', 'Cocoa Lane', 0.55, 1.85, 2, 'Snacks and confectionery'],
    ['Shortbread fingers 160 g', 'Cocoa Lane', 0.90, 1.75, 2, 'Snacks and confectionery'], ['Oat crackers 300 g', 'Sunrise Mill', 0.85, 1.7, 1, 'Snacks and confectionery'],
    ['Chewing gum 10 pack', 'Cocoa Lane', 0.45, 1.9, 3, 'Snacks and confectionery'], ['Jelly beans 150 g', 'Cocoa Lane', 0.70, 1.8, 1, 'Snacks and confectionery'],
    ['Coconut water 1 L', 'Orchard Gold', 1.40, 1.6, 1, 'Beverages'], ['Sparkling apple 750 ml', 'Orchard Gold', 1.10, 1.7, 1, 'Beverages'],
    ['Ginger beer 4 pack', 'Fizzbay', 1.40, 1.7, 2, 'Beverages'], ['Tonic water 1 L', 'Fizzbay', 0.70, 1.8, 2, 'Beverages'],
    ['Diet cola 1.5 L', 'Fizzbay', 0.75, 1.8, 4, 'Beverages'], ['Sports drink 500 ml', 'Fizzbay', 0.55, 1.9, 2, 'Beverages'],
    ['Cold brew coffee 250 ml', 'Highland Bean', 0.90, 1.8, 1, 'Beverages'], ['Blackcurrant squash 1 L', 'Orchard Gold', 0.95, 1.7, 2, 'Beverages'],
    ['Almond drink 1 L', 'Meadowbrook', 1.10, 1.6, 1, 'Beverages'], ['Herbal tea selection 20 pack', 'Highland Bean', 1.30, 1.65, 1, 'Breakfast'],
    ['Granola 500 g', 'Sunrise Mill', 1.90, 1.6, 2, 'Breakfast'], ['Wheat biscuits 24 pack', 'Sunrise Mill', 1.40, 1.6, 2, 'Breakfast'],
    ['Pancake mix 400 g', 'Sunrise Mill', 1.00, 1.7, 1, 'Breakfast'], ['Maple-flavour syrup 250 ml', 'Golden Field', 1.20, 1.7, 1, 'Breakfast'],
    ['Chocolate hazelnut spread 400 g', 'Cocoa Lane', 1.60, 1.6, 3, 'Breakfast'], ['Orange marmalade 454 g', 'Golden Field', 0.95, 1.65, 1, 'Breakfast'],
    ['Espresso coffee beans 500 g', 'Highland Bean', 4.80, 1.5, 1, 'Breakfast'], ['Coffee pods 10 pack', 'Highland Bean', 2.20, 1.6, 2, 'Breakfast'],
    ['Paper plates 20 pack', 'Brightnest', 0.90, 1.75, 1, 'Household'], ['Plastic cups 50 pack', 'Brightnest', 0.80, 1.75, 1, 'Household'],
    ['Freezer bags 50 pack', 'Brightnest', 0.95, 1.7, 2, 'Household'], ['Rubber gloves medium', 'Brightnest', 0.70, 1.8, 1, 'Household'],
    ['Glass cleaner 500 ml', 'Brightnest', 0.90, 1.7, 1, 'Household'], ['Floor cleaner 1 L', 'Brightnest', 1.20, 1.7, 2, 'Household'],
    ['Limescale remover 500 ml', 'Brightnest', 1.30, 1.7, 1, 'Household'], ['Laundry stain remover 1 kg', 'Brightnest', 2.80, 1.55, 1, 'Household'],
    ['Washing powder 2.6 kg', 'Brightnest', 4.20, 1.5, 2, 'Household'], ['Scented candle', 'Brightnest', 1.60, 1.8, 1, 'Household'],
    ['AAA batteries 4 pack', 'Voltline', 1.80, 1.7, 1, 'Household'], ['Extension lead 4 way', 'Voltline', 4.20, 1.6, 1, 'Household'],
    ['Mop head refill', 'Brightnest', 1.50, 1.75, 1, 'Household'], ['Dish cloths 3 pack', 'Brightnest', 0.65, 1.8, 2, 'Household'],
    ['Mouthwash 500 ml', 'Purelle', 1.40, 1.7, 2, 'Personal care'], ['Dental floss 50 m', 'Purelle', 0.80, 1.8, 1, 'Personal care'],
    ['Hair gel 150 ml', 'Purelle', 0.90, 1.75, 1, 'Personal care'], ['Face wash 150 ml', 'Purelle', 1.40, 1.7, 2, 'Personal care'],
    ['Moisturising cream 50 ml', 'Purelle', 2.10, 1.7, 1, 'Personal care'], ['Lip balm', 'Purelle', 0.60, 1.9, 2, 'Personal care'],
    ['Hand cream 75 ml', 'Purelle', 1.10, 1.75, 1, 'Personal care'], ['Shaving foam 250 ml', 'Purelle', 1.00, 1.75, 1, 'Personal care'],
    ['Cotton pads 100 pack', 'Softhaven', 0.60, 1.8, 1, 'Personal care'], ['Plasters 20 pack', 'Softhaven', 0.80, 1.8, 2, 'Personal care'],
    ['Paracetamol tablets 16', 'Softhaven', 0.30, 2.0, 3, 'Personal care'], ['Antacid tablets 24', 'Softhaven', 0.90, 1.8, 1, 'Personal care'],
    ['Baby shampoo 300 ml', 'Littlesprout', 1.30, 1.65, 1, 'Baby and pet'], ['Baby food pouch apple 100 g', 'Littlesprout', 0.55, 1.75, 2, 'Baby and pet'],
    ['Baby nappies size 5 pack of 36', 'Littlesprout', 6.40, 1.35, 2, 'Baby and pet'], ['Dog chew treats 7 pack', 'Paws and Whiskers', 1.60, 1.65, 1, 'Baby and pet'],
    ['Wet dog food tins 6 pack', 'Paws and Whiskers', 3.40, 1.5, 1, 'Baby and pet'], ['Cat treats 60 g', 'Paws and Whiskers', 0.90, 1.75, 1, 'Baby and pet'],
    ['Bird seed 1 kg', 'Paws and Whiskers', 1.20, 1.6, 1, 'Baby and pet'], ['Pet shampoo 250 ml', 'Paws and Whiskers', 2.10, 1.65, 1, 'Baby and pet'],
    ['Hummus 200 g', 'Meadowbrook', 0.85, 1.7, 3, 'Deli'], ['Coleslaw 300 g', 'Meadowbrook', 0.70, 1.75, 2, 'Deli'],
    ['Sliced ham 125 g', 'Meadowbrook', 1.10, 1.7, 3, 'Deli'], ['Chicken tikka slices 100 g', 'Meadowbrook', 1.30, 1.7, 2, 'Deli'],
    ['Pasta salad 250 g', 'Meadowbrook', 1.10, 1.75, 2, 'Deli'], ['Smoked salmon 100 g', 'Bluewave', 2.60, 1.6, 1, 'Deli'],
    ['Guacamole 150 g', 'Meadowbrook', 1.20, 1.7, 1, 'Deli'], ['Falafel 10 pack', 'Meadowbrook', 1.40, 1.7, 1, 'Deli'],
    ['Fresh basil pot', 'Greenacre Growers', 0.70, 1.9, 1, 'Fresh vegetables'], ['Salad leaves bag 120 g', 'Greenacre Growers', 0.65, 1.85, 3, 'Fresh vegetables'],
    ['Cherry tomatoes 250 g', 'Greenacre Growers', 0.75, 1.8, 4, 'Fresh vegetables'], ['Spring onions bunch', 'Greenacre Growers', 0.30, 2.0, 2, 'Fresh vegetables'],
    ['Avocados 2 pack', 'Greenacre Growers', 1.10, 1.8, 3, 'Fresh fruit'], ['Blueberries 150 g', 'Greenacre Growers', 1.20, 1.85, 3, 'Fresh fruit'],
    ['Raspberries 150 g', 'Greenacre Growers', 1.40, 1.85, 2, 'Fresh fruit'], ['Easy-peel satsumas 600 g', 'Greenacre Growers', 0.90, 1.8, 3, 'Fresh fruit'],
    ['Fresh coriander bunch', 'Greenacre Growers', 0.30, 2.0, 2, 'Fresh vegetables'], ['Fresh mint bunch', 'Greenacre Growers', 0.30, 2.0, 1, 'Fresh vegetables'],
    ['Pomegranate', 'Greenacre Growers', 0.70, 1.9, 1, 'Fresh fruit'], ['Coconut', 'Greenacre Growers', 0.60, 1.9, 1, 'Fresh fruit'],
];
foreach ($range as [$name, $brand, $cost, $margin, $weight, $category]) {
    $add('SM', [
        'name' => $name, 'category' => $category, 'brand' => $brand, 'unit' => 'pc',
        'cost' => $cost, 'price' => max($cost + 0.05, round($cost * $margin - 0.01, 2)),
        'stock' => 30 + 22 * $weight, 'alert' => 8 + $weight, 'weight' => $weight,
        'tax' => in_array($category, $vatCategories, true) ? 'VAT 5%' : null,
    ]);
}

// Store-made bundles sold as combos (components deducted from stock).
$codeOf = function (string $name) use (&$rows): string {
    foreach ($rows as $row) {
        if ($row['name'] === $name) {
            return $row['code'];
        }
    }
    throw new RuntimeException("Supermarket bundle component not found: {$name}");
};
$rows[] = ['code' => 'SMB0001', 'name' => 'Breakfast bundle (bread, milk, eggs)', 'category' => 'Bakery', 'brand' => 'Harvest Hearth',
    'unit' => 'pc', 'type' => 'combo', 'cost' => 0, 'price' => 4.49, 'weight' => 2,
    'components' => [[$codeOf('White sandwich bread 800 g'), 1], [$codeOf('Whole milk 1 L'), 1], [$codeOf('Free-range eggs 6 pack'), 1]]];
$rows[] = ['code' => 'SMB0002', 'name' => 'Pasta night bundle', 'category' => 'Pantry', 'brand' => 'Casa Lumi',
    'unit' => 'pc', 'type' => 'combo', 'cost' => 0, 'price' => 2.79, 'weight' => 1,
    'components' => [[$codeOf('Spaghetti 500 g'), 1], [$codeOf('Tomato pasta sauce 500 g'), 1], [$codeOf('Grated parmesan 100 g'), 1]]];

// Services
$rows[] = ['code' => 'SMS0001', 'name' => 'Home delivery (same day)', 'category' => 'Services', 'brand' => null,
    'unit' => 'pc', 'type' => 'service', 'cost' => 0, 'price' => 2.50, 'weight' => 2];

return $rows;
