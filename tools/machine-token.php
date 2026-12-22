<?php
declare(strict_types=1);
/**
 * Gépi API-token létrehozása/rotálása (CLI).
 * Használat: php tools/machine-token.php "ENGEL 120/1"
 * A nyers tokent egyszer kiírja; adatbázisba csak a SHA-256 hash kerül.
 */
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') === '') {
    exit("Használat: php tools/machine-token.php \"Gép neve\"\n");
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
$stmt = $pdo->prepare('SELECT id FROM machines WHERE name = :n');
$stmt->execute(['n' => $argv[1]]);
$id = $stmt->fetchColumn();
if ($id === false) {
    exit("Nincs ilyen gép: {$argv[1]}\n");
}
$token = bin2hex(random_bytes(24));
$pdo->prepare('UPDATE machines SET api_token_hash = :h WHERE id = :id')
    ->execute(['h' => hash('sha256', $token), 'id' => $id]);
echo "Új token ({$argv[1]}): $token\n";
echo "Őrizd meg biztonságosan; újra nem kérdezhető le, csak rotálható.\n";
