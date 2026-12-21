<?php
declare(strict_types=1);
/**
 * Demó adatbázis létrehozása és mintaadat betöltése (visszaállítás is ez).
 * Használat a szerveren: php tools/seed.php
 * A táblákat eldobja és újra létrehozza — csak demó környezetben futtasd!
 */
if (PHP_SAPI !== 'cli') {
    exit("Csak parancssorból futtatható.\n");
}
define('APP_ROOT', dirname(__DIR__));
$config = require APP_ROOT . '/config.php';
$db = $config['db'];

$pdo = new PDO(
    sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $db['host'], $db['port']),
    $db['user'],
    $db['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
$pdo->exec("CREATE DATABASE IF NOT EXISTS `{$db['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_hungarian_ci");
$pdo->exec("USE `{$db['name']}`");

$schema = [
    'DROP TABLE IF EXISTS settings',
    'DROP TABLE IF EXISTS downtime_reasons',
    'DROP TABLE IF EXISTS machine_oee_history',
    'DROP TABLE IF EXISTS maintenance_tasks',
    'DROP TABLE IF EXISTS capa_tickets',
    'DROP TABLE IF EXISTS measurements',
    'DROP TABLE IF EXISTS production_entries',
    'DROP TABLE IF EXISTS tools',
    'DROP TABLE IF EXISTS alerts',
    'DROP TABLE IF EXISTS oee_history',
    'DROP TABLE IF EXISTS scrap_reasons',
    'DROP TABLE IF EXISTS machines',
    'DROP TABLE IF EXISTS orders',
    'DROP TABLE IF EXISTS products',
    'DROP TABLE IF EXISTS users',
    "CREATE TABLE users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(50) NOT NULL UNIQUE,
        display_name VARCHAR(100) NOT NULL,
        role VARCHAR(30) NOT NULL,
        language VARCHAR(5) NOT NULL DEFAULT 'hu',
        password_hash VARCHAR(255) NOT NULL
    ) ENGINE=InnoDB",
    "CREATE TABLE products (
        id INT AUTO_INCREMENT PRIMARY KEY,
        code VARCHAR(30) NOT NULL UNIQUE,
        name VARCHAR(150) NOT NULL,
        material VARCHAR(80) NOT NULL DEFAULT '',
        cycle_time DECIMAL(6,1) NOT NULL DEFAULT 0,
        cavities INT NOT NULL DEFAULT 1,
        weight_g DECIMAL(8,1) NOT NULL DEFAULT 0
    ) ENGINE=InnoDB",
    "CREATE TABLE orders (
        id INT AUTO_INCREMENT PRIMARY KEY,
        code VARCHAR(30) NOT NULL UNIQUE,
        product_id INT NOT NULL,
        machine_id INT NULL,
        qty INT NOT NULL,
        produced INT NOT NULL DEFAULT 0,
        status VARCHAR(30) NOT NULL DEFAULT 'planned',
        priority VARCHAR(20) NOT NULL DEFAULT 'normal',
        due_date DATE NOT NULL,
        FOREIGN KEY (product_id) REFERENCES products(id)
    ) ENGINE=InnoDB",
    "CREATE TABLE machines (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(80) NOT NULL UNIQUE,
        status VARCHAR(30) NOT NULL DEFAULT 'idle',
        current_order_id INT NULL,
        oee DECIMAL(5,1) NOT NULL DEFAULT 0,
        cycle_time DECIMAL(6,1) NOT NULL DEFAULT 0,
        shots_today INT NOT NULL DEFAULT 0,
        FOREIGN KEY (current_order_id) REFERENCES orders(id)
    ) ENGINE=InnoDB",
    "CREATE TABLE tools (
        id INT AUTO_INCREMENT PRIMARY KEY,
        code VARCHAR(30) NOT NULL UNIQUE,
        name VARCHAR(150) NOT NULL,
        product_id INT NULL,
        machine_id INT NULL,
        cavities INT NOT NULL DEFAULT 1,
        status VARCHAR(30) NOT NULL DEFAULT 'available',
        shots_total INT NOT NULL DEFAULT 0,
        maintenance_due_shots INT NOT NULL DEFAULT 100000,
        last_maintenance DATE NULL,
        FOREIGN KEY (product_id) REFERENCES products(id),
        FOREIGN KEY (machine_id) REFERENCES machines(id)
    ) ENGINE=InnoDB",
    "CREATE TABLE production_entries (
        id INT AUTO_INCREMENT PRIMARY KEY,
        order_id INT NOT NULL,
        good INT NOT NULL DEFAULT 0,
        scrap INT NOT NULL DEFAULT 0,
        reason VARCHAR(30) NOT NULL DEFAULT 'other',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (order_id) REFERENCES orders(id)
    ) ENGINE=InnoDB",
    "CREATE TABLE measurements (
        id INT AUTO_INCREMENT PRIMARY KEY,
        product_id INT NOT NULL,
        characteristic VARCHAR(40) NOT NULL,
        nominal DECIMAL(8,2) NOT NULL,
        tolerance DECIMAL(8,2) NOT NULL,
        measured DECIMAL(8,2) NOT NULL,
        result VARCHAR(10) NOT NULL,
        measured_at DATETIME NOT NULL,
        FOREIGN KEY (product_id) REFERENCES products(id)
    ) ENGINE=InnoDB",
    "CREATE TABLE capa_tickets (
        id INT AUTO_INCREMENT PRIMARY KEY,
        code VARCHAR(30) NOT NULL UNIQUE,
        title VARCHAR(200) NOT NULL,
        product_id INT NULL,
        severity VARCHAR(20) NOT NULL DEFAULT 'medium',
        owner VARCHAR(100) NOT NULL DEFAULT '',
        due_date DATE NULL,
        status VARCHAR(30) NOT NULL DEFAULT 'open',
        FOREIGN KEY (product_id) REFERENCES products(id)
    ) ENGINE=InnoDB",
    "CREATE TABLE maintenance_tasks (
        id INT AUTO_INCREMENT PRIMARY KEY,
        code VARCHAR(30) NOT NULL UNIQUE,
        title VARCHAR(200) NOT NULL,
        machine_id INT NULL,
        tool_id INT NULL,
        type VARCHAR(20) NOT NULL DEFAULT 'preventive',
        due_date DATE NULL,
        assignee VARCHAR(100) NOT NULL DEFAULT '',
        status VARCHAR(30) NOT NULL DEFAULT 'planned',
        FOREIGN KEY (machine_id) REFERENCES machines(id),
        FOREIGN KEY (tool_id) REFERENCES tools(id)
    ) ENGINE=InnoDB",
    "CREATE TABLE machine_oee_history (
        machine_id INT NOT NULL,
        day DATE NOT NULL,
        availability DECIMAL(5,1) NOT NULL,
        performance DECIMAL(5,1) NOT NULL,
        quality DECIMAL(5,1) NOT NULL,
        oee DECIMAL(5,1) NOT NULL,
        PRIMARY KEY (machine_id, day),
        FOREIGN KEY (machine_id) REFERENCES machines(id)
    ) ENGINE=InnoDB",
    "CREATE TABLE downtime_reasons (
        reason_key VARCHAR(120) PRIMARY KEY,
        minutes INT NOT NULL
    ) ENGINE=InnoDB",
    "CREATE TABLE settings (
        setting_key VARCHAR(80) PRIMARY KEY,
        setting_value VARCHAR(255) NOT NULL
    ) ENGINE=InnoDB",
    "CREATE TABLE alerts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        machine_id INT NULL,
        message_key VARCHAR(120) NOT NULL,
        created_at DATETIME NOT NULL,
        FOREIGN KEY (machine_id) REFERENCES machines(id)
    ) ENGINE=InnoDB",
    "CREATE TABLE oee_history (
        day DATE PRIMARY KEY,
        oee DECIMAL(5,1) NOT NULL
    ) ENGINE=InnoDB",
    "CREATE TABLE scrap_reasons (
        reason_key VARCHAR(120) PRIMARY KEY,
        qty INT NOT NULL
    ) ENGINE=InnoDB",
];
foreach ($schema as $sql) {
    $pdo->exec($sql);
}

// Felhasználók — demó jelszó mindenkinél: demo (hash-elve tárolva).
// Az alapértelmezett nyelv felhasználónként rögzített (users.language):
// belépéskor „Alapértelmezett” választással ez érvényesül. A quality
// felhasználó angol alapértelmezésű, a szabály bizonyítására.
$hash = password_hash('demo', PASSWORD_DEFAULT);
$users = [
    ['demo', 'Demo Felhasználó', 'admin', 'hu'],
    ['admin', 'Admin Anna', 'admin', 'hu'],
    ['operator', 'Operátor Ottó', 'operator', 'hu'],
    ['quality', 'Minőség Mária', 'quality', 'en'],
    ['manager', 'Vezető Viktor', 'manager', 'hu'],
];
$stmt = $pdo->prepare('INSERT INTO users (username, display_name, role, language, password_hash) VALUES (?, ?, ?, ?, ?)');
foreach ($users as [$u, $name, $role, $language]) {
    $stmt->execute([$u, $name, $role, $language, $hash]);
}

// Termékek (üzemi törzsadat — nem fordítódik)
$products = [
    ['P-1001', 'Burkolat A típus', 'PP homopolimer', 24.6, 4, 38.5],
    ['P-1002', 'Csatlakozóház B', 'PA6 GF30', 38.9, 8, 12.2],
    ['P-1003', 'Fogaskerék C', 'POM', 19.3, 2, 8.7],
    ['P-1004', 'Tartókonzol D', 'ABS', 27.5, 1, 64.0],
];
$stmt = $pdo->prepare('INSERT INTO products (code, name, material, cycle_time, cavities, weight_g) VALUES (?, ?, ?, ?, ?, ?)');
foreach ($products as $p) {
    $stmt->execute($p);
}

// Rendelések
$today = new DateTimeImmutable('today');
$orders = [
    ['R-2026-101', 1, 12000, 8450, 'in_progress', 'high', '+2 days'],
    ['R-2026-102', 2, 8000, 3100, 'in_progress', 'normal', '+4 days'],
    ['R-2026-103', 3, 25000, 0, 'planned', 'normal', '+6 days'],
    ['R-2026-104', 4, 5000, 5000, 'done', 'low', '-1 days'],
    ['R-2026-105', 1, 15000, 0, 'planned', 'high', '+9 days'],
];
$stmt = $pdo->prepare(
    'INSERT INTO orders (code, product_id, qty, produced, status, priority, due_date) VALUES (?, ?, ?, ?, ?, ?, ?)'
);
foreach ($orders as [$code, $pid, $qty, $produced, $status, $prio, $due]) {
    $stmt->execute([$code, $pid, $qty, $produced, $status, $prio, $today->modify($due)->format('Y-m-d')]);
}

// Gépek
$machines = [
    ['ENGEL 120/1', 'running', 1, 87.4, 24.6, 3120],
    ['ENGEL 220/1', 'running', 2, 81.2, 38.9, 1985],
    ['ENGEL 80/2', 'setup', null, 64.8, 19.3, 640],
    ['DEMAG 100', 'idle', null, 58.1, 27.5, 0],
];
$stmt = $pdo->prepare(
    'INSERT INTO machines (name, status, current_order_id, oee, cycle_time, shots_today) VALUES (?, ?, ?, ?, ?, ?)'
);
foreach ($machines as $m) {
    $stmt->execute($m);
}
$pdo->exec('UPDATE orders SET machine_id = 1 WHERE id = 1');
$pdo->exec('UPDATE orders SET machine_id = 2 WHERE id = 2');

// Figyelmeztetések (kulccsal tárolva, megjelenítés nyelvi fájlból)
$alerts = [
    [3, 'common.alert.tool_change_due', '-35 minutes'],
    [1, 'common.alert.material_low', '-2 hours'],
    [2, 'common.alert.cycle_drift', '-5 hours'],
];
$stmt = $pdo->prepare('INSERT INTO alerts (machine_id, message_key, created_at) VALUES (?, ?, ?)');
foreach ($alerts as [$mid, $key, $when]) {
    $stmt->execute([$mid, $key, (new DateTimeImmutable())->modify($when)->format('Y-m-d H:i:s')]);
}

// OEE elmúlt 7 nap
$stmt = $pdo->prepare('INSERT INTO oee_history (day, oee) VALUES (?, ?)');
foreach ([72.1, 75.8, 69.4, 78.2, 80.5, 76.9, 79.3] as $i => $oee) {
    $stmt->execute([$today->modify('-' . (6 - $i) . ' days')->format('Y-m-d'), $oee]);
}

// Selejt-Pareto
$stmt = $pdo->prepare('INSERT INTO scrap_reasons (reason_key, qty) VALUES (?, ?)');
foreach ([
    ['common.scrap.reason.flash', 142],
    ['common.scrap.reason.short_shot', 98],
    ['common.scrap.reason.dimension', 61],
    ['common.scrap.reason.burn', 37],
    ['common.scrap.reason.other', 19],
] as $row) {
    $stmt->execute($row);
}

// Szerszámok (gépekhez és termékekhez kapcsolva)
$tools = [
    ['SZ-101', 'Burkolat szerszám A', 1, 1, 4, 'in_machine', 184320, 200000, '-42 days'],
    ['SZ-102', 'Csatlakozóház szerszám B', 2, 2, 8, 'in_machine', 96540, 100000, '-18 days'],
    ['SZ-103', 'Fogaskerék szerszám C', 3, null, 2, 'available', 45210, 120000, '-6 days'],
    ['SZ-104', 'Tartókonzol szerszám D', 4, null, 1, 'maintenance', 210870, 200000, '-95 days'],
    ['SZ-105', 'Burkolat szerszám A2 (tartalék)', 1, null, 4, 'available', 12800, 200000, '-3 days'],
    ['SZ-090', 'Régi burkolat szerszám', 1, null, 2, 'retired', 512400, 500000, '-400 days'],
];
$stmt = $pdo->prepare(
    'INSERT INTO tools (code, name, product_id, machine_id, cavities, status, shots_total, maintenance_due_shots, last_maintenance)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
);
foreach ($tools as [$code, $name, $pid, $mid, $cav, $status, $shots, $due, $last]) {
    $stmt->execute([$code, $name, $pid, $mid, $cav, $status, $shots, $due, $today->modify($last)->format('Y-m-d')]);
}

// Gyártási rögzítések (minta)
$stmt = $pdo->prepare(
    'INSERT INTO production_entries (order_id, good, scrap, reason, created_at) VALUES (?, ?, ?, ?, ?)'
);
foreach ([
    [1, 480, 9, 'flash', '-3 hours'],
    [1, 512, 7, 'short_shot', '-1 hours'],
    [2, 390, 5, 'dimension', '-2 hours'],
] as [$oid, $good, $scrap, $reason, $when]) {
    $stmt->execute([$oid, $good, $scrap, $reason, (new DateTimeImmutable())->modify($when)->format('Y-m-d H:i:s')]);
}

// Minőségi mérések (falvastagság SPC-hez + egyéb jellemzők)
$stmt = $pdo->prepare(
    'INSERT INTO measurements (product_id, characteristic, nominal, tolerance, measured, result, measured_at)
     VALUES (?, ?, ?, ?, ?, ?, ?)'
);
$wall = [2.48, 2.51, 2.47, 2.53, 2.50, 2.46, 2.52, 2.49, 2.61, 2.50, 2.48, 2.51];
foreach ($wall as $i => $v) {
    $result = abs($v - 2.50) <= 0.10 ? 'pass' : 'fail';
    $stmt->execute([1, 'wall_thickness', 2.50, 0.10, $v, $result,
        (new DateTimeImmutable())->modify('-' . (count($wall) - $i) . ' hours')->format('Y-m-d H:i:s')]);
}
foreach ([
    [2, 'outer_diameter', 32.00, 0.15, 32.08, 'pass', '-5 hours'],
    [2, 'outer_diameter', 32.00, 0.15, 31.79, 'fail', '-4 hours'],
    [3, 'weight', 8.70, 0.30, 8.82, 'pass', '-3 hours'],
    [4, 'weight', 64.00, 1.50, 63.40, 'pass', '-2 hours'],
] as [$pid, $char, $nom, $tol, $meas, $res, $when]) {
    $stmt->execute([$pid, $char, $nom, $tol, $meas, $res,
        (new DateTimeImmutable())->modify($when)->format('Y-m-d H:i:s')]);
}

// CAPA hibajegyek
$stmt = $pdo->prepare(
    'INSERT INTO capa_tickets (code, title, product_id, severity, owner, due_date, status) VALUES (?, ?, ?, ?, ?, ?, ?)'
);
foreach ([
    ['CAPA-2026-041', 'Sorja növekedés a burkolat A-nál', 1, 'high', 'Minőség Mária', '+5 days', 'investigating'],
    ['CAPA-2026-042', 'Méreteltérés csatlakozóház B-nél', 2, 'medium', 'Operátor Ottó', '+12 days', 'open'],
    ['CAPA-2026-038', 'Beégés nyomok fogaskerék C-nél', 3, 'low', 'Minőség Mária', '-2 days', 'closed'],
] as [$code, $title, $pid, $sev, $owner, $due, $status]) {
    $stmt->execute([$code, $title, $pid, $sev, $owner, $today->modify($due)->format('Y-m-d'), $status]);
}

// Karbantartási feladatok
$stmt = $pdo->prepare(
    'INSERT INTO maintenance_tasks (code, title, machine_id, tool_id, type, due_date, assignee, status)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
);
foreach ([
    ['K-2026-201', 'Hidraulikaolaj csere', 1, null, 'preventive', '+3 days', 'Operátor Ottó', 'planned'],
    ['K-2026-202', 'Szerszám SZ-104 felújítása', null, 4, 'corrective', '-2 days', 'Karbantartó Károly', 'in_progress'],
    ['K-2026-203', 'Biztonsági ellenőrzés', 2, null, 'inspection', '+10 days', 'Minőség Mária', 'planned'],
    ['K-2026-204', 'Hűtőkör tisztítása', 4, null, 'preventive', '-6 days', 'Operátor Ottó', 'planned'],
    ['K-2026-198', 'Fúvóka csere', 3, null, 'corrective', '-9 days', 'Karbantartó Károly', 'done'],
    ['K-2026-205', 'Szerszám SZ-102 karbantartása', null, 2, 'preventive', '+1 days', 'Karbantartó Károly', 'planned'],
] as [$code, $title, $mid, $tid, $type, $due, $assignee, $status]) {
    $stmt->execute([$code, $title, $mid, $tid, $type, $today->modify($due)->format('Y-m-d'), $assignee, $status]);
}

// Gépenkénti OEE 7 napra (összetevőkkel)
$baseOee = [1 => [94.0, 95.5, 97.6], 2 => [90.5, 93.0, 96.4], 3 => [78.0, 88.5, 93.8], 4 => [70.0, 86.0, 96.5]];
$stmt = $pdo->prepare(
    'INSERT INTO machine_oee_history (machine_id, day, availability, performance, quality, oee) VALUES (?, ?, ?, ?, ?, ?)'
);
foreach ($baseOee as $mid => [$a, $perf, $qual]) {
    for ($d = 6; $d >= 0; $d--) {
        $drift = (($mid * 7 + $d * 3) % 5) - 2;
        $av = $a + $drift;
        $pe = $perf + ($drift / 2);
        $qu = $qual;
        $oee = round($av * $pe * $qu / 10000, 1);
        $stmt->execute([$mid, $today->modify("-$d days")->format('Y-m-d'), $av, $pe, $qu, $oee]);
    }
}

// Állásidő-okok
$stmt = $pdo->prepare('INSERT INTO downtime_reasons (reason_key, minutes) VALUES (?, ?)');
foreach ([
    ['reports.reason.changeover', 640],
    ['reports.reason.material_wait', 385],
    ['reports.reason.tool_issue', 270],
    ['reports.reason.quality_check', 180],
    ['reports.reason.unplanned_stop', 145],
] as $row) {
    $stmt->execute($row);
}

// Szervezeti alapbeállítások
$stmt = $pdo->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)');
foreach ([
    ['company_name', 'Syntraiq MES DEMO'],
    ['default_language', 'hu'],
] as $row) {
    $stmt->execute($row);
}

echo "Seed kész: felhasználók, termékek, rendelések, gépek, figyelmeztetések, OEE, selejt.\n";
