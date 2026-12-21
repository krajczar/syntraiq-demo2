<?php
declare(strict_types=1);
/**
 * Kulcslefedettség-ellenőrző.
 * Minden nyelvnek minden kulcsot tartalmaznia kell; a paramétereknek
 * egyezniük kell a nyelvek között. Hiány esetén kilépési kód: 1.
 * Használat: php tools/check-lang.php
 */
$langDir = dirname(__DIR__) . '/lang';
$languages = [];
foreach (glob($langDir . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
    $strings = [];
    foreach (glob($dir . '/*.php') ?: [] as $file) {
        $data = require $file;
        if (is_array($data)) {
            $strings = array_merge($strings, $data);
        }
    }
    $languages[basename($dir)] = $strings;
}

$allKeys = [];
foreach ($languages as $strings) {
    $allKeys = array_merge($allKeys, array_keys($strings));
}
$allKeys = array_unique($allKeys);
sort($allKeys);

$errors = 0;
foreach ($languages as $lang => $strings) {
    $missing = array_diff($allKeys, array_keys($strings));
    foreach ($missing as $key) {
        echo "HIÁNYZIK [$lang] $key\n";
        $errors++;
    }
    echo sprintf("%s: %d/%d kulcs\n", $lang, count($strings), count($allKeys));
}

// Paraméter-egyezés ellenőrzése
$paramsOf = function ($value): array {
    $texts = is_array($value) ? array_values($value) : [$value];
    $params = [];
    foreach ($texts as $text) {
        preg_match_all('/\{(\w+)\}/', (string)$text, $m);
        $params = array_merge($params, $m[1]);
    }
    $params = array_unique($params);
    sort($params);
    return $params;
};
foreach ($allKeys as $key) {
    $reference = null;
    foreach ($languages as $lang => $strings) {
        if (!isset($strings[$key])) {
            continue;
        }
        $params = $paramsOf($strings[$key]);
        if ($reference === null) {
            $reference = $params;
        } elseif ($params !== $reference) {
            echo "PARAMÉTER-ELTÉRÉS [$lang] $key: {" . implode('}, {', $params) . "}\n";
            $errors++;
        }
    }
}

if ($errors > 0) {
    echo "HIBA: $errors probléma.\n";
    exit(1);
}
echo "OK: minden kulcs minden nyelven megvan, paraméterek egyeznek.\n";
