<?php
declare(strict_types=1);
/**
 * Gépek tábla bővítése gyártó/típus/sorozatszám mezőkkel
 * (idempotens migráció, 2026-12-23, új gép felvételéhez).
 * Használat a szerveren: php tools/migrate-machines.php
 */
if (PHP_SAPI !== 'cli') {
    exit("Csak parancssorból futtatható.\n");
}
define('APP_ROOT', dirname(__DIR__));
$config = require APP_ROOT . '/config.php';
$db = $config['db'];

$pdo = new PDO(
    sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $db['host'], $db['port'], $db['name']),
    $db['user'],
    $db['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$columns = [
    'manufacturer' => "VARCHAR(80) NOT NULL DEFAULT ''",
    'model' => "VARCHAR(80) NOT NULL DEFAULT ''",
    'serial_number' => "VARCHAR(80) NOT NULL DEFAULT ''",
];
$existing = $pdo->query(
    "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'machines'"
)->fetchAll(PDO::FETCH_COLUMN);
foreach ($columns as $name => $definition) {
    if (!in_array($name, $existing, true)) {
        $pdo->exec("ALTER TABLE machines ADD COLUMN $name $definition AFTER name");
        echo "Oszlop hozzáadva: machines.$name\n";
    }
}
// A minta gépek adatainak kitöltése, ha még üresek.
$sample = [
    'ENGEL 120/1' => ['ENGEL', 'victory 120', 'EN-120-0417'],
    'ENGEL 220/1' => ['ENGEL', 'duo 220', 'EN-220-1180'],
    'ENGEL 80/2' => ['ENGEL', 'e-mac 80', 'EN-80-2291'],
    'DEMAG 100' => ['Demag', 'Systec 100', 'DM-100-0873'],
];
$stmt = $pdo->prepare(
    "UPDATE machines SET manufacturer = ?, model = ?, serial_number = ?
     WHERE name = ? AND manufacturer = '' AND model = '' AND serial_number = ''"
);
foreach ($sample as $name => [$manufacturer, $model, $serial]) {
    $stmt->execute([$manufacturer, $model, $serial, $name]);
}
echo "Gépek migráció kész.\n";
