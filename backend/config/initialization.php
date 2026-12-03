<?php
declare(strict_types=1);
// Store working-stock capacity estimates; amounts use ingredient.unit, not kg/L.
// The menu Markdown remains the only source for products, descriptions and recipes.
return [
    'reserve_percent' => 80,
    'reorder_percent' => 25,
    'stock_percent' => 40,
    'store_capacity' => [
        'Black Tea Base' => ['unit'=>'ml', 'capacity'=>'20000'],
        'Jasmine Green Tea Base' => ['unit'=>'ml', 'capacity'=>'30000'],
        'Creamer Powder' => ['unit'=>'g', 'capacity'=>'10000'],
        'Sugar Syrup' => ['unit'=>'ml', 'capacity'=>'10000'],
        'Cooked Tapioca Pearls' => ['unit'=>'g', 'capacity'=>'5000'],
        'Prepared Pudding' => ['unit'=>'g', 'capacity'=>'3000'],
        'Grass Jelly' => ['unit'=>'g', 'capacity'=>'3000'],
        'Taro Flavor Powder' => ['unit'=>'g', 'capacity'=>'2000'],
        'Lemon Juice' => ['unit'=>'ml', 'capacity'=>'5000'],
        'Passion Fruit Pulp' => ['unit'=>'g', 'capacity'=>'5000'],
        'Mango Puree' => ['unit'=>'g', 'capacity'=>'5000'],
        'Orange Juice' => ['unit'=>'ml', 'capacity'=>'10000'],
        'Coconut Jelly' => ['unit'=>'g', 'capacity'=>'3000'],
        'Ice' => ['unit'=>'g', 'capacity'=>'30000'],
        'Oolong Tea Base' => ['unit'=>'ml', 'capacity'=>'10000'],
        'Strawberry Puree' => ['unit'=>'g', 'capacity'=>'5000'],
        'Peach Puree' => ['unit'=>'g', 'capacity'=>'5000'],
        'Whole Milk' => ['unit'=>'ml', 'capacity'=>'30000'],
        'Espresso Base' => ['unit'=>'ml', 'capacity'=>'3000'],
        'Drinking Water' => ['unit'=>'ml', 'capacity'=>'40000'],
        'Vanilla Ice Cream' => ['unit'=>'g', 'capacity'=>'15000'],
        'Chocolate Sauce' => ['unit'=>'g', 'capacity'=>'3000'],
        'Caramel Sauce' => ['unit'=>'g', 'capacity'=>'3000'],
        'Matcha Powder' => ['unit'=>'g', 'capacity'=>'1000'],
        'Coconut Milk' => ['unit'=>'ml', 'capacity'=>'10000'],
    ],
];
