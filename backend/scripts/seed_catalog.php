<?php
declare(strict_types=1);

/**
 * 初始化品类主数据：原料 / 饮品 / 配方（幂等，可重复执行）。
 * 配方为饮品级粒度（一杯 = N 行 recipe）。
 * 用法：php backend/scripts/seed_catalog.php
 */

require_once __DIR__ . '/../config/database.php';

$pdo = db();

// 原料：名称 => 单位
$ingredients = [
    '红茶'     => 'g',
    '茉莉绿茶' => 'g',
    '牛奶'     => 'ml',
    '珍珠'     => 'g',
    '椰果'     => 'g',
    '咖啡豆'   => 'g',
    '糖浆'     => 'ml',
    '冰块'     => 'g',
];

// 饮品：名称 => [分类, 售价]
$products = [
    '招牌珍珠奶茶' => ['奶茶', '15.00'],
    '茉莉奶绿'     => ['奶茶', '14.00'],
    '冰美式'       => ['咖啡', '12.00'],
    '芝士椰椰'     => ['果茶', '18.00'],
];

// 配方：饮品 => [原料 => 单杯用量]
$recipes = [
    '招牌珍珠奶茶' => ['红茶' => 200, '牛奶' => 150, '珍珠' => 80, '糖浆' => 20, '冰块' => 100],
    '茉莉奶绿'     => ['茉莉绿茶' => 200, '牛奶' => 150, '糖浆' => 20, '冰块' => 100],
    '冰美式'       => ['咖啡豆' => 18, '糖浆' => 10, '冰块' => 120],
    '芝士椰椰'     => ['茉莉绿茶' => 200, '椰果' => 60, '糖浆' => 25, '冰块' => 100],
];

// 写入原料
$insIng = $pdo->prepare(
    'INSERT INTO ingredient (name, unit) VALUES (:name, :unit)
     ON DUPLICATE KEY UPDATE unit = VALUES(unit)'
);
foreach ($ingredients as $name => $unit) {
    $insIng->execute([':name' => $name, ':unit' => $unit]);
}

// 写入饮品
$insProd = $pdo->prepare(
    'INSERT INTO product (name, category, price) VALUES (:name, :category, :price)
     ON DUPLICATE KEY UPDATE category = VALUES(category), price = VALUES(price)'
);
foreach ($products as $name => $meta) {
    $insProd->execute([':name' => $name, ':category' => $meta[0], ':price' => $meta[1]]);
}

// 建立 名称 => id 映射，供配方引用
$ingId = [];
foreach ($pdo->query('SELECT ingredient_id, name FROM ingredient') as $row) {
    $ingId[$row['name']] = (int)$row['ingredient_id'];
}
$prodId = [];
foreach ($pdo->query('SELECT product_id, name FROM product') as $row) {
    $prodId[$row['name']] = (int)$row['product_id'];
}

// 写入配方（BOM）
$insRecipe = $pdo->prepare(
    'INSERT INTO recipe (product_id, ingredient_id, qty_per_cup)
     VALUES (:product_id, :ingredient_id, :qty)
     ON DUPLICATE KEY UPDATE qty_per_cup = VALUES(qty_per_cup)'
);
$recipeRows = 0;
foreach ($recipes as $prodName => $items) {
    foreach ($items as $ingName => $qty) {
        $insRecipe->execute([
            ':product_id'    => $prodId[$prodName],
            ':ingredient_id' => $ingId[$ingName],
            ':qty'           => $qty,
        ]);
        $recipeRows++;
    }
}

echo 'Seeded catalog: ' . count($ingredients) . ' ingredients, '
    . count($products) . ' products, ' . $recipeRows . " recipe rows\n";
