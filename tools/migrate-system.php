<?php
declare(strict_types=1);
/**
 * Rendszer-mód migráció (idempotens): settings + system_events tábla,
 * és app_mode=demo alapérték, csak ha még nincs beállítva. Meglévő
 * live módot nem ír felül.
 * Használat a szerveren: php tools/migrate-system.php
 */

function system_migrate(PDO $pdo): void
{
    if (!class_exists('SystemMode', false)) {
        require_once dirname(__DIR__) . '/src/SystemMode.php';
    }
    SystemMode::ensureSchema($pdo);
    $stmt = $pdo->prepare(
        "INSERT IGNORE INTO settings (setting_key, setting_value) VALUES ('app_mode', 'demo')"
    );
    $stmt->execute();
    if ($stmt->rowCount() > 0) {
        SystemMode::audit($pdo, 'system_migrated', 'cli', ['app_mode' => 'demo']);
    }
}

if (PHP_SAPI === 'cli' && realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    if (!defined('APP_ROOT')) {
        define('APP_ROOT', dirname(__DIR__));
    }
    $configFile = APP_ROOT . '/config.php';
    $config = require is_file($configFile) ? $configFile : APP_ROOT . '/config.example.php';
    $db = $config['db'];
    $pdo = new PDO(
        sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $db['host'], $db['port'], $db['name']),
        $db['user'],
        $db['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    system_migrate($pdo);
    require_once APP_ROOT . '/src/SystemMode.php';
    echo 'Rendszer-mód migráció kész. Aktuális mód: ' . SystemMode::mode($pdo) . "\n";
}
