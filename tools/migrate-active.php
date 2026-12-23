<?php
declare(strict_types=1);
/**
 * active oszlop a törzsadatokra (idempotens migráció, 2026-12-23,
 * törlés/inaktiváláshoz). Hivatkozott elem inaktív lesz fizikai
 * törlés helyett; a meglévő sorok aktívként indulnak.
 * Használat a szerveren: php tools/migrate-active.php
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

foreach (['users', 'machines', 'tools', 'products', 'partners', 'items', 'warehouses'] as $table) {
    $existing = $pdo->query(
        "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$table' AND COLUMN_NAME = 'active'"
    )->fetchAll(PDO::FETCH_COLUMN);
    if (!$existing) {
        $pdo->exec("ALTER TABLE $table ADD COLUMN active TINYINT(1) NOT NULL DEFAULT 1");
        echo "Oszlop hozzáadva: $table.active\n";
    }
}
echo "Active migráció kész.\n";
