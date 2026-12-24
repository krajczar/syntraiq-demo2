<?php
declare(strict_types=1);
/**
 * Demó séma és mintaadat betöltése.
 *
 * Kétféleképpen használható:
 * - CLI: php tools/seed.php — a táblákat eldobja és újra létrehozza,
 *   mintaadattal. Csak demó környezetben! Live módban figyelmeztet és
 *   --force-demo nélkül nem fut (a jenci fiókot is törli, utána a
 *   tools/create-superadmin.php hozza létre újra).
 * - Include: syntraiq_seed_demo($pdo, $options) — webes demo-
 *   visszaállítás (FactoryReset::restoreDemo) és a telepítő hívja.
 *   Include esetén nem exitel és nem definiál konstansokat.
 *
 * Opciók:
 * - preserve_system (bool): nem dob el táblát, csak CREATE IF NOT
 *   EXISTS; a settings sorai INSERT IGNORE-ral kerülnek be, így a
 *   meglévő szervezeti beállítások és a jenci fiók megmaradnak.
 *   Feltételezi, hogy az üzleti táblák üresek (a hívó üríti őket).
 * - schema_only (bool): csak séma (iparági táblákkal), mintaadat
 *   nélkül — éles telepítéshez.
 * - app_root (string): alkalmazás gyökere (tokenfájl helye).
 */
function syntraiq_seed_demo(PDO $pdo, array $options = []): void
{
$preserveSystem = (bool)($options['preserve_system'] ?? false);
$schemaOnly = (bool)($options['schema_only'] ?? false);
$appRoot = (string)($options['app_root'] ?? (defined('APP_ROOT') ? APP_ROOT : dirname(__DIR__)));

$schema = [
    'DROP TABLE IF EXISTS lot_genealogy',
    'DROP TABLE IF EXISTS finished_lots',
    'DROP TABLE IF EXISTS material_lots',
    'DROP TABLE IF EXISTS ppap_packages',
    'DROP TABLE IF EXISTS pfmea_items',
    'DROP TABLE IF EXISTS control_plan_items',
    'DROP TABLE IF EXISTS msa_studies',
    'DROP TABLE IF EXISTS claims_8d',
    'DROP TABLE IF EXISTS cleanroom_entries',
    'DROP TABLE IF EXISTS cleanroom_readings',
    'DROP TABLE IF EXISTS cleanrooms',
    'DROP TABLE IF EXISTS sales_orders',
    'DROP TABLE IF EXISTS purchase_orders',
    'DROP TABLE IF EXISTS stock_movements',
    'DROP TABLE IF EXISTS stock',
    'DROP TABLE IF EXISTS items',
    'DROP TABLE IF EXISTS warehouses',
    'DROP TABLE IF EXISTS partners',
    'DROP TABLE IF EXISTS settings',
    'DROP TABLE IF EXISTS downtime_reasons',
    'DROP TABLE IF EXISTS machine_oee_history',
    'DROP TABLE IF EXISTS maintenance_tasks',
    'DROP TABLE IF EXISTS capa_tickets',
    'DROP TABLE IF EXISTS measurements',
    'DROP TABLE IF EXISTS production_entries',
    'DROP TABLE IF EXISTS tools',
    'DROP TABLE IF EXISTS andon_calls',
    'DROP TABLE IF EXISTS alerts',
    'DROP TABLE IF EXISTS oee_history',
    'DROP TABLE IF EXISTS scrap_reasons',
    'DROP TABLE IF EXISTS downtime_events',
    'DROP TABLE IF EXISTS telemetry',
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
        password_hash VARCHAR(255) NOT NULL,
        active TINYINT(1) NOT NULL DEFAULT 1,
        must_change_password TINYINT(1) NOT NULL DEFAULT 0
    ) ENGINE=InnoDB",
    "CREATE TABLE products (
        id INT AUTO_INCREMENT PRIMARY KEY,
        code VARCHAR(30) NOT NULL UNIQUE,
        name VARCHAR(150) NOT NULL,
        material VARCHAR(80) NOT NULL DEFAULT '',
        cycle_time DECIMAL(6,1) NOT NULL DEFAULT 0,
        cavities INT NOT NULL DEFAULT 1,
        weight_g DECIMAL(8,1) NOT NULL DEFAULT 0,
        active TINYINT(1) NOT NULL DEFAULT 1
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
        manufacturer VARCHAR(80) NOT NULL DEFAULT '',
        model VARCHAR(80) NOT NULL DEFAULT '',
        serial_number VARCHAR(80) NOT NULL DEFAULT '',
        status VARCHAR(30) NOT NULL DEFAULT 'idle',
        current_order_id INT NULL,
        oee DECIMAL(5,1) NOT NULL DEFAULT 0,
        cycle_time DECIMAL(6,1) NOT NULL DEFAULT 0,
        shots_today INT NOT NULL DEFAULT 0,
        api_token_hash CHAR(64) NULL,
        last_seen_at DATETIME NULL,
        active TINYINT(1) NOT NULL DEFAULT 1,
        UNIQUE KEY uq_machines_token (api_token_hash),
        FOREIGN KEY (current_order_id) REFERENCES orders(id)
    ) ENGINE=InnoDB",
    "CREATE TABLE telemetry (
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
        active TINYINT(1) NOT NULL DEFAULT 1,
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
    "CREATE TABLE andon_calls (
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
    ) ENGINE=InnoDB",
    "CREATE TABLE oee_history (
        day DATE PRIMARY KEY,
        oee DECIMAL(5,1) NOT NULL
    ) ENGINE=InnoDB",
    "CREATE TABLE scrap_reasons (
        reason_key VARCHAR(120) PRIMARY KEY,
        qty INT NOT NULL
    ) ENGINE=InnoDB",
    // --- ERP (második kör) ---
    "CREATE TABLE partners (
        id INT AUTO_INCREMENT PRIMARY KEY,
        code VARCHAR(30) NOT NULL UNIQUE,
        name VARCHAR(150) NOT NULL,
        type VARCHAR(20) NOT NULL DEFAULT 'customer',
        contact VARCHAR(100) NOT NULL DEFAULT '',
        email VARCHAR(120) NOT NULL DEFAULT '',
        phone VARCHAR(40) NOT NULL DEFAULT '',
        city VARCHAR(80) NOT NULL DEFAULT '',
        payment_terms INT NOT NULL DEFAULT 30,
        active TINYINT(1) NOT NULL DEFAULT 1
    ) ENGINE=InnoDB",
    "CREATE TABLE warehouses (
        id INT AUTO_INCREMENT PRIMARY KEY,
        code VARCHAR(30) NOT NULL UNIQUE,
        name VARCHAR(120) NOT NULL,
        location VARCHAR(120) NOT NULL DEFAULT '',
        capacity_pallets INT NOT NULL DEFAULT 0,
        active TINYINT(1) NOT NULL DEFAULT 1
    ) ENGINE=InnoDB",
    "CREATE TABLE items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        code VARCHAR(30) NOT NULL UNIQUE,
        name VARCHAR(150) NOT NULL,
        category VARCHAR(30) NOT NULL DEFAULT 'raw_material',
        unit VARCHAR(10) NOT NULL DEFAULT 'kg',
        product_id INT NULL,
        min_stock DECIMAL(12,2) NOT NULL DEFAULT 0,
        unit_price DECIMAL(12,2) NOT NULL DEFAULT 0,
        active TINYINT(1) NOT NULL DEFAULT 1,
        FOREIGN KEY (product_id) REFERENCES products(id)
    ) ENGINE=InnoDB",
    "CREATE TABLE stock (
        item_id INT NOT NULL,
        warehouse_id INT NOT NULL,
        qty DECIMAL(12,2) NOT NULL DEFAULT 0,
        PRIMARY KEY (item_id, warehouse_id),
        FOREIGN KEY (item_id) REFERENCES items(id),
        FOREIGN KEY (warehouse_id) REFERENCES warehouses(id)
    ) ENGINE=InnoDB",
    "CREATE TABLE stock_movements (
        id INT AUTO_INCREMENT PRIMARY KEY,
        item_id INT NOT NULL,
        warehouse_id INT NOT NULL,
        qty DECIMAL(12,2) NOT NULL,
        type VARCHAR(20) NOT NULL DEFAULT 'receipt',
        ref VARCHAR(60) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (item_id) REFERENCES items(id),
        FOREIGN KEY (warehouse_id) REFERENCES warehouses(id)
    ) ENGINE=InnoDB",
    "CREATE TABLE purchase_orders (
        id INT AUTO_INCREMENT PRIMARY KEY,
        code VARCHAR(30) NOT NULL UNIQUE,
        partner_id INT NOT NULL,
        item_id INT NOT NULL,
        qty DECIMAL(12,2) NOT NULL,
        received DECIMAL(12,2) NOT NULL DEFAULT 0,
        unit_price DECIMAL(12,2) NOT NULL DEFAULT 0,
        status VARCHAR(30) NOT NULL DEFAULT 'ordered',
        ordered_date DATE NOT NULL,
        due_date DATE NOT NULL,
        FOREIGN KEY (partner_id) REFERENCES partners(id),
        FOREIGN KEY (item_id) REFERENCES items(id)
    ) ENGINE=InnoDB",
    "CREATE TABLE sales_orders (
        id INT AUTO_INCREMENT PRIMARY KEY,
        code VARCHAR(30) NOT NULL UNIQUE,
        partner_id INT NOT NULL,
        product_id INT NOT NULL,
        production_order_id INT NULL,
        qty INT NOT NULL,
        delivered INT NOT NULL DEFAULT 0,
        unit_price DECIMAL(12,2) NOT NULL DEFAULT 0,
        status VARCHAR(30) NOT NULL DEFAULT 'confirmed',
        due_date DATE NOT NULL,
        FOREIGN KEY (partner_id) REFERENCES partners(id),
        FOREIGN KEY (product_id) REFERENCES products(id),
        FOREIGN KEY (production_order_id) REFERENCES orders(id)
    ) ENGINE=InnoDB",
];
foreach ($schema as $sql) {
    if ($preserveSystem) {
        // Megőrző mód: semmit nem dobunk el (settings, jenci, audit marad),
        // a hiányzó táblák létrejönnek.
        if (str_starts_with($sql, 'DROP TABLE')) {
            continue;
        }
        $sql = str_replace('CREATE TABLE ', 'CREATE TABLE IF NOT EXISTS ', $sql);
    }
    $pdo->exec($sql);
}

if ($schemaOnly) {
    // Éles telepítés: iparági táblák sémája is kell, mintaadat nem.
    if (!class_exists('Industry', false)) {
        require $appRoot . '/src/Industry.php';
    }
    if (!function_exists('industry_migrate')) {
        require $appRoot . '/tools/migrate-industry.php';
    }
    industry_migrate($pdo, false);
    if (!function_exists('auto_extensions_migrate')) {
        require $appRoot . '/tools/migrate-auto-extensions.php';
    }
    if (!function_exists('clean_extensions_migrate')) {
        require $appRoot . '/tools/migrate-clean-extensions.php';
    }
    if (!function_exists('system_migrate')) {
        require $appRoot . '/tools/migrate-system.php';
    }
    if (!function_exists('oee_migrate')) {
        require $appRoot . '/tools/migrate-oee.php';
    }
    auto_extensions_migrate($pdo, false);
    clean_extensions_migrate($pdo, false);
    oee_migrate($pdo, false);
    system_migrate($pdo);
    return;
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
    ['maintenance', 'Karbantartó Károly', 'maintenance', 'hu'],
    ['viewer', 'Néző Nóra', 'viewer', 'hu'],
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
    ['ENGEL 120/1', 'ENGEL', 'victory 120', 'EN-120-0417', 'running', 1, 87.4, 24.6, 3120],
    ['ENGEL 220/1', 'ENGEL', 'duo 220', 'EN-220-1180', 'running', 2, 81.2, 41.2, 1985],
    ['ENGEL 80/2', 'ENGEL', 'e-mac 80', 'EN-80-2291', 'setup', null, 64.8, 19.3, 640],
    ['DEMAG 100', 'Demag', 'Systec 100', 'DM-100-0873', 'idle', null, 58.1, 27.5, 0],
];
$stmt = $pdo->prepare(
    'INSERT INTO machines (name, manufacturer, model, serial_number, status, current_order_id, oee, cycle_time, shots_today)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
);
foreach ($machines as $m) {
    $stmt->execute($m);
}
// Adatfrissesség mintája az Andon táblához (telemetria utolsó jelentése)
$pdo->exec("UPDATE machines SET last_seen_at = DATE_SUB(NOW(), INTERVAL 2 MINUTE) WHERE status = 'running'");
$pdo->exec("UPDATE machines SET last_seen_at = DATE_SUB(NOW(), INTERVAL 18 MINUTE) WHERE status = 'setup'");

// Gépi API-tokenek: nyers érték csak storage/machine-tokens.txt (600),
// adatbázisba kizárólag SHA-256 hash kerül.
$tokenLines = [];
$updToken = $pdo->prepare('UPDATE machines SET api_token_hash = ? WHERE id = ?');
foreach ($pdo->query('SELECT id, name FROM machines ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) as $m) {
    $token = bin2hex(random_bytes(24));
    $updToken->execute([hash('sha256', $token), $m['id']]);
    $tokenLines[] = $m['name'] . "\t" . $token;
}
$tokenFile = $appRoot . '/storage/machine-tokens.txt';
@mkdir(dirname($tokenFile), 0775, true);
file_put_contents($tokenFile, implode("\n", $tokenLines) . "\n", LOCK_EX);
chmod($tokenFile, 0600);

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

// Andon minta hívások (egy nyitott, egy nyugtázott)
$stmt = $pdo->prepare(
    'INSERT INTO andon_calls (machine_id, type, status, created_by, created_at, acknowledged_at) VALUES (?, ?, ?, ?, ?, ?)'
);
$stmt->execute([3, 'maintenance', 'open', 'Operátor Ottó',
    (new DateTimeImmutable())->modify('-18 minutes')->format('Y-m-d H:i:s'), null]);
$stmt->execute([1, 'material', 'acknowledged', 'Operátor Ottó',
    (new DateTimeImmutable())->modify('-42 minutes')->format('Y-m-d H:i:s'),
    (new DateTimeImmutable())->modify('-35 minutes')->format('Y-m-d H:i:s')]);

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

// Szervezeti alapbeállítások. Megőrző módban a meglévő értékek maradnak.
$stmt = $pdo->prepare(
    ($preserveSystem ? 'INSERT IGNORE' : 'INSERT')
    . ' INTO settings (setting_key, setting_value) VALUES (?, ?)'
);
foreach ([
    ['company_name', 'Syntraiq MES DEMO'],
    ['default_language', 'hu'],
    ['app_mode', 'demo'],
] as $row) {
    $stmt->execute($row);
}

// --- ERP mintaadat ---
// Partnerek (üzemi törzsadat — a nevek nem fordítódnak)
$partners = [
    ['V-001', 'AutoPlast Kft.', 'customer', 'Nagy Péter', 'peter.nagy@autoplast.example', '+36 30 555 0101', 'Győr', 30],
    ['V-002', 'ElectroHouse Zrt.', 'customer', 'Kiss Anna', 'anna.kiss@electrohouse.example', '+36 20 555 0102', 'Budapest', 45],
    ['V-003', 'MedTech GmbH', 'customer', 'Julia Weber', 'j.weber@medtech.example', '+49 89 555 0103', 'München', 30],
    ['B-001', 'PolimerTrade Kft.', 'supplier', 'Szabó Gábor', 'gabor.szabo@polimertrade.example', '+36 30 555 0201', 'Tiszaújváros', 30],
    ['B-002', 'GranulatPro s.r.o.', 'supplier', 'Tomáš Novák', 't.novak@granulatpro.example', '+421 2 555 0202', 'Bratislava', 14],
    ['B-003', 'PackBox Kft.', 'supplier', 'Tóth Réka', 'reka.toth@packbox.example', '+36 70 555 0203', 'Székesfehérvár', 30],
    ['VB-001', 'Recycling Center Kft.', 'both', 'Farkas László', 'laszlo.farkas@recycling.example', '+36 30 555 0301', 'Miskolc', 21],
];
$stmt = $pdo->prepare(
    'INSERT INTO partners (code, name, type, contact, email, phone, city, payment_terms) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
);
foreach ($partners as $p) {
    $stmt->execute($p);
}

// Raktárak
$warehouses = [
    ['RA-01', 'Alapanyag raktár', 'A csarnok', 420],
    ['RA-02', 'Készáru raktár', 'B csarnok', 650],
    ['RA-03', 'Csomagolóanyag raktár', 'B csarnok, galéria', 180],
];
$stmt = $pdo->prepare('INSERT INTO warehouses (code, name, location, capacity_pallets) VALUES (?, ?, ?, ?)');
foreach ($warehouses as $w) {
    $stmt->execute($w);
}

// Cikkek: alapanyagok a termékek anyagához, csomagolóanyag, késztermékek
$items = [
    ['A-1001', 'PP homopolimer granulátum', 'raw_material', 'kg', null, 2000, 1.85],
    ['A-1002', 'PA6 GF30 granulátum', 'raw_material', 'kg', null, 800, 3.40],
    ['A-1003', 'POM granulátum', 'raw_material', 'kg', null, 500, 2.95],
    ['A-1004', 'ABS granulátum', 'raw_material', 'kg', null, 600, 2.60],
    ['A-2001', 'Fekete mesterkeverék', 'raw_material', 'kg', null, 150, 4.20],
    ['C-3001', 'Kartondoboz 600x400', 'packaging', 'pcs', null, 1000, 0.85],
    ['C-3002', 'PE zsák 50 l', 'packaging', 'pcs', null, 500, 0.22],
    ['C-3003', 'Raklap EUR', 'packaging', 'pcs', null, 200, 9.50],
    ['K-1001', 'Burkolat A típus (késztermék)', 'finished', 'pcs', 1, 3000, 1.45],
    ['K-1002', 'Csatlakozóház B (késztermék)', 'finished', 'pcs', 2, 2000, 0.92],
    ['K-1003', 'Fogaskerék C (késztermék)', 'finished', 'pcs', 3, 5000, 0.68],
    ['K-1004', 'Tartókonzol D (késztermék)', 'finished', 'pcs', 4, 1000, 2.30],
];
$stmt = $pdo->prepare(
    'INSERT INTO items (code, name, category, unit, product_id, min_stock, unit_price) VALUES (?, ?, ?, ?, ?, ?, ?)'
);
foreach ($items as $i) {
    $stmt->execute($i);
}

// Készletek raktáranként (néhány cikk minimum alatt, a jelölés bemutatására)
$stock = [
    [1, 1, 8450], [2, 1, 620], [3, 1, 1180], [4, 1, 940], [5, 1, 96],
    [6, 3, 4200], [7, 3, 860], [8, 2, 145], [8, 3, 60],
    [9, 2, 9200], [10, 2, 3400], [11, 2, 4100], [12, 2, 1750],
];
$stmt = $pdo->prepare('INSERT INTO stock (item_id, warehouse_id, qty) VALUES (?, ?, ?)');
foreach ($stock as $s) {
    $stmt->execute($s);
}

// Készletmozgások
$stmt = $pdo->prepare(
    'INSERT INTO stock_movements (item_id, warehouse_id, qty, type, ref, created_at) VALUES (?, ?, ?, ?, ?, ?)'
);
foreach ([
    [1, 1, 5000, 'receipt', 'BE-2026-118', '-6 days'],
    [1, 1, -1240, 'issue', 'R-2026-101', '-2 days'],
    [2, 1, 1000, 'receipt', 'BE-2026-121', '-4 days'],
    [2, 1, -380, 'issue', 'R-2026-102', '-1 days'],
    [9, 2, 8450, 'production', 'R-2026-101', '-1 days'],
    [10, 2, 3100, 'production', 'R-2026-102', '-12 hours'],
    [6, 3, -320, 'issue', 'SZ-2026-077', '-3 hours'],
    [5, 1, -54, 'issue', 'R-2026-101', '-5 hours'],
    [8, 2, 80, 'receipt', 'BE-2026-124', '-8 hours'],
] as [$item, $wh, $qty, $type, $ref, $when]) {
    $stmt->execute([$item, $wh, $qty, $type, $ref,
        (new DateTimeImmutable())->modify($when)->format('Y-m-d H:i:s')]);
}

// Beszerzési rendelések
$stmt = $pdo->prepare(
    'INSERT INTO purchase_orders (code, partner_id, item_id, qty, received, unit_price, status, ordered_date, due_date)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
);
foreach ([
    ['BE-2026-118', 4, 1, 5000, 5000, 1.82, 'received', '-12 days', '-6 days'],
    ['BE-2026-121', 5, 2, 1000, 1000, 3.35, 'received', '-9 days', '-4 days'],
    ['BE-2026-125', 4, 5, 300, 0, 4.15, 'ordered', '-1 days', '+4 days'],
    ['BE-2026-126', 6, 6, 6000, 2500, 0.82, 'partially_received', '-5 days', '+2 days'],
    ['BE-2026-127', 5, 3, 800, 0, 2.90, 'ordered', 'today', '+7 days'],
    ['BE-2026-128', 4, 4, 1200, 0, 2.55, 'draft', 'today', '+10 days'],
] as [$code, $partner, $item, $qty, $received, $price, $status, $ordered, $due]) {
    $stmt->execute([$code, $partner, $item, $qty, $received, $price, $status,
        $today->modify($ordered)->format('Y-m-d'), $today->modify($due)->format('Y-m-d')]);
}

// Értékesítési rendelések (gyártási rendelésekhez kapcsolva, ahol értelmes)
$stmt = $pdo->prepare(
    'INSERT INTO sales_orders (code, partner_id, product_id, production_order_id, qty, delivered, unit_price, status, due_date)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
);
foreach ([
    ['VE-2026-301', 1, 1, 1, 12000, 0, 1.45, 'in_production', '+3 days'],
    ['VE-2026-302', 2, 2, 2, 8000, 0, 0.92, 'in_production', '+5 days'],
    ['VE-2026-303', 3, 3, 3, 25000, 0, 0.68, 'confirmed', '+8 days'],
    ['VE-2026-298', 1, 4, 4, 5000, 5000, 2.30, 'delivered', '-1 days'],
    ['VE-2026-304', 1, 1, 5, 15000, 0, 1.45, 'confirmed', '+11 days'],
    ['VE-2026-305', 3, 2, null, 6000, 2500, 0.95, 'shipped', '+1 days'],
] as [$code, $partner, $product, $prodOrder, $qty, $delivered, $price, $status, $due]) {
    $stmt->execute([$code, $partner, $product, $prodOrder, $qty, $delivered, $price, $status,
        $today->modify($due)->format('Y-m-d')]);
}

if (!class_exists('Industry', false)) {
    require $appRoot . '/src/Industry.php';
}
if (!function_exists('industry_migrate')) {
    require $appRoot . '/tools/migrate-industry.php';
}
// Kifejezetten mintaadattal: demó-seednél ez a cél, akkor is, ha a
// settingsben még live mód szerepel (demo-visszaállítás közben).
industry_migrate($pdo, true);
if (!function_exists('auto_extensions_migrate')) {
    require $appRoot . '/tools/migrate-auto-extensions.php';
}
if (!function_exists('clean_extensions_migrate')) {
    require $appRoot . '/tools/migrate-clean-extensions.php';
}
if (!function_exists('system_migrate')) {
    require $appRoot . '/tools/migrate-system.php';
}
auto_extensions_migrate($pdo, true);
clean_extensions_migrate($pdo, true);
if (!function_exists('oee_migrate')) {
    require $appRoot . '/tools/migrate-oee.php';
}
oee_migrate($pdo, true);
system_migrate($pdo);
}

// --- CLI belépési pont (include esetén nem fut) ---
if (PHP_SAPI === 'cli' && realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    if (!defined('APP_ROOT')) {
        define('APP_ROOT', dirname(__DIR__));
    }
    $configFile = APP_ROOT . '/config.php';
    $config = require is_file($configFile) ? $configFile : APP_ROOT . '/config.example.php';
    $db = $config['db'];
    $forceDemo = in_array('--force-demo', $argv ?? [], true);

    $pdo = new PDO(
        sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $db['host'], $db['port']),
        $db['user'],
        $db['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    // Live mód védelme: éles adatot CLI-seeddel véletlenül ne írjunk felül.
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
         WHERE TABLE_SCHEMA = :db AND TABLE_NAME = \'settings\''
    );
    $stmt->execute(['db' => $db['name']]);
    if ((int)$stmt->fetchColumn() > 0) {
        $stmt = $pdo->prepare(
            'SELECT setting_value FROM `' . str_replace('`', '``', (string)$db['name'])
            . '`.settings WHERE setting_key = \'app_mode\''
        );
        $stmt->execute();
        if ($stmt->fetchColumn() === 'live' && !$forceDemo) {
            fwrite(STDERR, "FIGYELEM: a rendszer LIVE (éles) módban van. A seed minden "
                . "üzleti adatot és a jenci fiókot is törölné.\n"
                . "Ha valóban demó mintaadatot akarsz, futtasd így: php tools/seed.php --force-demo\n"
                . "Éles adat nullázásához a felület veszélyzónája vagy a tools/factory-reset.php való (mentéssel).\n");
            exit(2);
        }
    }

    echo "FIGYELEM: a seed eldobja és újra létrehozza a táblákat mintaadattal; a jenci fiók is törlődik.\n";
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$db['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_hungarian_ci");
    $pdo->exec("USE `{$db['name']}`");
    syntraiq_seed_demo($pdo);

    require_once APP_ROOT . '/src/SystemMode.php';
    SystemMode::setMode($pdo, SystemMode::DEMO, 'cli-seed');
    SystemMode::audit($pdo, 'seed_cli', 'cli-seed');
    echo "Seed kész (demo mód): felhasználók, termékek, rendelések, gépek, figyelmeztetések, OEE, selejt, ERP (partnerek, raktárak, cikkek, készlet, beszerzés, értékesítés).\n";
    echo "A jenci szuperadminhoz: php tools/create-superadmin.php\n";
}
