<?php

/*
 * Pharmacy demo catalogue. Brands are fictional; product names are generic.
 * The generic name is kept in product details as
 * "Generic: <name> | Strength: <s> | Form: <f> | Rx: yes|no" so it can move to
 * the planned 6.5 generic-name field without re-keying.
 *
 * Row keys: code, name, category, brand, unit, purchase_unit, cost, price,
 * stock (base units, main branch), alert, weight (popularity 1-5), details,
 * flags (batch, warranty, low_stock, ...).
 */

$rows = [];
$n = 0;
$add = function (array $row) use (&$rows, &$n) {
    $n++;
    $rows[] = $row + ['code' => sprintf('PH%04d', $n)];
};
$details = fn (string $generic, string $strength, string $form, bool $rx) =>
    "Generic: {$generic} | Strength: {$strength} | Form: {$form} | Rx: ".($rx ? 'yes' : 'no');

// Tablets and capsules: sold by strip, bought by box of 10 strips.
$tablets = [
    // generic, strengths, form, rx, cost per strip for the first strength, category, brand, weight
    ['Paracetamol', ['500 mg', '650 mg'], 'Tablet', false, 0.35, 'Pain & fever', 'Medivale', 5],
    ['Ibuprofen', ['200 mg', '400 mg'], 'Tablet', false, 0.45, 'Pain & fever', 'Corvane Labs', 4],
    ['Diclofenac sodium', ['50 mg'], 'Tablet', true, 0.50, 'Pain & fever', 'Pharmaline', 3],
    ['Naproxen', ['250 mg', '500 mg'], 'Tablet', true, 0.70, 'Pain & fever', 'Asteris Health', 2],
    ['Aspirin', ['75 mg'], 'Tablet', false, 0.25, 'Heart & blood pressure', 'Medivale', 3],
    ['Amoxicillin', ['250 mg', '500 mg'], 'Capsule', true, 0.90, 'Antibiotics', 'Novacura', 4],
    ['Azithromycin', ['250 mg', '500 mg'], 'Tablet', true, 2.10, 'Antibiotics', 'Kelden Pharma', 3],
    ['Ciprofloxacin', ['500 mg'], 'Tablet', true, 1.20, 'Antibiotics', 'Pharmaline', 2],
    ['Doxycycline', ['100 mg'], 'Capsule', true, 1.00, 'Antibiotics', 'Novacura', 2],
    ['Metronidazole', ['400 mg'], 'Tablet', true, 0.60, 'Antibiotics', 'Corvane Labs', 2],
    ['Fluconazole', ['150 mg'], 'Capsule', true, 1.40, 'Antibiotics', 'Asteris Health', 1],
    ['Cetirizine', ['10 mg'], 'Tablet', false, 0.30, 'Allergy & cold', 'Medivale', 4],
    ['Loratadine', ['10 mg'], 'Tablet', false, 0.35, 'Allergy & cold', 'Pharmaline', 3],
    ['Levocetirizine', ['5 mg'], 'Tablet', false, 0.45, 'Allergy & cold', 'Kelden Pharma', 2],
    ['Montelukast', ['10 mg'], 'Tablet', true, 1.30, 'Allergy & cold', 'Asteris Health', 2],
    ['Omeprazole', ['20 mg', '40 mg'], 'Capsule', false, 0.55, 'Stomach & digestion', 'Novacura', 4],
    ['Pantoprazole', ['40 mg'], 'Tablet', true, 0.75, 'Stomach & digestion', 'Corvane Labs', 3],
    ['Esomeprazole', ['20 mg', '40 mg'], 'Tablet', true, 0.95, 'Stomach & digestion', 'Kelden Pharma', 2],
    ['Domperidone', ['10 mg'], 'Tablet', true, 0.40, 'Stomach & digestion', 'Pharmaline', 2],
    ['Ondansetron', ['4 mg'], 'Tablet', true, 0.85, 'Stomach & digestion', 'Asteris Health', 1],
    ['Loperamide', ['2 mg'], 'Capsule', false, 0.40, 'Stomach & digestion', 'Medivale', 2],
    ['Metformin', ['500 mg', '850 mg'], 'Tablet', true, 0.40, 'Diabetes', 'Novacura', 4],
    ['Gliclazide', ['80 mg'], 'Tablet', true, 0.60, 'Diabetes', 'Kelden Pharma', 2],
    ['Amlodipine', ['5 mg', '10 mg'], 'Tablet', true, 0.45, 'Heart & blood pressure', 'Corvane Labs', 4],
    ['Losartan', ['50 mg'], 'Tablet', true, 0.70, 'Heart & blood pressure', 'Pharmaline', 3],
    ['Bisoprolol', ['5 mg'], 'Tablet', true, 0.65, 'Heart & blood pressure', 'Asteris Health', 2],
    ['Hydrochlorothiazide', ['25 mg'], 'Tablet', true, 0.30, 'Heart & blood pressure', 'Medivale', 2],
    ['Atorvastatin', ['10 mg', '20 mg'], 'Tablet', true, 0.80, 'Heart & blood pressure', 'Novacura', 3],
    ['Clopidogrel', ['75 mg'], 'Tablet', true, 0.95, 'Heart & blood pressure', 'Kelden Pharma', 2],
    ['Levothyroxine', ['50 mcg', '100 mcg'], 'Tablet', true, 0.50, 'Hormones', 'Corvane Labs', 2],
    ['Prednisolone', ['5 mg'], 'Tablet', true, 0.35, 'Hormones', 'Pharmaline', 1],
    ['Salbutamol', ['4 mg'], 'Tablet', true, 0.30, 'Allergy & cold', 'Asteris Health', 1],
    ['Folic acid', ['5 mg'], 'Tablet', false, 0.20, 'Vitamins & supplements', 'Sunmeadow Nutrition', 3],
    ['Vitamin D3', ['1000 IU'], 'Tablet', false, 0.55, 'Vitamins & supplements', 'Sunmeadow Nutrition', 3],
    ['Calcium carbonate', ['500 mg'], 'Tablet', false, 0.45, 'Vitamins & supplements', 'Sunmeadow Nutrition', 2],
    ['Zinc sulphate', ['20 mg'], 'Tablet', false, 0.30, 'Vitamins & supplements', 'Medivale', 2],
    ['Ferrous fumarate with folic acid', ['200 mg'], 'Tablet', false, 0.35, 'Vitamins & supplements', 'Novacura', 2],
    ['Magnesium citrate', ['250 mg'], 'Tablet', false, 0.60, 'Vitamins & supplements', 'Sunmeadow Nutrition', 1],
    ['Multivitamin and minerals', ['Adult'], 'Tablet', false, 0.80, 'Vitamins & supplements', 'Sunmeadow Nutrition', 3],
];
foreach ($tablets as [$generic, $strengths, $form, $rx, $cost, $category, $brand, $weight]) {
    foreach ($strengths as $i => $strength) {
        $unitCost = round($cost * (1 + 0.45 * $i), 2);
        $add([
            'name' => "{$generic} {$strength} ".strtolower($form),
            'category' => $category, 'brand' => $brand,
            'unit' => 'strip', 'purchase_unit' => 'box10',
            'cost' => $unitCost, 'price' => round($unitCost * ($rx ? 1.32 : 1.45), 2),
            'stock' => 60 + 30 * $weight, 'alert' => 10 + 2 * $weight, 'weight' => $weight,
            'details' => $details($generic, $strength, $form, $rx),
            'flags' => ['batch' => true, 'rx' => $rx],
        ]);
    }
}

// Liquids, injections, first aid, devices, baby care: sold by piece.
$pieces = [
    // name, generic, strength, form, rx, cost, margin, category, brand, weight, extra flags
    ['Paracetamol syrup 120 ml', 'Paracetamol', '120 mg/5 ml', 'Syrup', false, 1.10, 1.5, 'Syrups & suspensions', 'Medivale', 4],
    ['Ibuprofen suspension 100 ml', 'Ibuprofen', '100 mg/5 ml', 'Suspension', false, 1.40, 1.5, 'Syrups & suspensions', 'Corvane Labs', 3],
    ['Amoxicillin suspension 100 ml', 'Amoxicillin', '250 mg/5 ml', 'Suspension', true, 1.80, 1.35, 'Syrups & suspensions', 'Novacura', 3],
    ['Cetirizine syrup 60 ml', 'Cetirizine', '5 mg/5 ml', 'Syrup', false, 1.00, 1.5, 'Syrups & suspensions', 'Pharmaline', 2],
    ['Dry cough syrup 100 ml', 'Dextromethorphan', '15 mg/5 ml', 'Syrup', false, 1.60, 1.55, 'Syrups & suspensions', 'Asteris Health', 4],
    ['Chesty cough syrup 100 ml', 'Ambroxol', '30 mg/5 ml', 'Syrup', false, 1.50, 1.55, 'Syrups & suspensions', 'Kelden Pharma', 3],
    ['Salbutamol syrup 100 ml', 'Salbutamol', '2 mg/5 ml', 'Syrup', true, 0.90, 1.4, 'Syrups & suspensions', 'Asteris Health', 1],
    ['Multivitamin syrup 200 ml', 'Multivitamin', 'Paediatric', 'Syrup', false, 2.20, 1.5, 'Syrups & suspensions', 'Sunmeadow Nutrition', 2],
    ['Iron syrup 150 ml', 'Ferrous sulphate', '200 mg/5 ml', 'Syrup', false, 1.70, 1.5, 'Syrups & suspensions', 'Novacura', 1],
    ['Antacid suspension 200 ml', 'Aluminium and magnesium hydroxide', '200 ml', 'Suspension', false, 1.30, 1.55, 'Stomach & digestion', 'Medivale', 3],
    ['Lactulose solution 200 ml', 'Lactulose', '3.35 g/5 ml', 'Solution', false, 2.40, 1.45, 'Stomach & digestion', 'Pharmaline', 1],
    ['Zinc syrup 100 ml', 'Zinc sulphate', '10 mg/5 ml', 'Syrup', false, 1.10, 1.5, 'Syrups & suspensions', 'Medivale', 1],
    ['Oral rehydration salts sachet', 'Oral rehydration salts', '20.5 g', 'Sachet', false, 0.15, 1.8, 'Stomach & digestion', 'Medivale', 4],
    ['Ceftriaxone 1 g injection vial', 'Ceftriaxone', '1 g', 'Injection', true, 1.90, 1.3, 'Injections', 'Kelden Pharma', 2],
    ['Insulin regular 10 ml vial', 'Human insulin', '100 IU/ml', 'Injection', true, 9.50, 1.2, 'Injections', 'Novacura', 2],
    ['Vitamin B12 1 ml ampoule', 'Cyanocobalamin', '1000 mcg', 'Injection', true, 0.70, 1.5, 'Injections', 'Sunmeadow Nutrition', 1],
    ['Diclofenac 3 ml ampoule', 'Diclofenac sodium', '75 mg', 'Injection', true, 0.45, 1.6, 'Injections', 'Pharmaline', 1],
    ['Ondansetron 2 ml ampoule', 'Ondansetron', '4 mg', 'Injection', true, 0.80, 1.5, 'Injections', 'Asteris Health', 1],
    ['Dexamethasone 1 ml ampoule', 'Dexamethasone', '4 mg', 'Injection', true, 0.50, 1.6, 'Injections', 'Corvane Labs', 1],
    ['Lidocaine 2% 20 ml vial', 'Lidocaine', '2%', 'Injection', true, 1.20, 1.5, 'Injections', 'Kelden Pharma', 1],
    ['Water for injection 10 ml', 'Sterile water', '10 ml', 'Injection', false, 0.20, 1.8, 'Injections', 'Medivale', 1],
    ['Sodium chloride 0.9% 500 ml bag', 'Sodium chloride', '0.9%', 'Infusion', true, 1.10, 1.5, 'Injections', 'Novacura', 1],
    ['Lubricating eye drops 10 ml', 'Carmellose sodium', '0.5%', 'Eye drops', false, 2.10, 1.5, 'Eye, ear & nose', 'Asteris Health', 2],
    ['Saline nasal spray 20 ml', 'Sodium chloride', '0.9%', 'Nasal spray', false, 1.80, 1.55, 'Eye, ear & nose', 'Pharmaline', 2],
    ['Hydrocortisone 1% cream 15 g', 'Hydrocortisone', '1%', 'Cream', false, 1.60, 1.55, 'Skin care', 'Corvane Labs', 2],
    ['Antifungal cream 20 g', 'Clotrimazole', '1%', 'Cream', false, 1.50, 1.55, 'Skin care', 'Kelden Pharma', 2],
    ['Antibiotic ointment 15 g', 'Fusidic acid', '2%', 'Ointment', true, 2.30, 1.45, 'Skin care', 'Novacura', 2],
    ['Throat lozenges pack of 16', 'Amylmetacresol', '0.6 mg', 'Lozenge', false, 1.20, 1.6, 'Allergy & cold', 'Medivale', 3],
    ['Menthol chest rub 50 g', 'Menthol and eucalyptus', '50 g', 'Ointment', false, 1.70, 1.55, 'Allergy & cold', 'Asteris Health', 2],
    ['Omega-3 fish oil capsules 60', 'Omega-3 fatty acids', '1000 mg', 'Capsule', false, 4.20, 1.5, 'Vitamins & supplements', 'Sunmeadow Nutrition', 2],
    ['Vitamin C 1000 mg effervescent 20', 'Ascorbic acid', '1000 mg', 'Effervescent tablet', false, 2.10, 1.55, 'Vitamins & supplements', 'Sunmeadow Nutrition', 3],
];
foreach ($pieces as [$name, $generic, $strength, $form, $rx, $cost, $margin, $category, $brand, $weight]) {
    $add([
        'name' => $name, 'category' => $category, 'brand' => $brand, 'unit' => 'pc',
        'cost' => $cost, 'price' => round($cost * $margin, 2),
        'stock' => 30 + 20 * $weight, 'alert' => 6 + 2 * $weight, 'weight' => $weight,
        'details' => $details($generic, $strength, $form, $rx),
        'flags' => ['batch' => true, 'rx' => $rx],
    ]);
}

// Non-medicine retail: first aid, devices, personal and baby care (no batches).
$retail = [
    // name, category, brand, cost, margin, weight, flags
    ['Adhesive bandages assorted 40', 'First aid', 'Brightcare', 1.10, 1.7, 3, []],
    ['Sterile gauze pads 10 x 10 cm pack of 10', 'First aid', 'Brightcare', 0.90, 1.7, 2, []],
    ['Cotton wool roll 100 g', 'First aid', 'Brightcare', 0.80, 1.7, 2, []],
    ['Antiseptic solution 500 ml', 'First aid', 'Medivale', 2.40, 1.55, 2, []],
    ['Hand sanitiser gel 250 ml', 'First aid', 'Brightcare', 1.30, 1.7, 3, []],
    ['Elastic crepe bandage 7.5 cm', 'First aid', 'Brightcare', 0.95, 1.7, 1, []],
    ['Disposable face masks pack of 50', 'First aid', 'Brightcare', 2.50, 1.6, 2, []],
    ['Nitrile examination gloves box of 100', 'First aid', 'Brightcare', 4.80, 1.45, 1, []],
    ['Digital thermometer', 'Medical devices', 'Vitalis Devices', 3.20, 1.9, 2, ['warranty' => [12, 'months']]],
    ['Upper-arm blood pressure monitor', 'Medical devices', 'Vitalis Devices', 21.00, 1.55, 1, ['warranty' => [24, 'months']]],
    ['Blood glucose meter kit', 'Medical devices', 'Vitalis Devices', 12.50, 1.6, 1, ['warranty' => [24, 'months']]],
    ['Blood glucose test strips 50', 'Medical devices', 'Vitalis Devices', 9.00, 1.4, 2, []],
    ['Lancets pack of 100', 'Medical devices', 'Vitalis Devices', 2.40, 1.6, 1, []],
    ['Fingertip pulse oximeter', 'Medical devices', 'Vitalis Devices', 9.50, 1.7, 1, ['warranty' => [12, 'months'], 'low_stock' => true]],
    ['Pregnancy test kit', 'Medical devices', 'Vitalis Devices', 0.90, 2.0, 2, []],
    ['Hot water bottle 2 L', 'Medical devices', 'Brightcare', 2.80, 1.7, 1, []],
    ['Sunscreen lotion SPF 50 100 ml', 'Skin care', 'Sunmeadow Nutrition', 4.10, 1.6, 2, []],
    ['Petroleum jelly 100 g', 'Skin care', 'Brightcare', 1.00, 1.7, 2, []],
    ['Sensitive toothpaste 75 ml', 'Personal care', 'Brightcare', 1.60, 1.6, 3, []],
    ['Antibacterial mouthwash 500 ml', 'Personal care', 'Brightcare', 2.30, 1.6, 2, []],
    ['Baby diapers size 1 pack of 44', 'Baby care', 'Littlenest', 6.40, 1.35, 2, []],
    ['Baby diapers size 2 pack of 40', 'Baby care', 'Littlenest', 6.40, 1.35, 2, []],
    ['Baby diapers size 3 pack of 36', 'Baby care', 'Littlenest', 6.60, 1.35, 3, []],
    ['Baby diapers size 4 pack of 32', 'Baby care', 'Littlenest', 6.60, 1.35, 3, []],
    ['Baby diapers size 5 pack of 28', 'Baby care', 'Littlenest', 6.80, 1.35, 2, ['low_stock' => true]],
    ['Baby wipes fragrance-free 80', 'Baby care', 'Littlenest', 1.40, 1.6, 4, []],
    ['Baby lotion 200 ml', 'Baby care', 'Littlenest', 2.20, 1.6, 2, []],
    ['Baby shampoo tear-free 200 ml', 'Baby care', 'Littlenest', 2.10, 1.6, 2, []],
    ['Diaper rash cream 60 g', 'Baby care', 'Littlenest', 2.40, 1.6, 2, []],
    ['Infant formula stage 1 400 g', 'Baby care', 'Littlenest', 7.90, 1.25, 2, ['batch' => true]],
    ['Follow-on formula stage 2 400 g', 'Baby care', 'Littlenest', 7.90, 1.25, 2, ['batch' => true]],
    ['Feeding bottle 250 ml', 'Baby care', 'Littlenest', 2.60, 1.7, 1, []],
    ['Silicone soother 0-6 months', 'Baby care', 'Littlenest', 1.30, 1.8, 1, []],
    ['Teething gel 10 g', 'Baby care', 'Littlenest', 1.90, 1.6, 1, ['batch' => true]],
    ['Baby massage oil 100 ml', 'Baby care', 'Littlenest', 2.00, 1.6, 1, []],
];
foreach ($retail as [$name, $category, $brand, $cost, $margin, $weight, $flags]) {
    $lowStock = !empty($flags['low_stock']);
    $add([
        'name' => $name, 'category' => $category, 'brand' => $brand, 'unit' => 'pc',
        'cost' => $cost, 'price' => round($cost * $margin, 2),
        'stock' => $lowStock ? 8 : 25 + 15 * $weight, 'alert' => 5 + $weight, 'weight' => $weight,
        'flags' => $flags,
    ]);
}

// More over-the-counter medicines sold by pack (batch tracked).
$otcPacks = [
    // name, generic, strength, form, cost, category, brand, weight
    ['Cold and flu relief capsules 16', 'Paracetamol with phenylephrine', '500/6.1 mg', 'Capsule', 1.60, 'Allergy & cold', 'Medivale', 4],
    ['Night-time cold relief syrup 160 ml', 'Paracetamol with diphenhydramine', '160 ml', 'Syrup', 2.40, 'Allergy & cold', 'Asteris Health', 2],
    ['Nasal decongestant spray 15 ml', 'Xylometazoline', '0.1%', 'Nasal spray', 1.70, 'Eye, ear & nose', 'Pharmaline', 2],
    ['Allergy eye drops 10 ml', 'Ketotifen', '0.025%', 'Eye drops', 2.60, 'Eye, ear & nose', 'Kelden Pharma', 1],
    ['Ear wax drops 10 ml', 'Sodium bicarbonate', '5%', 'Ear drops', 1.40, 'Eye, ear & nose', 'Medivale', 1],
    ['Heartburn chewable tablets 24', 'Calcium carbonate', '500 mg', 'Chewable tablet', 1.30, 'Stomach & digestion', 'Corvane Labs', 3],
    ['Anti-gas drops 30 ml', 'Simethicone', '40 mg/ml', 'Drops', 1.90, 'Stomach & digestion', 'Littlenest', 2],
    ['Fibre supplement powder 200 g', 'Ispaghula husk', '3.5 g/sachet', 'Powder', 3.10, 'Stomach & digestion', 'Sunmeadow Nutrition', 1],
    ['Probiotic capsules 30', 'Lactobacillus blend', '10 billion CFU', 'Capsule', 4.60, 'Stomach & digestion', 'Sunmeadow Nutrition', 2],
    ['Muscle pain gel 50 g', 'Diclofenac diethylamine', '1.16%', 'Gel', 2.20, 'Pain & fever', 'Corvane Labs', 3],
    ['Migraine relief tablets 12', 'Paracetamol, aspirin and caffeine', '250/250/65 mg', 'Tablet', 1.80, 'Pain & fever', 'Asteris Health', 2],
    ['Period pain relief tablets 16', 'Mefenamic acid', '250 mg', 'Tablet', 1.50, "Women's health", 'Pharmaline', 2],
    ['Prenatal multivitamin tablets 30', 'Prenatal multivitamin', 'Daily', 'Tablet', 4.20, "Women's health", 'Sunmeadow Nutrition', 2],
    ['Cranberry capsules 30', 'Cranberry extract', '400 mg', 'Capsule', 3.80, "Women's health", 'Sunmeadow Nutrition', 1],
    ['Thrush treatment cream 20 g', 'Clotrimazole', '2%', 'Cream', 2.30, "Women's health", 'Kelden Pharma', 1],
    ['Cold sore cream 2 g', 'Aciclovir', '5%', 'Cream', 2.10, 'Skin care', 'Pharmaline', 2],
    ['Calamine lotion 100 ml', 'Calamine', '15%', 'Lotion', 1.20, 'Skin care', 'Medivale', 1],
    ['Emollient cream 100 g', 'Liquid paraffin and white soft paraffin', '100 g', 'Cream', 2.60, 'Skin care', 'Brightcare', 2],
    ['Antiseptic cream 30 g', 'Cetrimide', '0.5%', 'Cream', 1.40, 'First aid', 'Medivale', 2],
    ['Burn gel 50 g', 'Lidocaine with aloe', '1%', 'Gel', 2.40, 'First aid', 'Brightcare', 1],
    ['Insect bite cream 20 g', 'Crotamiton', '10%', 'Cream', 1.70, 'Skin care', 'Kelden Pharma', 1],
    ['Head lice treatment lotion 100 ml', 'Dimeticone', '4%', 'Lotion', 4.40, 'Skin care', 'Asteris Health', 1],
    ['Mouth ulcer gel 10 g', 'Choline salicylate', '8.7%', 'Gel', 1.60, 'Personal care', 'Pharmaline', 1],
    ['Nicotine gum 2 mg pack of 30', 'Nicotine', '2 mg', 'Chewing gum', 5.20, 'Personal care', 'Corvane Labs', 1],
    ['Travel sickness tablets 12', 'Cinnarizine', '15 mg', 'Tablet', 1.40, 'Stomach & digestion', 'Medivale', 1],
    ['Sleep aid tablets 20', 'Diphenhydramine', '50 mg', 'Tablet', 2.20, 'Allergy & cold', 'Asteris Health', 1],
    ['Glucosamine tablets 60', 'Glucosamine sulphate', '1500 mg', 'Tablet', 5.80, 'Vitamins & supplements', 'Sunmeadow Nutrition', 1],
    ['Vitamin B complex tablets 60', 'Vitamin B complex', 'Daily', 'Tablet', 2.90, 'Vitamins & supplements', 'Sunmeadow Nutrition', 2],
    ["Children's chewable vitamins 60", 'Multivitamin', 'Paediatric', 'Chewable tablet', 3.40, 'Vitamins & supplements', 'Littlenest', 2],
    ['Electrolyte effervescent tablets 20', 'Electrolytes', '20 tablets', 'Effervescent tablet', 2.70, 'Vitamins & supplements', 'Sunmeadow Nutrition', 1],
];
foreach ($otcPacks as [$name, $generic, $strength, $form, $cost, $category, $brand, $weight]) {
    $add([
        'name' => $name, 'category' => $category, 'brand' => $brand, 'unit' => 'pc',
        'cost' => $cost, 'price' => round($cost * 1.55, 2),
        'stock' => 20 + 15 * $weight, 'alert' => 5 + $weight, 'weight' => $weight,
        'details' => $details($generic, $strength, $form, false),
        'flags' => ['batch' => true, 'rx' => false],
    ]);
}

// Services sold at the counter.
foreach ([
    ['Blood pressure check', 1.50],
    ['Blood glucose test', 2.00],
    ['Prescription home delivery', 1.00],
] as [$name, $price]) {
    $add([
        'name' => $name, 'category' => 'Pharmacy services', 'brand' => null, 'unit' => 'pc',
        'type' => 'service', 'cost' => 0, 'price' => $price, 'weight' => 2,
    ]);
}

return $rows;
