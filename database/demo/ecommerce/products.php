<?php

/*
 * Ecommerce demo catalogue: a fashion and lifestyle online store (~120
 * products). Brands are fictional. Clothing and shoes carry size/colour
 * variants. Categories match the storefront design profiles (fashion,
 * beauty-personal-care, electronics, food-grocery) so all four designs show a
 * full catalogue.
 */

$rows = [];
$n = 0;
$add = function (array $row) use (&$rows, &$n) {
    $n++;
    $rows[] = $row + ['code' => sprintf('EC%04d', $n)];
};
$apparelSizes = ['S', 'M', 'L', 'XL'];

// [name, category, brand, cost, price, colours, sizes, weight, short description]
$fashion = [
    ['Linen relaxed shirt', "Women's apparel", 'Lumen & Loom', 11.00, 39.00, ['White', 'Sage'], $apparelSizes, 4, 'Breathable linen with a relaxed, easy fit.'],
    ['Ribbed knit midi dress', "Women's apparel", 'Maison Verane', 17.00, 59.00, ['Black', 'Camel'], $apparelSizes, 4, 'Soft rib knit that skims the body.'],
    ['Wrap floral dress', "Women's apparel", 'Maison Verane', 15.50, 54.00, ['Navy print', 'Rose print'], $apparelSizes, 3, 'A flattering wrap shape in a light floral print.'],
    ['High-rise wide-leg trousers', "Women's apparel", 'Lumen & Loom', 14.00, 49.00, ['Ecru', 'Black'], ['6', '8', '10', '12', '14'], 3, 'Tailored wide legs with a high waist.'],
    ['Oversized cotton tee', "Women's apparel", 'Northline Apparel', 4.20, 18.00, ['White', 'Black', 'Stone'], $apparelSizes, 5, 'Heavyweight organic-style cotton, dropped shoulders.'],
    ['Cropped denim jacket', "Women's apparel", 'Northline Apparel', 16.00, 58.00, ['Light wash', 'Mid wash'], $apparelSizes, 2, 'A classic jacket in a cropped length.'],
    ['Satin slip skirt', "Women's apparel", 'Maison Verane', 10.50, 36.00, ['Champagne', 'Black'], $apparelSizes, 2, 'Bias-cut satin with a fluid drape.'],
    ['Merino crew jumper', "Women's apparel", 'Lumen & Loom', 18.00, 64.00, ['Oatmeal', 'Navy'], $apparelSizes, 3, 'Fine merino that layers without bulk.'],
    ['Striped Breton top', "Women's apparel", 'Northline Apparel', 6.80, 24.00, ['Navy/white', 'Red/white'], $apparelSizes, 3, 'The timeless stripe in soft jersey.'],
    ['Pleated midi skirt', "Women's apparel", 'Maison Verane', 12.40, 42.00, ['Olive', 'Black'], $apparelSizes, 2, 'Knife pleats that move as you walk.'],
    ['Quilted gilet', "Women's apparel", 'Northline Apparel', 15.00, 52.00, ['Black', 'Khaki'], $apparelSizes, 2, 'Light warmth for in-between weather.'],
    ['Wool-blend tailored coat', "Women's apparel", 'Maison Verane', 38.00, 129.00, ['Camel', 'Charcoal'], $apparelSizes, 2, 'A long, clean-lined coat for every day.'],
    ['Organic cotton oxford shirt', 'Men\'s apparel', 'Northline Apparel', 9.50, 34.00, ['White', 'Light blue'], $apparelSizes, 4, 'Crisp oxford weave with a button-down collar.'],
    ['Slim chino trousers', 'Men\'s apparel', 'Northline Apparel', 10.20, 36.00, ['Khaki', 'Navy', 'Olive'], ['30', '32', '34', '36'], 4, 'A slim, comfortable chino with a little stretch.'],
    ['Heavyweight hoodie', 'Men\'s apparel', 'Stridewell', 13.00, 45.00, ['Grey marl', 'Black'], $apparelSizes, 4, 'Brushed-back fleece and a roomy hood.'],
    ['Pique polo shirt', 'Men\'s apparel', 'Northline Apparel', 7.20, 26.00, ['Navy', 'White', 'Forest'], $apparelSizes, 3, 'A smart-casual polo in breathable pique.'],
    ['Selvedge straight jeans', 'Men\'s apparel', 'Northline Apparel', 18.00, 69.00, ['Indigo', 'Black'], ['30', '32', '34', '36'], 3, 'Raw selvedge denim that wears in beautifully.'],
    ['Linen-blend blazer', 'Men\'s apparel', 'Lumen & Loom', 34.00, 115.00, ['Sand', 'Navy'], ['38', '40', '42', '44'], 1, 'Unstructured and light for warm days.'],
    ['Merino zip jumper', 'Men\'s apparel', 'Lumen & Loom', 19.00, 68.00, ['Navy', 'Charcoal'], $apparelSizes, 2, 'A quarter-zip in fine merino wool.'],
    ['Waterproof field jacket', 'Men\'s apparel', 'Stridewell', 28.00, 95.00, ['Olive', 'Black'], $apparelSizes, 2, 'Taped seams and a packable hood.'],
    ['Crew-neck sweatshirt', 'Men\'s apparel', 'Stridewell', 9.00, 32.00, ['Navy', 'Grey marl'], $apparelSizes, 3, 'Loopback cotton for everyday comfort.'],
    ['Corduroy overshirt', 'Men\'s apparel', 'Northline Apparel', 14.00, 48.00, ['Tobacco', 'Navy'], $apparelSizes, 2, 'Soft needlecord to wear as a shirt or light jacket.'],
    ['Performance running tee', 'Men\'s apparel', 'Stridewell', 5.50, 22.00, ['Black', 'Electric blue'], $apparelSizes, 3, 'Quick-dry fabric with flat seams.'],
    ['Tailored wool trousers', 'Men\'s apparel', 'Lumen & Loom', 21.00, 74.00, ['Charcoal', 'Navy'], ['30', '32', '34', '36'], 1, 'Sharp tailoring in a soft wool blend.'],
    ['Leather white trainers', 'Footwear', 'Stridewell', 22.00, 79.00, ['White', 'White/green'], ['38', '39', '40', '41', '42', '43', '44'], 5, 'Clean leather trainers on a cushioned sole.'],
    ['Suede Chelsea boots', 'Footwear', 'Cove Leather', 34.00, 119.00, ['Tan', 'Black'], ['39', '40', '41', '42', '43', '44'], 3, 'Elastic sides and a lightweight sole.'],
    ['Knit running shoes', 'Footwear', 'Stridewell', 24.00, 85.00, ['Black/white', 'Grey/orange'], ['38', '39', '40', '41', '42', '43', '44'], 4, 'A breathable knit upper with responsive foam.'],
    ['Leather loafers', 'Footwear', 'Cove Leather', 30.00, 105.00, ['Brown', 'Black'], ['40', '41', '42', '43', '44'], 2, 'Hand-finished leather penny loafers.'],
    ['Strappy block-heel sandals', 'Footwear', 'Maison Verane', 18.00, 62.00, ['Nude', 'Black'], ['36', '37', '38', '39', '40', '41'], 3, 'A comfortable block heel for long days.'],
    ['Canvas high-tops', 'Footwear', 'Stridewell', 12.00, 42.00, ['Off-white', 'Black'], ['37', '38', '39', '40', '41', '42', '43', '44'], 3, 'The classic high-top in sturdy canvas.'],
    ['Ballet flats', 'Footwear', 'Maison Verane', 14.00, 48.00, ['Black', 'Blush'], ['36', '37', '38', '39', '40', '41'], 2, 'Soft leather flats that fold for travel.'],
    ['Hiking boots', 'Footwear', 'Stridewell', 36.00, 125.00, ['Brown', 'Grey'], ['39', '40', '41', '42', '43', '44', '45'], 1, 'Waterproof membrane and a grippy outsole.'],
    ['Slide sandals', 'Footwear', 'Stridewell', 5.00, 19.00, ['Black', 'Sand'], ['37', '39', '41', '43', '45'], 3, 'Moulded footbed slides for the pool or home.'],
];
foreach ($fashion as [$name, $category, $brand, $cost, $price, $colours, $sizes, $weight, $short]) {
    $variants = count($colours) * count($sizes);
    $add([
        'name' => $name, 'category' => $category, 'brand' => $brand, 'unit' => 'pc', 'cost' => $cost, 'price' => $price,
        'stock' => 3 * $variants + 2 * $weight, 'alert' => 2, 'weight' => $weight, 'qty' => [1, 2],
        'short' => $short,
        'variants' => ['options' => ['Size' => $sizes, 'Colour' => $colours], 'extra' => []],
        'flags' => $weight >= 4 ? ['featured' => true] : [],
    ]);
}

// Bags and accessories (single variant or colour only)
$accessories = [
    ['Leather tote bag', 'Cove Leather', 32.00, 110.00, ['Tan', 'Black'], 4, 'Roomy leather tote with an inner zip pocket.'],
    ['Crossbody saddle bag', 'Cove Leather', 22.00, 79.00, ['Cognac', 'Black'], 3, 'A compact saddle bag with an adjustable strap.'],
    ['Canvas weekender bag', 'Northline Apparel', 24.00, 82.00, ['Navy', 'Olive'], 2, 'Waxed canvas holdall with leather trims.'],
    ['Minimal leather backpack', 'Cove Leather', 38.00, 129.00, ['Black'], 2, 'Padded laptop sleeve and magnetic closures.'],
    ['Leather card wallet', 'Cove Leather', 6.50, 29.00, ['Brown', 'Black', 'Navy'], 4, 'Slim card holder with four slots.'],
    ['Woven belt', 'Northline Apparel', 5.00, 22.00, ['Tan', 'Navy'], 2, 'Braided elastic belt with a leather tab.'],
    ['Silk square scarf', 'Maison Verane', 9.00, 35.00, ['Print A', 'Print B'], 2, 'Hand-rolled edges, pure silk.'],
    ['Wool beanie', 'Northline Apparel', 3.80, 18.00, ['Charcoal', 'Mustard', 'Navy'], 3, 'Ribbed wool blend with a turn-up.'],
    ['Polarised sunglasses', 'Maison Verane', 8.00, 39.00, ['Tortoise', 'Black'], 3, 'Lightweight acetate frames, UV400 lenses.'],
    ['Gold-tone hoop earrings', 'Maison Verane', 4.50, 24.00, ['Gold'], 3, 'Everyday hoops in a polished finish.'],
    ['Layered pendant necklace', 'Maison Verane', 6.00, 29.00, ['Gold', 'Silver'], 2, 'Two fine chains with a small pendant.'],
    ['Classic leather watch', 'Cove Leather', 26.00, 89.00, ['Brown strap', 'Black strap'], 2, 'A clean dial on a leather strap.'],
    ['Baseball cap', 'Stridewell', 4.00, 19.00, ['Black', 'Stone', 'Navy'], 3, 'Washed cotton cap with an adjustable back.'],
    ['Packable umbrella', 'Northline Apparel', 5.50, 22.00, ['Black', 'Navy'], 1, 'Windproof frame that folds to pocket size.'],
];
foreach ($accessories as [$name, $brand, $cost, $price, $colours, $weight, $short]) {
    $row = [
        'name' => $name, 'category' => 'Bags & accessories', 'brand' => $brand, 'unit' => 'pc', 'cost' => $cost, 'price' => $price,
        'stock' => 8 * count($colours) + 3 * $weight, 'alert' => 3, 'weight' => $weight, 'qty' => [1, 1], 'short' => $short,
    ];
    if (count($colours) > 1) {
        $row['variants'] = ['options' => ['Colour' => $colours], 'extra' => []];
    }
    if ($name === 'Minimal leather backpack') {
        $row['flags'] = ['low_stock' => true];
    }
    $add($row);
}

// Beauty and personal care
$beauty = [
    ['Hydrating face serum 30 ml', 'Skin care', 6.00, 28.00, 4], ['Daily moisturiser SPF 30 50 ml', 'Skin care', 5.50, 24.00, 4],
    ['Gentle foaming cleanser 150 ml', 'Skin care', 3.20, 16.00, 3], ['Overnight repair cream 50 ml', 'Skin care', 7.80, 34.00, 2],
    ['Clay detox face mask 75 ml', 'Skin care', 4.00, 19.00, 2], ['Vitamin C brightening serum 30 ml', 'Skin care', 6.80, 32.00, 3],
    ['Nourishing lip balm trio', 'Skin care', 2.10, 12.00, 3], ['Hand cream gift set', 'Skin care', 5.00, 22.00, 2],
    ['Eau de parfum Amber Dusk 50 ml', 'Fragrance', 14.00, 58.00, 2], ['Eau de parfum Citrus Grove 50 ml', 'Fragrance', 14.00, 58.00, 2],
    ['Scented soy candle Fig & Cedar', 'Fragrance', 5.20, 26.00, 3], ['Reed diffuser Linen Breeze', 'Fragrance', 6.00, 29.00, 2],
];
foreach ($beauty as [$name, $category, $cost, $price, $weight]) {
    $add([
        'name' => $name, 'category' => $category, 'brand' => 'Petal & Pine', 'unit' => 'pc', 'cost' => $cost, 'price' => $price,
        'stock' => 20 + 8 * $weight, 'alert' => 5, 'weight' => $weight, 'qty' => [1, 2],
        'short' => 'Cruelty-free formula, made in small batches.',
    ]);
}

// Lifestyle tech
$tech = [
    ['Wireless earbuds Air', 'Audio', 'Tunewave', 16.00, 49.00, 4], ['Over-ear ANC headphones', 'Audio', 'Tunewave', 38.00, 119.00, 3],
    ['Mini Bluetooth speaker', 'Audio', 'Tunewave', 9.00, 29.00, 3], ['Waterproof shower speaker', 'Audio', 'Tunewave', 7.50, 24.00, 2],
    ['Vinyl-style turntable speaker', 'Audio', 'Tunewave', 42.00, 129.00, 1], ['Sport earphones', 'Audio', 'Tunewave', 6.00, 19.00, 2],
    ['Smartwatch Studio', 'Wearables', 'Orbix', 48.00, 149.00, 3], ['Fitness band Glow', 'Wearables', 'Orbix', 14.00, 45.00, 3],
    ['Smart ring sleep tracker', 'Wearables', 'Orbix', 55.00, 169.00, 1], ['Kids smartwatch', 'Wearables', 'Orbix', 21.00, 59.00, 1],
    ['MagSafe-style wallet', 'Phone accessories', 'Chargely', 5.00, 22.00, 3], ['Clear phone case', 'Phone accessories', 'Chargely', 2.00, 12.00, 4],
    ['Vegan leather phone case', 'Phone accessories', 'Chargely', 4.00, 19.00, 3], ['Wireless charging stand', 'Phone accessories', 'Chargely', 9.00, 29.00, 3],
    ['Compact power bank 10000 mAh', 'Phone accessories', 'Chargely', 8.00, 25.00, 4], ['Braided USB-C cable 2 m', 'Phone accessories', 'Chargely', 1.80, 9.00, 4],
    ['Phone camera lens kit', 'Phone accessories', 'Chargely', 6.00, 24.00, 2], ['Desk phone stand oak', 'Phone accessories', 'Chargely', 4.50, 18.00, 2],
    ['Travel tech organiser', 'Phone accessories', 'Northline Apparel', 5.50, 21.00, 2], ['Smart tracker tag 2 pack', 'Phone accessories', 'Chargely', 10.00, 32.00, 3],
];
foreach ($tech as [$name, $category, $brand, $cost, $price, $weight]) {
    $add([
        'name' => $name, 'category' => $category, 'brand' => $brand, 'unit' => 'pc', 'cost' => $cost, 'price' => $price,
        'stock' => 10 + 6 * $weight, 'alert' => 3, 'weight' => $weight, 'qty' => [1, 1],
        'short' => 'Designed to go with everything you carry.', 'flags' => ['warranty' => [12, 'months']],
    ]);
}

// Gourmet gifts
$gourmet = [
    ['Single-origin coffee beans 250 g', 'Coffee & tea', 'Highland Bean', 4.20, 14.00, 4], ['Espresso blend coffee 500 g', 'Coffee & tea', 'Highland Bean', 6.80, 22.00, 3],
    ['Cold brew coffee bags 10 pack', 'Coffee & tea', 'Highland Bean', 3.10, 11.00, 2], ['Loose leaf Earl Grey 100 g', 'Coffee & tea', 'Highland Bean', 2.60, 9.50, 3],
    ['Matcha green tea powder 50 g', 'Coffee & tea', 'Highland Bean', 5.20, 18.00, 2], ['Herbal tea gift tin', 'Coffee & tea', 'Highland Bean', 4.80, 16.00, 2],
    ['Ceramic pour-over coffee set', 'Coffee & tea', 'Highland Bean', 9.50, 34.00, 1], ['Glass tea infuser bottle', 'Coffee & tea', 'Highland Bean', 4.00, 15.00, 2],
    ['Dark chocolate 70% bar trio', 'Chocolate & snacks', 'Cocoa Lane', 3.20, 12.00, 4], ['Sea salt caramel truffles 16', 'Chocolate & snacks', 'Cocoa Lane', 5.60, 19.00, 3],
    ['Chocolate-covered almonds 200 g', 'Chocolate & snacks', 'Cocoa Lane', 3.40, 11.50, 2], ['Artisan shortbread tin', 'Chocolate & snacks', 'Cocoa Lane', 3.80, 13.00, 2],
    ['Gourmet popcorn trio', 'Chocolate & snacks', 'Cocoa Lane', 3.00, 10.50, 2], ['Hot chocolate flakes 250 g', 'Chocolate & snacks', 'Cocoa Lane', 3.60, 12.00, 2],
    ['Wildflower honey jar 340 g', 'Pantry gifts', 'Golden Field', 3.90, 12.50, 3], ['Extra virgin olive oil 500 ml', 'Pantry gifts', 'Casa Lumi', 5.80, 18.00, 2],
    ['Aged balsamic vinegar 250 ml', 'Pantry gifts', 'Casa Lumi', 4.60, 15.00, 1], ['Chilli oil crunch jar', 'Pantry gifts', 'Lotus Garden', 3.20, 10.00, 2],
    ['Truffle sea salt 80 g', 'Pantry gifts', 'Casa Lumi', 4.10, 14.00, 1], ['Breakfast hamper', 'Pantry gifts', 'Golden Field', 14.00, 45.00, 2],
];
foreach ($gourmet as [$name, $category, $brand, $cost, $price, $weight]) {
    $add([
        'name' => $name, 'category' => $category, 'brand' => $brand, 'unit' => 'pc', 'cost' => $cost, 'price' => $price,
        'stock' => 15 + 8 * $weight, 'alert' => 4, 'weight' => $weight, 'qty' => [1, 2],
        'short' => 'Small-batch, beautifully packaged, ready to give.',
    ]);
}

// More everyday pieces: [name, category, brand, cost, price, colours, weight]
foreach ([
    ['Cotton socks 3 pack', 'Men\'s apparel', 'Northline Apparel', 2.40, 12.00, ['Navy mix', 'Neutral mix'], 4],
    ['Bamboo boxer briefs 2 pack', 'Men\'s apparel', 'Northline Apparel', 4.00, 18.00, ['Black', 'Grey'], 3],
    ['Lounge joggers', 'Men\'s apparel', 'Stridewell', 8.50, 32.00, ['Black', 'Grey marl'], 3],
    ['Leather gloves', 'Bags & accessories', 'Cove Leather', 9.00, 34.00, ['Black', 'Brown'], 1],
    ['Cashmere-blend scarf', 'Bags & accessories', 'Lumen & Loom', 10.50, 39.00, ['Camel', 'Grey'], 2],
    ['Canvas tote bag', 'Bags & accessories', 'Northline Apparel', 3.00, 15.00, ['Natural', 'Black'], 4],
    ['Belt bag', 'Bags & accessories', 'Stridewell', 7.00, 26.00, ['Black', 'Olive'], 3],
    ['Hair claw clip set', 'Bags & accessories', 'Maison Verane', 1.80, 10.00, ['Tortoise'], 3],
    ['Sleep eye mask silk', 'Bags & accessories', 'Maison Verane', 3.50, 16.00, ['Champagne', 'Navy'], 2],
    ['Cotton pyjama set', "Women's apparel", 'Lumen & Loom', 12.00, 44.00, ['Blue stripe', 'Pink stripe'], 2],
    ['Yoga leggings', "Women's apparel", 'Stridewell', 8.00, 34.00, ['Black', 'Plum'], 4],
    ['Seamless sports bra', "Women's apparel", 'Stridewell', 5.50, 24.00, ['Black', 'Sage'], 3],
    ['Lightweight rain mac', "Women's apparel", 'Northline Apparel', 18.00, 65.00, ['Stone', 'Navy'], 2],
    ['Waffle bath robe', "Women's apparel", 'Lumen & Loom', 13.00, 46.00, ['White', 'Grey'], 1],
    ['Shoe care kit', 'Footwear', 'Cove Leather', 4.20, 18.00, ['Natural'], 2],
    ['Memory foam insoles', 'Footwear', 'Stridewell', 2.50, 12.00, ['Standard'], 2],
    ['Body wash and lotion duo', 'Skin care', 'Petal & Pine', 5.00, 22.00, ['Fig', 'Citrus'], 2],
    ['Bamboo hair brush', 'Skin care', 'Petal & Pine', 2.20, 11.00, ['Natural'], 2],
    ['Travel toiletry bag', 'Bags & accessories', 'Cove Leather', 6.00, 24.00, ['Black', 'Tan'], 2],
] as [$name, $category, $brand, $cost, $price, $colours, $weight]) {
    $row = [
        'name' => $name, 'category' => $category, 'brand' => $brand, 'unit' => 'pc', 'cost' => $cost, 'price' => $price,
        'stock' => 8 * count($colours) + 3 * $weight, 'alert' => 3, 'weight' => $weight, 'qty' => [1, 2],
        'short' => 'Everyday essentials, thoughtfully made.',
    ];
    if (count($colours) > 1) {
        $row['variants'] = ['options' => ['Colour' => $colours], 'extra' => []];
    }
    $add($row);
}

// Services
$add(['name' => 'Gift wrapping', 'category' => 'Services', 'brand' => null, 'unit' => 'pc', 'type' => 'service', 'cost' => 0, 'price' => 3.50, 'weight' => 2]);
$add(['name' => 'Express alterations', 'category' => 'Services', 'brand' => null, 'unit' => 'pc', 'type' => 'service', 'cost' => 0, 'price' => 9.00, 'weight' => 1]);

return $rows;
