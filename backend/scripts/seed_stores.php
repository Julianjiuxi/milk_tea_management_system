<?php
declare(strict_types=1);

/**
 * 初始化门店（幂等，可重复执行）。
 * 用法：php backend/scripts/seed_stores.php
 */

require_once __DIR__ . '/../config/database.php';

// 名称 => [地址, 电话, 营业状态]
$stores = [
    '中山路旗舰店' => ['中山路88号',  '0756-8888888', 'open'],
    '大学城店'     => ['大学路100号', '0756-6666666', 'open'],
    '高新园区店'   => ['创新大道1号', '0756-5555555', 'closed'],
];

$stmt = db()->prepare(
    'INSERT INTO store (name, address, phone, status)
     VALUES (:name, :address, :phone, :status)
     ON DUPLICATE KEY UPDATE
       address = VALUES(address),
       phone   = VALUES(phone),
       status  = VALUES(status)'
);

foreach ($stores as $name => $meta) {
    $stmt->execute([
        ':name'    => $name,
        ':address' => $meta[0],
        ':phone'   => $meta[1],
        ':status'  => $meta[2],
    ]);
}

echo 'Seeded stores: ' . count($stores) . "\n";
