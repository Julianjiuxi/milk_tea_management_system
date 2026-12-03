<?php
declare(strict_types=1);
require_once __DIR__ . '/business.php';

/** The Markdown name pools and prefix list are the only source of customer identities. */
function read_user_template(string $path): array {
    $resolved = realpath($path);
    if ($resolved === false || !is_file($resolved)) throw new RuntimeException("Cannot find user template: $path");
    $text = @file_get_contents($resolved);
    if ($text === false || strlen($text) > 1048576 || !mb_check_encoding($text, 'UTF-8')) throw new RuntimeException('The user template must be UTF-8 and at most 1 MB.');
    $pools = ['first_names'=>[], 'surnames'=>[]]; $declared = []; $prefixes = []; $section = null;
    foreach (preg_split('/\R/u', $text) as $index=>$line) {
        $line = trim($line);
        $fail = static function(string $message) use ($path, $index): never {
            throw new RuntimeException(basename($path) . ':' . ($index + 1) . ': ' . $message);
        };
        if (str_starts_with($line, '## ')) {
            $section = null;
            if (preg_match('/^## (英文名|中文姓氏)（([0-9]+) 个）$/uD', $line, $m)) {
                $section = $m[1] === '英文名' ? 'first_names' : 'surnames';
                if (isset($declared[$section])) $fail('Duplicate name-pool section.');
                $declared[$section] = (int)$m[2];
            } elseif ($line === '## 电话号码') $section = 'phones';
        }
        if (isset($pools[$section ?? '']) && str_starts_with($line, '|')) {
            $cells = array_map('trim', explode('|', trim($line, '|')));
            if (in_array($cells[0], ['英文名','中文姓氏'], true) || preg_match('/^:?-+:?$/D', $cells[0])) continue;
            foreach ($cells as $name) {
                if (!preg_match("/^[A-Za-z]+(?:[-'][A-Za-z]+)*$/D", $name) || strlen($name) > 49) $fail('Names must be Roman letters, optionally separated by a hyphen or apostrophe, at most 49 characters.');
                if (in_array(strtolower($name), array_map('strtolower', $pools[$section]), true)) $fail('Duplicate name in one pool.');
                $pools[$section][] = $name;
            }
        } elseif ($section === 'phones' && str_contains($line, '**合法前缀')) {
            if ($prefixes || !preg_match('/共 ([0-9]+) 个/u', $line, $m)) $fail('Declare exactly one phone prefix list with its count.');
            preg_match_all('/`([^`]+)`/', $line, $matches);
            $prefixes = $matches[1];
            if (count($prefixes) !== (int)$m[1] || count(array_unique($prefixes)) !== count($prefixes)) $fail('Invalid prefix count or repeated prefix.');
            foreach ($prefixes as $prefix) if (!preg_match('/^1[3-9][0-9]$/D', $prefix)) $fail('Each phone prefix must contain three digits beginning with 13 through 19.');
        }
    }
    foreach ($pools as $key=>$names) if (!$names || count($names) !== ($declared[$key] ?? 0)) throw new RuntimeException("Missing or inconsistent $key table in user template.");
    if (!$prefixes) throw new RuntimeException('Missing phone prefixes in user template.');
    if (count($pools['first_names']) * count($pools['surnames']) > 100000) throw new RuntimeException('Use at most 100,000 distinct name combinations.');
    return ['path'=>$resolved, 'sha256'=>hash('sha256', $text), 'prefixes'=>$prefixes] + $pools;
}

function customer_integer_option($value, string $label, int $min, int $max): int {
    if ((!is_int($value) && !is_string($value)) || !preg_match('/^(0|[1-9][0-9]*)$/D', (string)$value) || strlen((string)$value)>10 || (int)$value<$min || (int)$value>$max) {
        throw new RuntimeException("$label must be an integer between $min and $max.");
    }
    return (int)$value;
}

function prepare_customer_generation(array $options): array {
    $template = read_user_template($options['user_file'] ?? __DIR__ . '/../../docs/user-template.md');
    $count = customer_integer_option($options['customer_count'] ?? 10000, 'customer_count', 1, 1000000);
    $start = customer_integer_option($options['phone_start'] ?? 0, 'phone_start', 0, 99999999);
    $batchSize = customer_integer_option($options['batch_size'] ?? 1000, 'batch_size', 1, 5000);
    $seed = $options['customer_seed'] ?? '42';
    if ((!is_string($seed) && !is_int($seed)) || (string)$seed==='' || strlen((string)$seed)>128) throw new RuntimeException('customer_seed must be a nonempty string of at most 128 bytes.');
    if ($start + intdiv($count-1, count($template['prefixes'])) > 99999999) throw new RuntimeException('The requested customers exceed the eight-digit phone sequence range.');
    // A stable permutation covers every name combination before starting the next cycle.
    // It does not depend on count, batch size, PHP's global RNG or database-generated IDs.
    $names = [];
    foreach ($template['first_names'] as $first) foreach ($template['surnames'] as $last) {
        $name = $first . ' ' . $last;
        $names[] = ['name'=>$name, 'rank'=>hash('sha256', (string)$seed . "\0" . $name)];
    }
    usort($names, static fn($a,$b)=>strcmp($a['rank'],$b['rank']) ?: strcmp($a['name'],$b['name']));
    return ['template'=>$template, 'count'=>$count, 'phone_start'=>$start, 'batch_size'=>$batchSize,
        'seed'=>(string)$seed, 'names'=>array_column($names,'name')];
}

/** Zero-based logical identity, stable when growing an existing generation range. */
function generated_customer_at(array $prepared, int $index): array {
    $prefixes = $prepared['template']['prefixes']; $prefixCount = count($prefixes);
    return ['name'=>$prepared['names'][$index % count($prepared['names'])],
        'phone'=>$prefixes[$index % $prefixCount] . str_pad((string)($prepared['phone_start'] + intdiv($index, $prefixCount)), 8, '0', STR_PAD_LEFT)];
}

/** Append missing phones only; never rewrite an existing account or commit independently. */
function initialize_customers_module(array $prepared, string $time, bool $dryRun): array {
    if (!db()->inTransaction()) throw new LogicException('Customer generation requires the initialization transaction.');
    $template = $prepared['template'];
    $before = (int)row('SELECT COUNT(*) AS n FROM customer')['n'];
    $report = ['source'=>$template['path'], 'source_sha256'=>$template['sha256'], 'seed'=>$prepared['seed'],
        'requested_count'=>$prepared['count'], 'phone_start'=>$prepared['phone_start'], 'phone_prefixes'=>$template['prefixes'],
        'name_combinations'=>count($prepared['names']), 'distinct_names_in_plan'=>min($prepared['count'],count($prepared['names'])),
        'repeated_name_rows_in_plan'=>max(0,$prepared['count']-count($prepared['names'])), 'batch_size'=>$prepared['batch_size'],
        'customers_before'=>$before, 'existing_in_range'=>0, 'existing_name_differences'=>0, 'name_difference_samples'=>[],
        'to_insert'=>0, 'created'=>0, 'sample'=>[],
        'scope'=>'Append missing target phones. Existing names, passwords and IDs are preserved; names may repeat. No menu, inventory, transfer or order changes.',
        'password_policy'=>'New accounts use the documented shared test password, stored with password_hash(). Existing passwords are never reset.'];
    $hash = null;
    for ($offset=0; $offset<$prepared['count']; $offset+=$prepared['batch_size']) {
        $batch = [];
        for ($i=$offset; $i<min($offset+$prepared['batch_size'],$prepared['count']); $i++) {
            $identity = generated_customer_at($prepared,$i); $batch[$identity['phone']] = $identity;
            if (count($report['sample'])<5) $report['sample'][] = $identity;
        }
        $marks = implode(',',array_fill(0,count($batch),'?'));
        // Current reads also see accounts registered before this batch acquires its locks.
        $existing = rows("SELECT phone,name FROM customer WHERE phone IN ($marks)" . ($dryRun ? '' : ' FOR UPDATE'), array_keys($batch));
        foreach ($existing as $old) {
            $report['existing_in_range']++;
            if ($old['name'] !== $batch[$old['phone']]['name']) {
                $report['existing_name_differences']++;
                if (count($report['name_difference_samples'])<5) $report['name_difference_samples'][] = ['phone'=>$old['phone'],'existing_name'=>$old['name'],'planned_name'=>$batch[$old['phone']]['name']];
            }
            unset($batch[$old['phone']]);
        }
        $report['to_insert'] += count($batch);
        if ($dryRun || !$batch) continue;
        // These are shared-password generated accounts. Hash once per invocation instead
        // of spending one password-hardening operation per synthetic customer.
        $hash ??= password_hash('00000000', PASSWORD_DEFAULT);
        $values = []; $params = [];
        foreach ($batch as $identity) { $values[] = '(?,?,?)'; array_push($params,$identity['name'],$identity['phone'],$hash); }
        execute_sql('INSERT INTO customer(name,phone,password_hash) VALUES ' . implode(',',$values), $params);
        $report['created'] += count($batch);
    }
    $report['customers_after'] = (int)row('SELECT COUNT(*) AS n FROM customer')['n'];
    $report['projected_customers_after'] = $report['customers_after'] + ($dryRun ? $report['to_insert'] : 0);
    return $report;
}
