<?php
declare(strict_types=1);
/**
 * jenci szuperadmin fiók létrehozása (2026-12-23, Jenő kérése).
 *
 * - Ha a fiók már létezik, nem módosít semmit (jelszót sem állít vissza).
 * - Kezdeti jelszó: erős véletlen, kizárólag a szerveren, root által
 *   olvasható fájlban (/root/jenci-initial-password.txt, 600 jog).
 *   Az érték soha nem jelenik meg kimenetben vagy naplóban.
 * - Első belépéskor kötelező jelszócsere (must_change_password = 1);
 *   csere után a kezdeti jelszó fájlja törlendő a szerverről.
 * Használat a szerveren (rootként): php tools/create-superadmin.php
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

// Migráció biztosítása (idempotens).
$existing = $pdo->query(
    "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'
       AND COLUMN_NAME = 'must_change_password'"
)->fetchAll(PDO::FETCH_COLUMN);
if (!$existing) {
    $pdo->exec('ALTER TABLE users ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0');
}

$stmt = $pdo->prepare('SELECT id, role FROM users WHERE username = ?');
$stmt->execute(['jenci']);
$row = $stmt->fetch(PDO::FETCH_ASSOC);
if ($row) {
    echo "A jenci fiók már létezik (szerepkör: {$row['role']}), nem módosítottam.\n";
    exit(0);
}

$passwordFile = '/root/jenci-initial-password.txt';
if (!is_writable(dirname($passwordFile))) {
    exit("HIBA: a kezdeti jelszó fájlja nem írható ide: $passwordFile (rootként futtasd).\n");
}

$initial = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
$pdo->prepare(
    'INSERT INTO users (username, display_name, role, language, password_hash, active, must_change_password)
     VALUES (?, ?, ?, ?, ?, 1, 1)'
)->execute(['jenci', 'Jenő', 'superadmin', 'hu', password_hash($initial, PASSWORD_DEFAULT)]);

file_put_contents($passwordFile, $initial . "\n", LOCK_EX);
chmod($passwordFile, 0600);
echo "jenci szuperadmin létrehozva. Kezdeti jelszó: $passwordFile (600, csak root). Első belépéskor kötelező csere.\n";
