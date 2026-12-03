<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../lib/business.php';
date_default_timezone_set('Asia/Shanghai');
function prompt_value(string $prompt, string $default = ''): string {
    echo $prompt . ($default !== '' ? " [$default]" : '') . ': ';
    $line = fgets(STDIN);
    if ($line === false) throw new RuntimeException('Interactive input is required.');
    $value = trim($line);
    return $value === '' ? $default : $value;
}
function initial_location(): array {
    return [
        'name'=>text_value(prompt_value('First real store name')),
        'address'=>text_value(prompt_value('Store address'),255,false),
        'grid_x'=>filter_var(prompt_value('Grid X','0'),FILTER_VALIDATE_INT),
        'grid_y'=>filter_var(prompt_value('Grid Y','0'),FILTER_VALIDATE_INT),
    ];
}
function install_schema(PDO $pdo): void {
    $sql=file_get_contents(__DIR__.'/../../sql/01_schema.sql');
    $sql=preg_replace('/^CREATE DATABASE[^;]+;\s*|^USE milk_tea_ms;\s*/m','',$sql);
    // No stored programs or semicolons inside SQL strings in this schema.
    $sql=preg_replace('/^[ \t]*--.*$/m','',$sql);
    foreach (explode(';',$sql) as $statement) if (trim($statement)!=='') $pdo->exec($statement);
}
function create_initial_store(array $location): int {
    if ($location['grid_x']===false || $location['grid_y']===false) throw new RuntimeException('Invalid grid coordinates.');
    $id=insert_id("INSERT INTO location(name,location_type,grid_x,grid_y,address) VALUES(?,'STORE',?,?,?)",
        [$location['name'],$location['grid_x'],$location['grid_y'],$location['address']]);
    return insert_id('INSERT INTO store(location_id) VALUES(?)',[$id]);
}
