<?php
declare(strict_types=1);
/**
 * Szuperadmin támogatás (idempotens migráció, 2026-12-23):
 * users.must_change_password oszlop a kötelező első jelszócseréhez.
 * A jenci fiókot a tools/create-superadmin.php hozza létre.
 * Használat a szerveren: php tools/migrate-superadmin.php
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

$existing = $pdo->query(
    "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'
       AND COLUMN_NAME = 'must_change_password'"
)->fetchAll(PDO::FETCH_COLUMN);
if (!$existing) {
    $pdo->exec('ALTER TABLE users ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0');
    echo "Oszlop hozzáadva: users.must_change_password\n";
}
echo "Szuperadmin migráció kész.\n";
