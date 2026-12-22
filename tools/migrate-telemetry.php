<?php
declare(strict_types=1);
/**
 * Telemetria séma migráció meglévő adatbázisra (idempotens, CLI).
 * - machines.api_token_hash + last_seen_at oszlop
 * - telemetry tábla (gép + időbélyeg indexszel)
 * - token nélküli gépekhez tokent generál; a nyers tokenek csak a
 *   storage/machine-tokens.txt fájlba kerülnek (600), adatbázisba
 *   kizárólag a SHA-256 hash.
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

$cols = $pdo->query("SHOW COLUMNS FROM machines")->fetchAll(PDO::FETCH_COLUMN);
if (!in_array('api_token_hash', $cols, true)) {
    $pdo->exec('ALTER TABLE machines ADD COLUMN api_token_hash CHAR(64) NULL, ADD UNIQUE KEY uq_machines_token (api_token_hash)');
    echo "machines.api_token_hash hozzáadva\n";
}
if (!in_array('last_seen_at', $cols, true)) {
    $pdo->exec('ALTER TABLE machines ADD COLUMN last_seen_at DATETIME NULL');
    echo "machines.last_seen_at hozzáadva\n";
}
$pdo->exec(
    "CREATE TABLE IF NOT EXISTS telemetry (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        machine_id INT NOT NULL,
        ts DATETIME NOT NULL,
        cycle_time DECIMAL(8,2) NULL,
        shot_counter BIGINT NULL,
        good INT NOT NULL DEFAULT 0,
        scrap INT NOT NULL DEFAULT 0,
        status VARCHAR(20) NULL,
        received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_telemetry_machine_ts (machine_id, ts),
        KEY idx_telemetry_ts (ts),
        FOREIGN KEY (machine_id) REFERENCES machines(id)
    ) ENGINE=InnoDB"
);
echo "telemetry tábla rendben\n";

$missing = $pdo->query('SELECT id, name FROM machines WHERE api_token_hash IS NULL')->fetchAll(PDO::FETCH_ASSOC);
if ($missing) {
    $file = APP_ROOT . '/storage/machine-tokens.txt';
    $lines = [];
    $upd = $pdo->prepare('UPDATE machines SET api_token_hash = :h WHERE id = :id');
    foreach ($missing as $m) {
        $token = bin2hex(random_bytes(24));
        $upd->execute(['h' => hash('sha256', $token), 'id' => $m['id']]);
        $lines[] = $m['name'] . "\t" . $token;
    }
    file_put_contents($file, implode("\n", $lines) . "\n", FILE_APPEND | LOCK_EX);
    chmod($file, 0600);
    echo count($missing) . " géphez token generálva: storage/machine-tokens.txt (600)\n";
}
echo "Kész.\n";
