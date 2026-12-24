<?php
declare(strict_types=1);
/**
 * OEE veszteségbontás táblája és mintaadatai (idempotens migráció,
 * 2026-12-24): downtime_events (állásidő-események a Six Big Losses
 * 1–3 kategóriájához), valamint demó módban, csak üres táblába:
 * 7 nap telemetria és azzal összhangban lévő állásidő-események,
 * továbbá kiegészítő minőségi mérések az élő Cpk bemutatásához.
 *
 * Mintaadat csak akkor kerül be, ha a settings app_mode nem "live".
 * Élő üzemben a telemetria az edge eszközökről érkezik, az
 * állásidő-eseményeket az OEE oldalon rögzítik.
 *
 * Használat a szerveren: php tools/migrate-oee.php
 */

function oee_migrate(PDO $pdo, ?bool $withSampleData = null): void
{
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS downtime_events (
            id INT AUTO_INCREMENT PRIMARY KEY,
            machine_id INT NOT NULL,
            category VARCHAR(20) NOT NULL DEFAULT 'minor_stop',
            started_at DATETIME NOT NULL,
            minutes INT NOT NULL DEFAULT 0,
            note VARCHAR(300) NOT NULL DEFAULT '',
            created_by VARCHAR(100) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_downtime_machine_time (machine_id, started_at),
            FOREIGN KEY (machine_id) REFERENCES machines(id)
        ) ENGINE=InnoDB"
    );

    if ($withSampleData === false) {
        return;
    }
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

    oee_seed_telemetry($pdo);
    oee_seed_measurements($pdo);
}

/**
 * Demó telemetria és állásidő-események 7 napra, 15 perces
 * aggregátumokban, rögzített véletlenmaggal (reprodukálható).
 * Csak üres telemetria táblába; az állásidő-események a generált
 * nem-termelő szakaszokból származnak, így a két adatsor
 * összhangban van. Gépenkénti jelleg: az ENGEL 220/1 ciklusideje
 * kb. 5,9%-kal a névleges felett (sebességveszteség), az
 * ENGEL 80/2 gyakran átállásban, a DEMAG 100 sokat áll.
 */
function oee_seed_telemetry(PDO $pdo): void
{
    $count = (int)$pdo->query('SELECT COUNT(*) FROM telemetry')->fetchColumn();
    if ($count > 0) {
        return;
    }
    $machines = $pdo->query(
        'SELECT m.id, m.name, m.cycle_time AS machine_cycle_time,
                p.cycle_time AS nominal_cycle_time, p.cavities
         FROM machines m
         LEFT JOIN orders o ON o.id = m.current_order_id
         LEFT JOIN products p ON p.id = o.product_id
         WHERE m.active = 1 ORDER BY m.id'
    )->fetchAll(PDO::FETCH_ASSOC);
    if (!$machines) {
        return;
    }

    // Gépenkénti demó-jelleg: [ciklus-eltérés arány, selejtarány,
    // napi meghibásodás perc, napi átállás perc, kis megállás esély]
    $profiles = [
        [0.01, 0.012, 25, 40, 0.03],
        [0.059, 0.018, 45, 55, 0.05],
        [0.03, 0.025, 60, 150, 0.06],
        [0.02, 0.015, 140, 60, 0.08],
    ];

    mt_srand(20261224);
    $now = new DateTimeImmutable();
    $start = $now->modify('-7 days');
    $intervalMin = 15;
    $intervals = 7 * 24 * 4;

    $insTelemetry = $pdo->prepare(
        'INSERT INTO telemetry (machine_id, ts, cycle_time, shot_counter, good, scrap, status)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $insDowntime = $pdo->prepare(
        'INSERT INTO downtime_events (machine_id, category, started_at, minutes, note, created_by)
         VALUES (?, ?, ?, ?, ?, ?)'
    );

    $pdo->beginTransaction();
    try {
        foreach ($machines as $index => $machine) {
            $profile = $profiles[$index % count($profiles)];
            [$drift, $scrapRate, $breakdownPerDay, $setupPerDay, $minorChance] = $profile;
            $nominal = (float)($machine['nominal_cycle_time'] ?? 0);
            if ($nominal <= 0) {
                $nominal = (float)$machine['machine_cycle_time'];
            }
            if ($nominal <= 0) {
                $nominal = 30.0;
            }
            $cavities = max(1, (int)($machine['cavities'] ?? 1));
            $shotCounter = 100000 + $index * 50000;

            // Napi leállási blokkok kezdő intervalluma és hossza.
            $blocks = []; // [startInterval, lengthIntervals, category, status]
            for ($day = 0; $day < 7; $day++) {
                $dayStart = $day * 96;
                $bdLen = max(1, (int)round($breakdownPerDay / $intervalMin
                    * (0.6 + mt_rand(0, 80) / 100)));
                $blocks[] = [$dayStart + mt_rand(4, 60), $bdLen, 'breakdown', 'down'];
                $suLen = max(1, (int)round($setupPerDay / $intervalMin
                    * (0.6 + mt_rand(0, 80) / 100)));
                $blocks[] = [$dayStart + mt_rand(4, 80), $suLen, 'setup', 'setup'];
            }
            $blockAt = [];
            foreach ($blocks as [$blockStart, $blockLen, $category, $status]) {
                for ($i = 0; $i < $blockLen; $i++) {
                    $blockAt[$blockStart + $i] = [$category, $status];
                }
                $startedAt = $start->modify('+' . ($blockStart * $intervalMin) . ' minutes');
                if ($startedAt < $now) {
                    $insDowntime->execute([
                        (int)$machine['id'], $category,
                        $startedAt->format('Y-m-d H:i:s'),
                        $blockLen * $intervalMin, '', 'demo',
                    ]);
                }
            }

            for ($i = 0; $i < $intervals; $i++) {
                $ts = $start->modify('+' . ($i * $intervalMin) . ' minutes');
                if ($ts >= $now) {
                    break;
                }
                if (isset($blockAt[$i])) {
                    $insTelemetry->execute([
                        (int)$machine['id'], $ts->format('Y-m-d H:i:s'),
                        null, $shotCounter, 0, 0, $blockAt[$i][1],
                    ]);
                    continue;
                }
                $minor = mt_rand(0, 999) / 1000 < $minorChance;
                $runFraction = $minor ? 0.55 : 1.0;
                if ($minor) {
                    $insDowntime->execute([
                        (int)$machine['id'], 'minor_stop',
                        $ts->format('Y-m-d H:i:s'), 7, '', 'demo',
                    ]);
                }
                $noise = (mt_rand(-150, 150) / 10000); // ±1,5%
                $actualCycle = $nominal * (1 + $drift + $noise);
                $shots = (int)floor($intervalMin * 60 * $runFraction / $actualCycle);
                $pieces = $shots * $cavities;
                $scrap = (int)round($pieces * $scrapRate * (0.5 + mt_rand(0, 100) / 100));
                $good = max(0, $pieces - $scrap);
                $shotCounter += $shots;
                $insTelemetry->execute([
                    (int)$machine['id'], $ts->format('Y-m-d H:i:s'),
                    round($actualCycle, 2), $shotCounter, $good, $scrap, 'running',
                ]);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/**
 * Kiegészítő demó mérések az élő Cpk-hoz, csak ha a measurements
 * tábla még a seed-szintű (kevés) adatot tartalmazza: falvastagság
 * enyhe sodródással (trend), külső átmérő képes folyamattal,
 * fogaskerék tömeg határeset képességgel.
 */
function oee_seed_measurements(PDO $pdo): void
{
    $count = (int)$pdo->query('SELECT COUNT(*) FROM measurements')->fetchColumn();
    if ($count >= 50) {
        return;
    }
    $products = $pdo->query('SELECT id, code FROM products ORDER BY id')
        ->fetchAll(PDO::FETCH_ASSOC);
    if (count($products) < 3) {
        return;
    }
    mt_srand(20261225);
    $now = new DateTimeImmutable();
    $ins = $pdo->prepare(
        'INSERT INTO measurements
            (product_id, characteristic, nominal, tolerance, measured, result, measured_at)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    // [termékindex, jellemző, névleges, tűrés, átlag-eltolás, szórás, darab]
    $series = [
        [0, 'wall_thickness', 2.50, 0.10, 0.020, 0.022, 24],
        [1, 'outer_diameter', 32.00, 0.15, 0.010, 0.030, 30],
        [2, 'weight', 8.70, 0.30, 0.060, 0.085, 30],
    ];
    foreach ($series as [$pIndex, $char, $nominal, $tolerance, $offset, $sigma, $n]) {
        $productId = (int)$products[$pIndex]['id'];
        for ($i = 0; $i < $n; $i++) {
            // Box–Muller normális eloszlás a rögzített maggal.
            $u1 = max(1e-9, mt_rand(0, 1000000) / 1000000);
            $u2 = mt_rand(0, 1000000) / 1000000;
            $z = sqrt(-2 * log($u1)) * cos(2 * M_PI * $u2);
            // Falvastagságnál az átlag az idővel felfelé sodródik.
            $drift = $char === 'wall_thickness' ? 0.0012 * $i : 0.0;
            $value = $nominal + $offset + $drift + $z * $sigma;
            $result = abs($value - $nominal) <= $tolerance ? 'pass' : 'fail';
            $measuredAt = $now->modify('-' . ($n - $i) . ' hours');
            $ins->execute([
                $productId, $char, $nominal, $tolerance,
                round($value, 3), $result, $measuredAt->format('Y-m-d H:i:s'),
            ]);
        }
    }
}

// --- CLI belépési pont (include esetén nem fut) ---
if (PHP_SAPI === 'cli' && realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    if (!defined('APP_ROOT')) {
        define('APP_ROOT', dirname(__DIR__));
    }
    $configFile = APP_ROOT . '/config.php';
    $config = require is_file($configFile) ? $configFile : APP_ROOT . '/config.example.php';
    $db = $config['db'];
    $pdo = new PDO(
        sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $db['host'], $db['port'], $db['name']),
        $db['user'], $db['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    oee_migrate($pdo);
    echo "OEE migráció kész.\n";
}
