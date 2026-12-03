<?php
declare(strict_types=1);

/**
 * 为每家门店 × 每种原料初始化库存行。
 * 幂等策略：INSERT IGNORE —— 已存在的库存行会被跳过，不覆盖真实库存，
 *          因此重复执行安全。
 * 用法：php backend/scripts/seed_inventory.php
 */

require_once __DIR__ . '/../config/database.php';

$pdo = db();

$storeIds = $pdo->query('SELECT store_id FROM store ORDER BY store_id')->fetchAll();
$ingRows  = $pdo->query('SELECT ingredient_id, name FROM ingredient')->fetchAll();

// 库存基准值：on_hand / reserve_level / reorder_point
$base = ['on_hand' => 5000, 'reserve_level' => 500, 'reorder_point' => 1000];

$stmt = $pdo->prepare(
    'INSERT IGNORE INTO store_ingredient
       (store_id, ingredient_id, on_hand, reserve_level, reorder_point, in_transit)
     VALUES (:store_id, :ingredient_id, :on_hand, :reserve_level, :reorder_point, 0)'
);

$count = 0;
foreach ($storeIds as $i => $s) {
    foreach ($ingRows as $ing) {
        $row = $base;
        // 在门店1制造“珍珠几乎见底”的场景：单杯配方需 80g，此处仅 50g，
        // 用于后续测试“任一原料不足则整单失败”与调拨下限（50-20=30）。
        if ($ing['name'] === '珍珠' && $i === 0) {
            $row = ['on_hand' => 50, 'reserve_level' => 20, 'reorder_point' => 200];
        }
        $stmt->execute([
            ':store_id'      => $s['store_id'],
            ':ingredient_id' => $ing['ingredient_id'],
            ':on_hand'       => $row['on_hand'],
            ':reserve_level' => $row['reserve_level'],
            ':reorder_point' => $row['reorder_point'],
        ]);
        $count++;
    }
}

echo "Seeded inventory: {$count} store-ingredient rows\n";
