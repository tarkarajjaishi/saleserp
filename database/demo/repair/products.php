<?php

/*
 * Service/repair centre demo catalogue: 40 spare parts, a few counter
 * accessories, and 15 services. Brands and models are fictional. Parts are
 * plain stock items (the repair module does not take batch, IMEI or variant
 * products as parts).
 */

$rows = [];
$n = 0;
$add = function (array $row) use (&$rows, &$n) {
    $n++;
    $rows[] = $row + ['code' => sprintf('RP%04d', $n)];
};

$parts = [
    // name, category, brand, cost, price, weight, stock
    ['Screen assembly Orbix S9', 'Screens', 'PartsPro', 38.00, 79.00, 4, 10],
    ['Screen assembly Orbix A5', 'Screens', 'PartsPro', 19.00, 45.00, 4, 12],
    ['Screen assembly Lumora 14', 'Screens', 'PartsPro', 52.00, 109.00, 3, 8],
    ['Screen assembly Lumora 13', 'Screens', 'PartsPro', 44.00, 95.00, 3, 8],
    ['Screen assembly Kairo Note 12', 'Screens', 'PartsPro', 24.00, 55.00, 4, 10],
    ['Screen assembly Zentrix Edge 5', 'Screens', 'PartsPro', 29.00, 65.00, 2, 6],
    ['Tablet digitizer Orbix Tab 8', 'Screens', 'PartsPro', 21.00, 49.00, 1, 4],
    ['Laptop screen 15.6" FHD', 'Screens', 'PartsPro', 46.00, 99.00, 2, 5],
    ['Battery Orbix S9', 'Batteries', 'CellCore', 9.50, 29.00, 4, 14],
    ['Battery Orbix A5', 'Batteries', 'CellCore', 6.00, 22.00, 3, 14],
    ['Battery Lumora 14', 'Batteries', 'CellCore', 12.00, 35.00, 3, 10],
    ['Battery Lumora 13', 'Batteries', 'CellCore', 11.00, 33.00, 3, 10],
    ['Battery Kairo Note 12', 'Batteries', 'CellCore', 7.00, 24.00, 3, 12],
    ['Battery Zentrix Edge 5', 'Batteries', 'CellCore', 8.00, 25.00, 2, 8],
    ['Laptop battery 6-cell universal', 'Batteries', 'CellCore', 22.00, 55.00, 2, 6],
    ['Charging port flex Orbix S9', 'Charging ports and flex cables', 'PartsPro', 3.20, 18.00, 3, 15],
    ['Charging port flex Lumora 14', 'Charging ports and flex cables', 'PartsPro', 4.10, 22.00, 3, 12],
    ['Charging port flex Kairo Note 12', 'Charging ports and flex cables', 'PartsPro', 2.80, 16.00, 3, 12],
    ['USB-C port module universal', 'Charging ports and flex cables', 'PartsPro', 2.20, 14.00, 2, 15],
    ['Volume button flex cable', 'Charging ports and flex cables', 'PartsPro', 1.80, 12.00, 1, 10],
    ['Rear camera module Orbix S9', 'Cameras', 'OptiFix', 16.00, 45.00, 2, 6],
    ['Rear camera module Lumora 14', 'Cameras', 'OptiFix', 22.00, 59.00, 1, 5],
    ['Front camera module universal', 'Cameras', 'OptiFix', 6.50, 24.00, 1, 8],
    ['Camera lens glass Orbix S9', 'Cameras', 'OptiFix', 1.10, 12.00, 2, 20],
    ['Loudspeaker module', 'Audio parts', 'PartsPro', 2.40, 15.00, 2, 15],
    ['Earpiece speaker', 'Audio parts', 'PartsPro', 1.90, 12.00, 2, 15],
    ['Microphone module', 'Audio parts', 'PartsPro', 1.60, 12.00, 1, 15],
    ['Back glass panel Orbix S9', 'Housings', 'PartsPro', 6.00, 25.00, 2, 10],
    ['Back glass panel Lumora 14', 'Housings', 'PartsPro', 7.50, 29.00, 2, 8],
    ['Mid-frame housing Kairo Note 12', 'Housings', 'PartsPro', 9.00, 32.00, 1, 5],
    ['SIM tray Orbix S9', 'Housings', 'PartsPro', 0.60, 6.00, 1, 20],
    ['Laptop keyboard UK layout', 'Laptop parts', 'PartsPro', 14.00, 39.00, 2, 6],
    ['Laptop cooling fan', 'Laptop parts', 'PartsPro', 6.80, 25.00, 2, 8],
    ['Laptop DC power jack', 'Laptop parts', 'PartsPro', 2.40, 18.00, 2, 10],
    ['SSD 512 GB SATA', 'Laptop parts', 'Veltron', 28.00, 59.00, 2, 8],
    ['RAM module 8 GB DDR4', 'Laptop parts', 'Veltron', 15.00, 35.00, 2, 8],
    ['Thermal paste 4 g', 'Consumables', 'PartsPro', 1.20, 6.00, 3, 25],
    ['Adhesive strips set', 'Consumables', 'PartsPro', 0.40, 4.00, 4, 60],
    ['Water damage cleaning kit', 'Consumables', 'PartsPro', 3.00, 12.00, 2, 15],
    ['Tempered glass protector universal', 'Consumables', 'PartsPro', 0.60, 7.00, 4, 50],
];
foreach ($parts as $i => [$name, $category, $brand, $cost, $price, $weight, $stock]) {
    $add([
        'name' => $name, 'category' => $category, 'brand' => $brand, 'unit' => 'pc', 'cost' => $cost, 'price' => $price,
        'stock' => $stock * 2, 'alert' => max(2, intdiv($stock, 3)), 'weight' => $weight, 'qty' => [1, 1],
        'flags' => in_array($name, ['Rear camera module Lumora 14', 'Mid-frame housing Kairo Note 12'], true)
            ? ['low_stock' => true, 'warranty' => [3, 'months']] : ['warranty' => [3, 'months']],
    ]);
}

foreach ([
    ['USB-C charging cable 1 m', 'Accessories', 'Chargely', 1.20, 4.99, 4, 40],
    ['20 W USB-C wall charger', 'Accessories', 'Chargely', 4.20, 12.99, 3, 25],
    ['Silicone phone case universal', 'Accessories', 'Chargely', 2.00, 7.99, 3, 30],
    ['Wireless earbuds Basic', 'Accessories', 'Tunewave', 9.00, 22.99, 2, 15],
    ['Screen cleaning spray', 'Accessories', 'PartsPro', 0.90, 4.99, 2, 25],
] as [$name, $category, $brand, $cost, $price, $weight, $stock]) {
    $add(['name' => $name, 'category' => $category, 'brand' => $brand, 'unit' => 'pc', 'cost' => $cost, 'price' => $price,
        'stock' => $stock, 'alert' => 5, 'weight' => $weight]);
}

// 15 services (labour). Repair jobs use these names and charges.
foreach ([
    ['Screen replacement labour', 25.00, 4], ['Battery replacement labour', 15.00, 4], ['Charging port repair labour', 18.00, 3],
    ['Camera repair labour', 20.00, 2], ['Speaker or microphone repair labour', 15.00, 2], ['Back glass replacement labour', 22.00, 2],
    ['Water damage treatment', 35.00, 2], ['Software reinstall and update', 20.00, 3], ['Data recovery', 45.00, 1],
    ['Virus and malware removal', 30.00, 2], ['Laptop keyboard replacement labour', 25.00, 1], ['Laptop fan cleaning and repaste', 28.00, 2],
    ['Laptop SSD upgrade and migration', 30.00, 1], ['Diagnostic fee', 10.00, 3], ['Express same-day service', 15.00, 2],
] as [$name, $price, $weight]) {
    $add(['name' => $name, 'category' => 'Repair services', 'brand' => null, 'unit' => 'pc', 'type' => 'service', 'cost' => 0, 'price' => $price, 'weight' => $weight]);
}

return $rows;
