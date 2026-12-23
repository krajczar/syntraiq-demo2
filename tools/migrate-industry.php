<?php
declare(strict_types=1);
/**
 * Autóipari + tisztateres modulok táblái és mintaadatai
 * (idempotens migráció, 2026-12-23). Mintaadat csak üres táblába kerül.
 * Használat a szerveren: php tools/migrate-industry.php
 * A seed.php is ezt hívja a törzsadatok betöltése után.
 */

function industry_migrate(PDO $pdo): void
{
    $schema = [
        "CREATE TABLE IF NOT EXISTS material_lots (
            id INT AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(60) NOT NULL UNIQUE,
            item_id INT NULL,
            partner_id INT NULL,
            qty DECIMAL(12,2) NOT NULL DEFAULT 0,
            received_date DATE NOT NULL,
            expiry_date DATE NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'approved',
            FOREIGN KEY (item_id) REFERENCES items(id),
            FOREIGN KEY (partner_id) REFERENCES partners(id)
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS finished_lots (
            id INT AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(60) NOT NULL UNIQUE,
            product_id INT NULL,
            order_id INT NULL,
            partner_id INT NULL,
            qty INT NOT NULL DEFAULT 0,
            status VARCHAR(30) NOT NULL DEFAULT 'in_stock',
            label_code VARCHAR(80) NOT NULL DEFAULT '',
            asn_status VARCHAR(30) NOT NULL DEFAULT 'not_sent',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (product_id) REFERENCES products(id),
            FOREIGN KEY (order_id) REFERENCES orders(id),
            FOREIGN KEY (partner_id) REFERENCES partners(id)
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS lot_genealogy (
            id INT AUTO_INCREMENT PRIMARY KEY,
            finished_lot_id INT NOT NULL,
            material_lot_id INT NOT NULL,
            qty DECIMAL(12,2) NOT NULL DEFAULT 0,
            FOREIGN KEY (finished_lot_id) REFERENCES finished_lots(id),
            FOREIGN KEY (material_lot_id) REFERENCES material_lots(id)
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS ppap_packages (
            id INT AUTO_INCREMENT PRIMARY KEY,
            product_id INT NULL,
            partner_id INT NULL,
            level INT NOT NULL DEFAULT 3,
            apqp_phase INT NOT NULL DEFAULT 4,
            status VARCHAR(30) NOT NULL DEFAULT 'in_progress',
            due_date DATE NULL,
            elements_done INT NOT NULL DEFAULT 0,
            FOREIGN KEY (product_id) REFERENCES products(id),
            FOREIGN KEY (partner_id) REFERENCES partners(id)
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS pfmea_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            product_id INT NULL,
            process_step VARCHAR(120) NOT NULL,
            failure_mode VARCHAR(200) NOT NULL,
            severity INT NOT NULL DEFAULT 5,
            occurrence INT NOT NULL DEFAULT 5,
            detection INT NOT NULL DEFAULT 5,
            action VARCHAR(200) NOT NULL DEFAULT '',
            owner VARCHAR(100) NOT NULL DEFAULT '',
            status VARCHAR(30) NOT NULL DEFAULT 'open',
            FOREIGN KEY (product_id) REFERENCES products(id)
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS control_plan_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            product_id INT NULL,
            characteristic VARCHAR(120) NOT NULL,
            spec VARCHAR(120) NOT NULL DEFAULT '',
            method VARCHAR(120) NOT NULL DEFAULT '',
            frequency VARCHAR(80) NOT NULL DEFAULT '',
            reaction_plan VARCHAR(200) NOT NULL DEFAULT '',
            special_char TINYINT(1) NOT NULL DEFAULT 0,
            FOREIGN KEY (product_id) REFERENCES products(id)
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS msa_studies (
            id INT AUTO_INCREMENT PRIMARY KEY,
            gauge_name VARCHAR(120) NOT NULL,
            characteristic VARCHAR(120) NOT NULL DEFAULT '',
            study_type VARCHAR(30) NOT NULL DEFAULT 'grr',
            grr_percent DECIMAL(6,2) NOT NULL DEFAULT 0,
            ndc INT NOT NULL DEFAULT 0,
            result VARCHAR(30) NOT NULL DEFAULT 'acceptable',
            due_date DATE NULL
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS claims_8d (
            id INT AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(30) NOT NULL UNIQUE,
            partner_id INT NULL,
            product_id INT NULL,
            title VARCHAR(200) NOT NULL,
            step VARCHAR(10) NOT NULL DEFAULT 'D0',
            owner VARCHAR(100) NOT NULL DEFAULT '',
            due_date DATE NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'open',
            FOREIGN KEY (partner_id) REFERENCES partners(id),
            FOREIGN KEY (product_id) REFERENCES products(id)
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS cleanrooms (
            id INT AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(30) NOT NULL UNIQUE,
            name VARCHAR(120) NOT NULL,
            iso_class INT NOT NULL DEFAULT 7,
            temp_min DECIMAL(5,1) NOT NULL DEFAULT 20,
            temp_max DECIMAL(5,1) NOT NULL DEFAULT 24,
            humidity_min DECIMAL(5,1) NOT NULL DEFAULT 30,
            humidity_max DECIMAL(5,1) NOT NULL DEFAULT 60,
            pressure_min DECIMAL(6,1) NOT NULL DEFAULT 5
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS cleanroom_readings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            cleanroom_id INT NOT NULL,
            particles_05 INT NOT NULL DEFAULT 0,
            temperature DECIMAL(5,1) NOT NULL DEFAULT 0,
            humidity DECIMAL(5,1) NOT NULL DEFAULT 0,
            pressure_diff DECIMAL(6,1) NOT NULL DEFAULT 0,
            result VARCHAR(20) NOT NULL DEFAULT 'ok',
            measured_by VARCHAR(100) NOT NULL DEFAULT '',
            measured_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_cr_readings_room_time (cleanroom_id, measured_at),
            FOREIGN KEY (cleanroom_id) REFERENCES cleanrooms(id)
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS cleanroom_entries (
            id INT AUTO_INCREMENT PRIMARY KEY,
            cleanroom_id INT NOT NULL,
            person VARCHAR(100) NOT NULL,
            purpose VARCHAR(120) NOT NULL DEFAULT '',
            gowning_ok TINYINT(1) NOT NULL DEFAULT 1,
            entered_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            exited_at DATETIME NULL,
            FOREIGN KEY (cleanroom_id) REFERENCES cleanrooms(id)
        ) ENGINE=InnoDB",
    ];
    foreach ($schema as $sql) {
        $pdo->exec($sql);
    }

    $count = fn(string $table): int => (int)$pdo->query("SELECT COUNT(*) FROM $table")->fetchColumn();
    $idBy = function (string $table, string $code) use ($pdo): ?int {
        $stmt = $pdo->prepare("SELECT id FROM $table WHERE code = ?");
        $stmt->execute([$code]);
        $id = $stmt->fetchColumn();
        return $id === false ? null : (int)$id;
    };
    $today = new DateTimeImmutable('today');
    $day = fn(string $mod): string => $today->modify($mod)->format('Y-m-d');

    if ($count('material_lots') === 0) {
        $stmt = $pdo->prepare(
            'INSERT INTO material_lots (code, item_id, partner_id, qty, received_date, expiry_date, status)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ([
            ['PP-2026-114', 'A-1001', 'B-001', 3200, '-21 days', '+340 days', 'approved'],
            ['PP-2026-121', 'A-1001', 'B-001', 5000, '-6 days', '+355 days', 'approved'],
            ['PA6-2026-087', 'A-1002', 'B-002', 1000, '-4 days', '+180 days', 'approved'],
            ['POM-2026-052', 'A-1003', 'B-002', 800, '-12 days', '+300 days', 'quarantine'],
            ['ABS-2026-063', 'A-1004', 'B-001', 1200, '-30 days', '+330 days', 'approved'],
        ] as [$code, $item, $partner, $qty, $received, $expiry, $status]) {
            $stmt->execute([$code, $idBy('items', $item), $idBy('partners', $partner), $qty,
                            $day($received), $day($expiry), $status]);
        }
    }
    if ($count('finished_lots') === 0) {
        $stmt = $pdo->prepare(
            'INSERT INTO finished_lots (code, product_id, order_id, partner_id, qty, status, label_code, asn_status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $orderId = function (string $code) use ($pdo): ?int {
            $stmt = $pdo->prepare('SELECT id FROM orders WHERE code = ?');
            $stmt->execute([$code]);
            $id = $stmt->fetchColumn();
            return $id === false ? null : (int)$id;
        };
        foreach ([
            ['FG-2026-1201', 'P-1001', 'R-2026-101', 'V-001', 4200, 'shipped', 'sent', '-2 days'],
            ['FG-2026-1202', 'P-1001', 'R-2026-101', 'V-001', 4250, 'in_stock', 'not_sent', '-1 days'],
            ['FG-2026-1203', 'P-1002', 'R-2026-102', 'V-002', 3100, 'in_stock', 'not_sent', '-12 hours'],
            ['FG-2026-1198', 'P-1004', 'R-2026-104', 'V-001', 5000, 'shipped', 'sent', '-5 days'],
        ] as [$code, $product, $order, $partner, $qty, $status, $asn, $when]) {
            $stmt->execute([$code, $idBy('products', $product), $orderId($order),
                            $idBy('partners', $partner), $qty, $status, 'VDA-' . $code, $asn,
                            (new DateTimeImmutable())->modify($when)->format('Y-m-d H:i:s')]);
        }
        $gen = $pdo->prepare(
            'INSERT INTO lot_genealogy (finished_lot_id, material_lot_id, qty) VALUES (?, ?, ?)'
        );
        foreach ([
            ['FG-2026-1201', 'PP-2026-114', 165],
            ['FG-2026-1202', 'PP-2026-114', 120],
            ['FG-2026-1202', 'PP-2026-121', 45],
            ['FG-2026-1203', 'PA6-2026-087', 42],
            ['FG-2026-1198', 'ABS-2026-063', 320],
        ] as [$finished, $material, $qty]) {
            $gen->execute([$idBy('finished_lots', $finished), $idBy('material_lots', $material), $qty]);
        }
    }
    if ($count('ppap_packages') === 0) {
        $stmt = $pdo->prepare(
            'INSERT INTO ppap_packages (product_id, partner_id, level, apqp_phase, status, due_date, elements_done)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ([
            ['P-1001', 'V-001', 3, 5, 'approved', '-60 days', 18],
            ['P-1002', 'V-002', 3, 4, 'in_progress', '+18 days', 13],
            ['P-1003', 'V-003', 2, 3, 'in_progress', '+35 days', 7],
        ] as [$product, $partner, $level, $phase, $status, $due, $done]) {
            $stmt->execute([$idBy('products', $product), $idBy('partners', $partner),
                            $level, $phase, $status, $day($due), $done]);
        }
    }
    if ($count('pfmea_items') === 0) {
        $stmt = $pdo->prepare(
            'INSERT INTO pfmea_items (product_id, process_step, failure_mode, severity, occurrence, detection, action, owner, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ([
            ['P-1001', 'Fröccsöntés', 'Sorja a választósíkon', 7, 5, 4, 'Záróerő-monitorozás és szerszámkarbantartás sűrítése', 'Minőség Mária', 'open'],
            ['P-1002', 'Fröccsöntés', 'Hiányos töltés (short shot)', 8, 3, 5, 'Üregnyomás-érzékelő beépítése', 'Operátor Ottó', 'open'],
            ['P-1001', 'Csomagolás', 'Hibás címke / sarzskód', 9, 2, 3, 'Vonalkód-ellenőrzés csomagoláskor (poka-yoke)', 'Minőség Mária', 'open'],
            ['P-1003', 'Alapanyag-szárítás', 'Nedves granulátum, buborék', 6, 4, 6, 'Szárító harmatpont-riasztás', 'Karbantartó Károly', 'open'],
        ] as $row) {
            $row[0] = $idBy('products', $row[0]);
            $stmt->execute($row);
        }
    }
    if ($count('control_plan_items') === 0) {
        $stmt = $pdo->prepare(
            'INSERT INTO control_plan_items (product_id, characteristic, spec, method, frequency, reaction_plan, special_char)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ([
            ['P-1001', 'Falvastagság', '2,50 ± 0,10 mm', 'Mikrométer', 'Óránként 5 db', 'Gép megállítása, utolsó jó ellenőrzésig zárolás', 1],
            ['P-1001', 'Sorja', 'Sorjamentes', 'Szemrevételezés', 'Folyamatos', 'Szerszám tisztítása, záróerő ellenőrzése', 0],
            ['P-1002', 'Külső átmérő', '32,00 ± 0,15 mm', 'Tolómérő', '2 óránként 5 db', 'Beállítás módosítása, SPC naplózás', 1],
            ['P-1003', 'Tömeg', '8,70 ± 0,30 g', 'Mérleg', 'Műszakonként 10 db', 'Adagolás ellenőrzése', 0],
        ] as $row) {
            $row[0] = $idBy('products', $row[0]);
            $stmt->execute($row);
        }
    }
    if ($count('msa_studies') === 0) {
        $stmt = $pdo->prepare(
            'INSERT INTO msa_studies (gauge_name, characteristic, study_type, grr_percent, ndc, result, due_date)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ([
            ['Mikrométer M-01', 'Falvastagság', 'grr', 8.4, 14, 'acceptable', '+120 days'],
            ['Tolómérő T-03', 'Külső átmérő', 'grr', 18.9, 7, 'conditional', '+45 days'],
            ['Mérleg S-02', 'Tömeg', 'bias', 4.1, 18, 'acceptable', '+200 days'],
        ] as [$gauge, $char, $type, $grr, $ndc, $result, $due]) {
            $stmt->execute([$gauge, $char, $type, $grr, $ndc, $result, $day($due)]);
        }
    }
    if ($count('claims_8d') === 0) {
        $stmt = $pdo->prepare(
            'INSERT INTO claims_8d (code, partner_id, product_id, title, step, owner, due_date, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ([
            ['8D-2026-007', 'V-001', 'P-1001', 'Sorja a burkolat A választósíkján', 'D4', 'Minőség Mária', '+9 days', 'open'],
            ['8D-2026-005', 'V-002', 'P-1002', 'Méreteltérés csatlakozóház B-nél', 'D6', 'Operátor Ottó', '+16 days', 'open'],
            ['8D-2026-002', 'V-001', 'P-1004', 'Csomagolási sérülés szállításkor', 'D8', 'Minőség Mária', '-20 days', 'closed'],
        ] as [$code, $partner, $product, $title, $step, $owner, $due, $status]) {
            $stmt->execute([$code, $idBy('partners', $partner), $idBy('products', $product),
                            $title, $step, $owner, $day($due), $status]);
        }
    }
    if ($count('cleanrooms') === 0) {
        $stmt = $pdo->prepare(
            'INSERT INTO cleanrooms (code, name, iso_class, temp_min, temp_max, humidity_min, humidity_max, pressure_min)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ([
            ['CR-01', 'Tisztatér 1 – fröccsöntő cella', 7, 20, 24, 30, 60, 5],
            ['CR-02', 'Tisztatér 2 – összeszerelés', 8, 20, 25, 30, 65, 5],
            ['CR-03', 'Tisztatér 3 – csomagolás', 8, 19, 25, 25, 65, 2.5],
        ] as $row) {
            $stmt->execute($row);
        }
        $readings = $pdo->prepare(
            'INSERT INTO cleanroom_readings
                (cleanroom_id, particles_05, temperature, humidity, pressure_diff, result, measured_by, measured_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ([
            ['CR-01', 42000, 21.8, 44, 12.5, 'ok', 'Minőség Mária', '-26 hours'],
            ['CR-01', 98000, 22.1, 46, 11.8, 'ok', 'Minőség Mária', '-14 hours'],
            ['CR-01', 210000, 22.6, 48, 9.4, 'alert', 'Operátor Ottó', '-2 hours'],
            ['CR-02', 640000, 22.4, 50, 8.2, 'ok', 'Minőség Mária', '-20 hours'],
            ['CR-02', 1250000, 23.0, 52, 7.6, 'ok', 'Operátor Ottó', '-6 hours'],
            ['CR-03', 3900000, 24.8, 63, 3.1, 'action', 'Minőség Mária', '-4 hours'],
            ['CR-03', 1500000, 23.9, 58, 4.4, 'alert', 'Operátor Ottó', '-1 hours'],
        ] as [$room, $particles, $temp, $hum, $pressure, $result, $by, $when]) {
            $readings->execute([$idBy('cleanrooms', $room), $particles, $temp, $hum, $pressure,
                                $result, $by,
                                (new DateTimeImmutable())->modify($when)->format('Y-m-d H:i:s')]);
        }
        $entries = $pdo->prepare(
            'INSERT INTO cleanroom_entries (cleanroom_id, person, purpose, gowning_ok, entered_at, exited_at)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        foreach ([
            ['CR-01', 'Operátor Ottó', 'Gyártás indítása', 1, '-3 hours', null],
            ['CR-01', 'Minőség Mária', 'Környezeti mérés', 1, '-2 hours', '-90 minutes'],
            ['CR-02', 'Karbantartó Károly', 'Szűrőellenőrzés', 1, '-5 hours', '-4 hours'],
        ] as [$room, $person, $purpose, $gowning, $entered, $exited]) {
            $entries->execute([$idBy('cleanrooms', $room), $person, $purpose, $gowning,
                               (new DateTimeImmutable())->modify($entered)->format('Y-m-d H:i:s'),
                               $exited ? (new DateTimeImmutable())->modify($exited)->format('Y-m-d H:i:s') : null]);
        }
    }
}

if (PHP_SAPI === 'cli' && realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    define('APP_ROOT', dirname(__DIR__));
    $config = require APP_ROOT . '/config.php';
    $db = $config['db'];
    $pdo = new PDO(
        sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $db['host'], $db['port'], $db['name']),
        $db['user'],
        $db['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    industry_migrate($pdo);
    echo "Autóipari + tisztateres migráció kész.\n";
}
