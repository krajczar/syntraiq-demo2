<?php
declare(strict_types=1);
/**
 * Tisztateres bővítések táblái és mintaadatai (idempotens migráció,
 * 2026-12-23): szenzorok, mikrobiológiai mintavételi pontok és
 * eredmények. Feltételezi a meglévő cleanrooms / cleanroom_readings
 * táblákat (tools/migrate-industry.php).
 *
 * Mintaadat csak akkor kerül be, ha a settings app_mode nem "live",
 * és csak üres táblába. A minta-szenzorok tokenje szándékosan nem
 * ismert (véletlen hash): használat előtt az admin felületen tokent
 * kell rotálni hozzájuk.
 *
 * Használat a szerveren: php tools/migrate-clean-extensions.php
 */

function clean_extensions_migrate(PDO $pdo, ?bool $withSampleData = null): void
{
    $schema = [
        "CREATE TABLE IF NOT EXISTS cleanroom_sensors (
            id INT AUTO_INCREMENT PRIMARY KEY,
            cleanroom_id INT NOT NULL,
            code VARCHAR(40) NOT NULL UNIQUE,
            name VARCHAR(120) NOT NULL DEFAULT '',
            token_hash CHAR(64) NOT NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            last_seen_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_cleanroom_sensors_token (token_hash),
            KEY idx_cleanroom_sensors_room (cleanroom_id),
            FOREIGN KEY (cleanroom_id) REFERENCES cleanrooms(id)
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS cleanroom_sampling_points (
            id INT AUTO_INCREMENT PRIMARY KEY,
            cleanroom_id INT NOT NULL,
            code VARCHAR(40) NOT NULL UNIQUE,
            location VARCHAR(150) NOT NULL DEFAULT '',
            method VARCHAR(40) NOT NULL DEFAULT 'contact_plate',
            limit_cfu INT NOT NULL DEFAULT 0,
            frequency_days INT NOT NULL DEFAULT 7,
            active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_sampling_points_room (cleanroom_id),
            FOREIGN KEY (cleanroom_id) REFERENCES cleanrooms(id)
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS cleanroom_micro_results (
            id INT AUTO_INCREMENT PRIMARY KEY,
            point_id INT NOT NULL,
            cfu INT NOT NULL DEFAULT 0,
            result VARCHAR(20) NOT NULL DEFAULT 'pass',
            sampled_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            sampler VARCHAR(100) NOT NULL DEFAULT '',
            organism VARCHAR(150) NOT NULL DEFAULT '',
            note VARCHAR(300) NOT NULL DEFAULT '',
            KEY idx_micro_results_point_time (point_id, sampled_at),
            FOREIGN KEY (point_id) REFERENCES cleanroom_sampling_points(id)
        ) ENGINE=InnoDB",
    ];
    foreach ($schema as $sql) {
        $pdo->exec($sql);
    }

    if ($withSampleData === false) {
        return;
    }
    // Éles módban nincs mintaadat. Hiányzó settings tábla/kulcs esetén
    // demó módot feltételezünk (a seed sorrendjében a settings már létezik).
    $appMode = 'demo';
    try {
        $stmt = $pdo->prepare(
            "SELECT setting_value FROM settings WHERE setting_key = 'app_mode'"
        );
        $stmt->execute();
        $value = $stmt->fetchColumn();
        if ($value !== false) {
            $appMode = (string)$value;
        }
    } catch (PDOException) {
        $appMode = 'demo';
    }
    if ($withSampleData !== true && $appMode === 'live') {
        return;
    }

    $count = fn(string $table): int => (int)$pdo->query("SELECT COUNT(*) FROM $table")->fetchColumn();
    $roomId = function (string $code) use ($pdo): ?int {
        $stmt = $pdo->prepare('SELECT id FROM cleanrooms WHERE code = ?');
        $stmt->execute([$code]);
        $id = $stmt->fetchColumn();
        return $id === false ? null : (int)$id;
    };
    if ($roomId('CR-01') === null && $roomId('CR-02') === null) {
        return; // nincs tiszta tér: mintaadatnak nincs hová kerülnie
    }

    if ($count('cleanroom_sensors') === 0) {
        $stmt = $pdo->prepare(
            'INSERT INTO cleanroom_sensors (cleanroom_id, code, name, token_hash, active, last_seen_at)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        foreach ([
            ['CR-01', 'SENS-CR01-01', 'Részecskeszámláló + T/RH (demo)', 1, '-12 minutes'],
            ['CR-02', 'SENS-CR02-01', 'Környezeti szenzor (demo)', 1, '-25 minutes'],
            ['CR-03', 'SENS-CR03-01', 'Tartalék szenzor (demo)', 0, null],
        ] as [$room, $code, $name, $active, $seen]) {
            $id = $roomId($room);
            if ($id === null) {
                continue;
            }
            // A nyers token nem kerül sehová: használat előtt rotálni kell.
            $stmt->execute([$id, $code, $name, hash('sha256', bin2hex(random_bytes(32))),
                            $active,
                            $seen ? (new DateTimeImmutable())->modify($seen)->format('Y-m-d H:i:s') : null]);
        }
    }

    if ($count('cleanroom_sampling_points') === 0) {
        $stmt = $pdo->prepare(
            'INSERT INTO cleanroom_sampling_points
                (cleanroom_id, code, location, method, limit_cfu, frequency_days, active)
             VALUES (?, ?, ?, ?, ?, ?, 1)'
        );
        foreach ([
            ['CR-01', 'MP-CR01-A', 'Fröccsöntő cella, kezelőpanel', 'contact_plate', 25, 7],
            ['CR-01', 'MP-CR01-B', 'Anyagbeadó zsilip', 'swab', 25, 7],
            ['CR-01', 'MP-CR01-C', 'Levegő, cella közepe', 'air_active', 100, 14],
            ['CR-02', 'MP-CR02-A', 'Összeszerelő asztal', 'contact_plate', 50, 7],
            ['CR-02', 'MP-CR02-B', 'Kesztyű, operátor', 'personnel', 10, 7],
            ['CR-03', 'MP-CR03-A', 'Csomagolóasztal', 'contact_plate', 100, 14],
        ] as [$room, $code, $location, $method, $limit, $frequency]) {
            $id = $roomId($room);
            if ($id === null) {
                continue;
            }
            $stmt->execute([$id, $code, $location, $method, $limit, $frequency]);
        }
    }

    if ($count('cleanroom_micro_results') === 0 && $count('cleanroom_sampling_points') > 0) {
        $point = function (string $code) use ($pdo): ?array {
            $stmt = $pdo->prepare(
                'SELECT id, limit_cfu FROM cleanroom_sampling_points WHERE code = ?'
            );
            $stmt->execute([$code]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row ?: null;
        };
        $stmt = $pdo->prepare(
            'INSERT INTO cleanroom_micro_results
                (point_id, cfu, result, sampled_at, sampler, organism, note)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        // Az eredmény a CleanExtensions::evaluateMicro szabályával egyezik:
        // action = határ felett, alert = határ felénél magasabb, pass = rendben.
        foreach ([
            ['MP-CR01-A', 4, '-21 days', ''],
            ['MP-CR01-A', 9, '-14 days', ''],
            ['MP-CR01-A', 16, '-7 days', 'Staphylococcus spp.'],
            ['MP-CR01-A', 7, '-1 days', ''],
            ['MP-CR01-B', 3, '-14 days', ''],
            ['MP-CR01-B', 31, '-7 days', 'Bacillus spp.'],
            ['MP-CR01-B', 11, '-2 days', ''],
            ['MP-CR01-C', 42, '-15 days', ''],
            ['MP-CR01-C', 58, '-1 days', 'Penészgomba'],
            ['MP-CR02-A', 18, '-16 days', ''],
            ['MP-CR02-A', 22, '-9 days', ''],
            // Szándékosan lejárt esedékességű pont a jelzés bemutatására.
            ['MP-CR02-B', 2, '-10 days', ''],
            ['MP-CR03-A', 35, '-6 days', ''],
        ] as [$code, $cfu, $when, $organism]) {
            $row = $point($code);
            if ($row === null) {
                continue;
            }
            $limit = (int)$row['limit_cfu'];
            $result = $cfu > $limit ? 'action' : ($limit > 0 && $cfu > $limit / 2 ? 'alert' : 'pass');
            $stmt->execute([(int)$row['id'], $cfu, $result,
                            (new DateTimeImmutable())->modify($when)->format('Y-m-d H:i:s'),
                            'Minőség Mária', $organism, '']);
        }
    }
}

if (PHP_SAPI === 'cli' && realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    if (!defined('APP_ROOT')) {
        define('APP_ROOT', dirname(__DIR__));
    }
    $config = require APP_ROOT . '/config.php';
    $db = $config['db'];
    $pdo = new PDO(
        sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $db['host'], $db['port'], $db['name']),
        $db['user'],
        $db['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    clean_extensions_migrate($pdo);
    echo "Tisztateres bővítések migrációja kész.\n";
}
