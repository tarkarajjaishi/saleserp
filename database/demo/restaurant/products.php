<?php

/*
 * Restaurant demo catalogue: ~40 ingredients (stocked, not sold directly)
 * and ~60 menu items. Menu items are combo products whose components are the
 * ingredients, so each sale draws ingredient stock down by the recipe
 * quantities. (SalePro's manufacturing recipes are not exploded at sale
 * time; combo components are, which is the supported way to model this.)
 * All menu items route to the kitchen screen.
 */

$rows = [];

// Ingredients: code => [name, unit, cost per unit, stock, alert, category]
$ingredients = [
    'IN01' => ['Chicken breast', 'kg', 5.20, 60, 10, 'Meat and poultry'],
    'IN02' => ['Beef mince', 'kg', 6.40, 45, 8, 'Meat and poultry'],
    'IN03' => ['Lamb shoulder', 'kg', 9.80, 25, 5, 'Meat and poultry'],
    'IN04' => ['White fish fillet', 'kg', 8.60, 20, 4, 'Fish and seafood'],
    'IN05' => ['Prawns', 'kg', 12.50, 15, 3, 'Fish and seafood'],
    'IN06' => ['Basmati rice', 'kg', 1.60, 80, 15, 'Dry store'],
    'IN07' => ['Spaghetti', 'kg', 1.40, 40, 8, 'Dry store'],
    'IN08' => ['Plain flour', 'kg', 0.70, 60, 10, 'Dry store'],
    'IN09' => ['Burger buns', 'pc', 0.25, 300, 60, 'Bakery'],
    'IN10' => ['Pizza dough ball', 'pc', 0.35, 200, 40, 'Bakery'],
    'IN11' => ['Flatbread', 'pc', 0.20, 250, 50, 'Bakery'],
    'IN12' => ['Potatoes', 'kg', 0.60, 120, 20, 'Vegetables'],
    'IN13' => ['Onions', 'kg', 0.55, 60, 10, 'Vegetables'],
    'IN14' => ['Tomatoes', 'kg', 1.40, 50, 10, 'Vegetables'],
    'IN15' => ['Lettuce', 'kg', 1.80, 25, 5, 'Vegetables'],
    'IN16' => ['Bell peppers', 'kg', 2.10, 25, 5, 'Vegetables'],
    'IN17' => ['Mushrooms', 'kg', 3.20, 20, 4, 'Vegetables'],
    'IN18' => ['Garlic', 'kg', 3.00, 10, 2, 'Vegetables'],
    'IN19' => ['Lemons', 'kg', 1.90, 15, 3, 'Vegetables'],
    'IN20' => ['Fresh herbs mix', 'kg', 6.00, 6, 1, 'Vegetables'],
    'IN21' => ['Mozzarella', 'kg', 6.80, 30, 6, 'Dairy'],
    'IN22' => ['Cheddar cheese', 'kg', 7.10, 20, 4, 'Dairy'],
    'IN23' => ['Butter', 'kg', 6.20, 15, 3, 'Dairy'],
    'IN24' => ['Fresh cream', 'L', 3.40, 20, 4, 'Dairy'],
    'IN25' => ['Milk', 'L', 0.95, 60, 10, 'Dairy'],
    'IN26' => ['Eggs', 'pc', 0.18, 600, 100, 'Dairy'],
    'IN27' => ['Tomato sauce base', 'L', 1.80, 40, 8, 'Sauces'],
    'IN28' => ['Curry sauce base', 'L', 2.60, 30, 6, 'Sauces'],
    'IN29' => ['House dressing', 'L', 3.10, 12, 2, 'Sauces'],
    'IN30' => ['Frying oil', 'L', 1.70, 60, 12, 'Dry store'],
    'IN31' => ['Coffee beans', 'kg', 14.00, 12, 2, 'Beverage stock'],
    'IN32' => ['Black tea leaves', 'kg', 9.00, 5, 1, 'Beverage stock'],
    'IN33' => ['Orange juice', 'L', 1.30, 40, 8, 'Beverage stock'],
    'IN34' => ['Soft drink syrup', 'L', 2.80, 20, 4, 'Beverage stock'],
    'IN35' => ['Sugar', 'kg', 0.90, 30, 5, 'Dry store'],
    'IN36' => ['Chocolate', 'kg', 7.50, 8, 2, 'Dessert stock'],
    'IN37' => ['Vanilla ice cream', 'L', 3.20, 20, 4, 'Dessert stock'],
    'IN38' => ['Seasonal fruit', 'kg', 2.40, 20, 4, 'Dessert stock'],
    'IN39' => ['Chickpeas', 'kg', 1.50, 15, 3, 'Dry store'],
    'IN40' => ['Saffron', 'g', 0.60, 40, 10, 'Dry store'],
];
foreach ($ingredients as $code => [$name, $unit, $cost, $stock, $alert, $category]) {
    $rows[] = [
        'code' => 'RS-'.$code, 'name' => $name, 'category' => 'Ingredients: '.$category, 'brand' => null,
        'unit' => $unit, 'cost' => $cost, 'price' => round($cost * 1.2, 2), 'stock' => $stock * 4, 'alert' => $alert * 2,
        'weight' => 1, 'flags' => ['not_for_sale' => true, 'decimal' => in_array($unit, ['kg', 'L'], true)]
            + ($code === 'IN40' ? ['low_stock' => true] : []),
    ];
}

// Menu: [name, category, price, weight, [[ingredient, qty], ...]]
$menu = [
    ['Garlic bread', 'Starters', 3.90, 4, [['IN11', 1], ['IN23', 0.02], ['IN18', 0.01]]],
    ['Tomato bruschetta', 'Starters', 4.50, 3, [['IN11', 1], ['IN14', 0.08], ['IN20', 0.005]]],
    ['Crispy calamari-style fish bites', 'Starters', 6.90, 2, [['IN04', 0.12], ['IN08', 0.03], ['IN30', 0.05], ['IN19', 0.02]]],
    ['Hummus and warm flatbread', 'Starters', 4.90, 3, [['IN39', 0.1], ['IN11', 1], ['IN19', 0.01]]],
    ['Soup of the day', 'Starters', 4.20, 4, [['IN14', 0.15], ['IN13', 0.05], ['IN24', 0.03]]],
    ['Chicken wings (6)', 'Starters', 6.50, 4, [['IN01', 0.25], ['IN30', 0.05], ['IN27', 0.03]]],
    ['Loaded potato skins', 'Starters', 5.50, 2, [['IN12', 0.25], ['IN22', 0.05], ['IN30', 0.04]]],
    ['Prawn cocktail', 'Starters', 7.20, 1, [['IN05', 0.1], ['IN15', 0.04], ['IN29', 0.02]]],
    ['Classic beef burger', 'Burgers', 9.90, 5, [['IN02', 0.18], ['IN09', 1], ['IN15', 0.02], ['IN14', 0.03], ['IN12', 0.2], ['IN30', 0.05]]],
    ['Cheeseburger', 'Burgers', 10.50, 5, [['IN02', 0.18], ['IN09', 1], ['IN22', 0.03], ['IN12', 0.2], ['IN30', 0.05]]],
    ['Double smash burger', 'Burgers', 12.90, 3, [['IN02', 0.3], ['IN09', 1], ['IN22', 0.05], ['IN12', 0.2], ['IN30', 0.05]]],
    ['Grilled chicken burger', 'Burgers', 9.50, 4, [['IN01', 0.16], ['IN09', 1], ['IN15', 0.02], ['IN29', 0.02], ['IN12', 0.2], ['IN30', 0.05]]],
    ['Mushroom and cheese burger', 'Burgers', 9.90, 2, [['IN02', 0.18], ['IN09', 1], ['IN17', 0.05], ['IN22', 0.03], ['IN12', 0.2]]],
    ['Veggie bean burger', 'Burgers', 8.90, 2, [['IN39', 0.15], ['IN09', 1], ['IN15', 0.02], ['IN12', 0.2], ['IN30', 0.05]]],
    ['Margherita pizza', 'Pizza', 8.90, 5, [['IN10', 1], ['IN27', 0.08], ['IN21', 0.12], ['IN20', 0.003]]],
    ['Pepperoni-style chicken pizza', 'Pizza', 10.90, 4, [['IN10', 1], ['IN27', 0.08], ['IN21', 0.12], ['IN01', 0.08]]],
    ['Vegetable supreme pizza', 'Pizza', 10.50, 3, [['IN10', 1], ['IN27', 0.08], ['IN21', 0.1], ['IN16', 0.05], ['IN17', 0.04], ['IN13', 0.03]]],
    ['Four cheese pizza', 'Pizza', 11.50, 2, [['IN10', 1], ['IN27', 0.06], ['IN21', 0.1], ['IN22', 0.06]]],
    ['Spicy beef pizza', 'Pizza', 11.90, 2, [['IN10', 1], ['IN27', 0.08], ['IN21', 0.1], ['IN02', 0.1], ['IN16', 0.03]]],
    ['Seafood pizza', 'Pizza', 13.50, 1, [['IN10', 1], ['IN27', 0.08], ['IN21', 0.1], ['IN05', 0.08]]],
    ['Spaghetti bolognese', 'Pasta', 10.90, 4, [['IN07', 0.12], ['IN02', 0.12], ['IN27', 0.1], ['IN13', 0.03]]],
    ['Creamy mushroom pasta', 'Pasta', 10.50, 3, [['IN07', 0.12], ['IN17', 0.08], ['IN24', 0.08], ['IN18', 0.005]]],
    ['Chicken alfredo', 'Pasta', 11.90, 3, [['IN07', 0.12], ['IN01', 0.12], ['IN24', 0.08], ['IN23', 0.02]]],
    ['Garlic prawn linguine', 'Pasta', 13.90, 2, [['IN07', 0.12], ['IN05', 0.1], ['IN18', 0.01], ['IN23', 0.02]]],
    ['Arrabbiata pasta', 'Pasta', 9.50, 2, [['IN07', 0.12], ['IN27', 0.12], ['IN16', 0.03], ['IN18', 0.005]]],
    ['Chicken curry with rice', 'Mains', 12.50, 5, [['IN01', 0.18], ['IN28', 0.15], ['IN06', 0.1], ['IN13', 0.04]]],
    ['Lamb curry with rice', 'Mains', 14.90, 3, [['IN03', 0.18], ['IN28', 0.15], ['IN06', 0.1], ['IN13', 0.04]]],
    ['Saffron chicken biryani', 'Mains', 13.90, 4, [['IN01', 0.2], ['IN06', 0.15], ['IN40', 1], ['IN13', 0.05]]],
    ['Vegetable biryani', 'Mains', 11.50, 2, [['IN06', 0.15], ['IN16', 0.06], ['IN17', 0.05], ['IN40', 1]]],
    ['Grilled fish with lemon butter', 'Mains', 15.90, 2, [['IN04', 0.22], ['IN23', 0.03], ['IN19', 0.03], ['IN12', 0.2]]],
    ['Fish and chips', 'Mains', 13.50, 4, [['IN04', 0.2], ['IN08', 0.05], ['IN12', 0.3], ['IN30', 0.08]]],
    ['Half roast chicken', 'Mains', 13.90, 3, [['IN01', 0.45], ['IN12', 0.25], ['IN20', 0.005]]],
    ['Beef kebab plate', 'Mains', 14.50, 3, [['IN02', 0.22], ['IN11', 1], ['IN06', 0.1], ['IN15', 0.03]]],
    ['Chicken shawarma wrap', 'Mains', 8.90, 4, [['IN01', 0.15], ['IN11', 1], ['IN15', 0.02], ['IN29', 0.02]]],
    ['Stuffed peppers', 'Mains', 11.90, 1, [['IN16', 0.25], ['IN06', 0.08], ['IN02', 0.08], ['IN27', 0.05]]],
    ['Steak and fries', 'Mains', 19.90, 2, [['IN02', 0.3], ['IN12', 0.3], ['IN23', 0.02], ['IN30', 0.06]]],
    ['Caesar salad', 'Salads', 8.50, 3, [['IN15', 0.12], ['IN01', 0.1], ['IN22', 0.02], ['IN29', 0.03]]],
    ['Greek-style salad', 'Salads', 7.90, 2, [['IN15', 0.1], ['IN14', 0.08], ['IN13', 0.03], ['IN29', 0.03]]],
    ['Grilled chicken salad', 'Salads', 9.50, 2, [['IN15', 0.12], ['IN01', 0.15], ['IN16', 0.04], ['IN29', 0.03]]],
    ['Chickpea and herb salad', 'Salads', 7.50, 1, [['IN39', 0.12], ['IN14', 0.05], ['IN20', 0.01], ['IN19', 0.02]]],
    ['French fries', 'Sides', 3.20, 5, [['IN12', 0.25], ['IN30', 0.05]]],
    ['Cheesy fries', 'Sides', 4.20, 3, [['IN12', 0.25], ['IN22', 0.04], ['IN30', 0.05]]],
    ['Steamed rice', 'Sides', 2.50, 3, [['IN06', 0.12]]],
    ['Side salad', 'Sides', 3.00, 2, [['IN15', 0.06], ['IN14', 0.04], ['IN29', 0.01]]],
    ['Onion rings', 'Sides', 3.50, 3, [['IN13', 0.15], ['IN08', 0.04], ['IN30', 0.05]]],
    ['Chocolate brownie with ice cream', 'Desserts', 5.90, 4, [['IN36', 0.06], ['IN08', 0.04], ['IN26', 1], ['IN37', 0.08]]],
    ['Vanilla ice cream (3 scoops)', 'Desserts', 4.50, 3, [['IN37', 0.15]]],
    ['Fresh fruit platter', 'Desserts', 5.50, 2, [['IN38', 0.25]]],
    ['Pancakes with syrup', 'Desserts', 5.20, 2, [['IN08', 0.08], ['IN26', 1], ['IN25', 0.1], ['IN35', 0.02]]],
    ['Chocolate lava cake', 'Desserts', 6.50, 2, [['IN36', 0.08], ['IN26', 2], ['IN23', 0.03], ['IN35', 0.03]]],
    ['Espresso', 'Hot drinks', 2.20, 4, [['IN31', 0.018]]],
    ['Cappuccino', 'Hot drinks', 3.20, 5, [['IN31', 0.018], ['IN25', 0.15]]],
    ['Cafe latte', 'Hot drinks', 3.40, 4, [['IN31', 0.018], ['IN25', 0.2]]],
    ['Hot chocolate', 'Hot drinks', 3.50, 2, [['IN36', 0.03], ['IN25', 0.25]]],
    ['Masala tea', 'Hot drinks', 2.50, 3, [['IN32', 0.005], ['IN25', 0.1], ['IN35', 0.01]]],
    ['Fresh orange juice', 'Cold drinks', 3.90, 4, [['IN33', 0.3]]],
    ['Soft drink (glass)', 'Cold drinks', 2.50, 5, [['IN34', 0.06]]],
    ['Lemon mint cooler', 'Cold drinks', 3.50, 3, [['IN19', 0.05], ['IN20', 0.005], ['IN35', 0.02]]],
    ['Chocolate milkshake', 'Cold drinks', 4.90, 3, [['IN25', 0.25], ['IN37', 0.1], ['IN36', 0.02]]],
    ['Iced latte', 'Cold drinks', 3.90, 3, [['IN31', 0.018], ['IN25', 0.2]]],
];
foreach ($menu as $i => [$name, $category, $price, $weight, $components]) {
    $rows[] = [
        'code' => sprintf('RS-M%03d', $i + 1), 'name' => $name, 'category' => $category, 'brand' => null,
        'unit' => 'pc', 'type' => 'combo', 'cost' => 0, 'price' => $price, 'weight' => $weight, 'qty' => [1, 2],
        'components' => array_map(fn ($c) => ['RS-'.$c[0], $c[1]], $components),
        'flags' => ['kitchen' => true] + (in_array($category, ['Burgers', 'Pizza'], true) && $weight >= 4 ? ['featured' => true] : []),
    ];
}

// Bottled drinks sold as stocked items.
foreach ([['Still water 500 ml', 0.25, 1.50, 5], ['Sparkling water 500 ml', 0.30, 1.80, 3], ['Cola can 330 ml', 0.40, 2.20, 4], ['Ginger beer 330 ml', 0.55, 2.50, 2]] as $i => [$name, $cost, $price, $weight]) {
    $rows[] = ['code' => sprintf('RS-D%02d', $i + 1), 'name' => $name, 'category' => 'Cold drinks', 'brand' => 'Clearbrook Drinks',
        'unit' => 'pc', 'cost' => $cost, 'price' => $price, 'stock' => 120, 'alert' => 24, 'weight' => $weight, 'flags' => ['kitchen' => true]];
}

return $rows;
