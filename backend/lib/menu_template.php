<?php
declare(strict_types=1);
require_once __DIR__ . '/business.php';

/** Read the maintained Markdown tables, rather than a second copy of the menu. */
function read_menu_template(string $path): array {
    $resolved = realpath($path);
    if ($resolved === false || !is_file($resolved)) throw new RuntimeException("Cannot find menu template: $path");
    $text = @file_get_contents($resolved);
    if ($text === false) throw new RuntimeException("Cannot read menu template: $path");
    if (!mb_check_encoding($text, 'UTF-8')) throw new RuntimeException('The menu template must be UTF-8.');
    $categories = []; $ingredients = []; $drinks = []; $recipes = [];
    $section = 0; $categoryCode = null;
    foreach (preg_split('/\R/u', $text) as $index => $line) {
        $line = trim($line);
        $fail = static function(string $message) use ($path, $index): never {
            throw new RuntimeException(basename($path) . ':' . ($index + 1) . ': ' . $message);
        };
        if (preg_match('/^## (\d+)\./', $line, $m)) { $section = (int)$m[1]; $categoryCode = null; }
        if ($section === 3 && preg_match('/^### 3\.(\d+) .*? \/ (.+?)(?:（|\()/u', $line, $m)) {
            $categoryCode = sprintf('C%02d', (int)$m[1]);
            if (!isset($categories[$categoryCode]) || trim($m[2]) !== $categories[$categoryCode]['name']) $fail('Product heading does not match the category table.');
        }
        if (!str_starts_with($line, '|')) continue;
        $cells = array_map('trim', explode('|', trim($line, '|')));
        $code = $cells[0];
        if ($section === 2 && preg_match('/^C\d{2}$/D', $code)) {
            if (count($cells) !== 6 || isset($categories[$code]) || !ctype_digit($cells[3]) || !ctype_digit($cells[4])) $fail('Invalid or duplicate category row.');
            $categories[$code] = ['code'=>$code, 'zh'=>$cells[1], 'name'=>text_value($cells[2]), 'product_count'=>(int)$cells[3], 'recipe_count'=>(int)$cells[4]];
        } elseif ($section === 3 && preg_match('/^[A-Z]\d{2}$/D', $code)) {
            if (count($cells) !== 5 || isset($drinks[$code]) || $categoryCode === null) $fail('Invalid, duplicate or unclassified product.');
            $drinks[$code] = ['code'=>$code, 'zh'=>$cells[1], 'name'=>text_value($cells[2]), 'category'=>$categoryCode,
                'price'=>decimal_value(fixed_units($cells[3], 2, true), 2), 'description'=>text_value($cells[4], 500)];
        } elseif ($section === 4 && preg_match('/^I\d{2}$/D', $code)) {
            if (count($cells) !== 5 || isset($ingredients[$code]) || !in_array($cells[3], ['ml','g'], true)) $fail('Invalid or duplicate ingredient.');
            $ingredients[$code] = ['code'=>$code, 'zh'=>$cells[1], 'name'=>text_value($cells[2]), 'unit'=>$cells[3]];
        } elseif ($section === 5 && preg_match('/^([A-Z]\d{2}) (.+)$/u', $code, $m)) {
            $code = $m[1];
            if (count($cells) !== 3 || !isset($drinks[$code]) || $drinks[$code]['zh'] !== $m[2] || isset($recipes[$code])) $fail('Recipe must identify one existing product exactly once.');
            $parts = preg_split('/[；;]/u', $cells[1]); $recipe = [];
            foreach ($parts as $part) {
                if (!preg_match('/^(I\d{2}) (.+?) ([0-9]+(?:\.[0-9]{1,3})?) (ml|g)$/uD', trim($part), $item)) $fail('Invalid recipe amount or unit.');
                [$all, $ingredientCode, $zh, $amount, $unit] = $item;
                if (!isset($ingredients[$ingredientCode]) || isset($recipe[$ingredientCode]) ||
                    $ingredients[$ingredientCode]['zh'] !== $zh || $ingredients[$ingredientCode]['unit'] !== $unit) $fail('Recipe has an unknown, duplicate or mismatched ingredient.');
                $recipe[$ingredientCode] = decimal_value(fixed_units($amount, 3, true));
            }
            if (!ctype_digit($cells[2]) || count($recipe) !== (int)$cells[2]) $fail('Recipe row count does not match its ingredients.');
            $recipes[$code] = $recipe;
        }
    }
    if (!$categories || !$ingredients || !$drinks) throw new RuntimeException('Missing menu tables in sections 2–5.');
    foreach (['category'=>$categories, 'ingredient'=>$ingredients, 'drink'=>$drinks] as $kind=>$records) {
        $names = array_map(static fn($r)=>mb_strtolower($r['name']), $records);
        if (count(array_unique($names)) !== count($names)) throw new RuntimeException("Duplicate $kind names in the menu template.");
    }
    $used = [];
    foreach ($drinks as $code=>&$drink) {
        if (empty($recipes[$code])) throw new RuntimeException("Missing recipe for $code.");
        $drink['recipe'] = $recipes[$code];
        foreach ($recipes[$code] as $ingredientCode=>$amount) $used[$ingredientCode] = true;
    }
    unset($drink);
    if (count($used) !== count($ingredients)) throw new RuntimeException('Every declared ingredient must be used by a recipe.');
    foreach ($categories as $code=>$category) {
        $members = array_filter($drinks, static fn($d)=>$d['category'] === $code);
        $recipeCount = array_sum(array_map(static fn($d)=>count($d['recipe']), $members));
        if (count($members) !== $category['product_count'] || $recipeCount !== $category['recipe_count']) throw new RuntimeException("Declared counts for $code do not match the product/recipe tables.");
    }
    return ['path'=>$resolved, 'sha256'=>hash('sha256', $text), 'categories'=>$categories, 'ingredients'=>$ingredients, 'drinks'=>$drinks,
        'counts'=>['categories'=>count($categories), 'ingredients'=>count($ingredients), 'drinks'=>count($drinks), 'recipes'=>array_sum(array_map('count', $recipes))]];
}
