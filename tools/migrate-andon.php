<?php
declare(strict_types=1);
/**
 * Andon-hívások tábla létrehozása (idempotens migráció, 2026-12-23).
 * Használat a szerveren: php tools/migrate-andon.php
 * Üres táblánál két minta hívást is betölt, hogy a demó azonnal éljen.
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

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS andon_calls (
        id INT AUTO_INCREMENT PRIMARY KEY,
        machine_id INT NOT NULL,
        type VARCHAR(30) NOT NULL DEFAULT 'supervisor',
        status VARCHAR(20) NOT NULL DEFAULT 'open',
        created_by VARCHAR(100) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        acknowledged_at DATETIME NULL,
        resolved_at DATETIME NULL,
        KEY idx_andon_status_created (status, created_at),
        FOREIGN KEY (machine_id) REFERENCES machines(id)
    ) ENGINE=InnoDB"
);

$count = (int)$pdo->query('SELECT COUNT(*) FROM andon_calls')->fetchColumn();
if ($count === 0) {
    $machines = $pdo->query('SELECT id, name FROM machines ORDER BY id LIMIT 3')->fetchAll(PDO::FETCH_ASSOC);
    if (count($machines) >= 3) {
        $stmt = $pdo->prepare(
            'INSERT INTO andon_calls (machine_id, type, status, created_by, created_at, acknowledged_at)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $now = new DateTimeImmutable();
        $stmt->execute([$machines[2]['id'], 'maintenance', 'open', 'Operátor Ottó',
            $now->modify('-18 minutes')->format('Y-m-d H:i:s'), null]);
        $stmt->execute([$machines[0]['id'], 'material', 'acknowledged', 'Operátor Ottó',
            $now->modify('-42 minutes')->format('Y-m-d H:i:s'),
            $now->modify('-35 minutes')->format('Y-m-d H:i:s')]);
        echo "Minta Andon-hívások betöltve.\n";
    }
}
// Demó adatfrissesség és ciklusidő-eltérés minta, ha még nincs beállítva.
$pdo->exec("UPDATE machines SET last_seen_at = DATE_SUB(NOW(), INTERVAL 2 MINUTE) WHERE status = 'running' AND last_seen_at IS NULL");
$pdo->exec("UPDATE machines SET last_seen_at = DATE_SUB(NOW(), INTERVAL 18 MINUTE) WHERE status = 'setup' AND last_seen_at IS NULL");
$pdo->exec("UPDATE machines SET cycle_time = 41.2 WHERE name = 'ENGEL 220/1' AND cycle_time = 38.9");
echo "Andon migráció kész.\n";
