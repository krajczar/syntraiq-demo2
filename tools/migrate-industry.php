<?php
declare(strict_types=1);
/**
 * Autóipari + tisztateres modulok táblái és mintaadatai
 * (idempotens migráció, 2026-12-23). Mintaadat csak üres táblába kerül.
 * Használat a szerveren: php tools/migrate-industry.php
 * A seed.php is ezt hívja a törzsadatok betöltése után.
 *
 * Rendszer-mód: live (éles) módban a migráció csak sémát hoz létre,
 * mintaadatot nem tölt vissza — különben egy frissítés a nullázott
 * éles rendszerbe demó adatot vinne. A $withSampleData paraméterrel
 * a hívó felülírhatja (a demó-seed kifejezetten true-t ad).
 */

function industry_migrate(PDO $pdo, ?bool $withSampleData = null): void
{
    if ($withSampleData === null) {
        $withSampleData = true;
        try {
            $stmt = $pdo->prepare(
                "SELECT setting_value FROM settings WHERE setting_key = 'app_mode'"
            );
            $stmt->execute();
            $withSampleData = $stmt->fetchColumn() !== 'live';
        } catch (PDOException) {
            // Nincs settings tábla (telepítés előtt): demó alapértelmezés.
            $withSampleData = true;
        }
    }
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
    if (!$withSampleData) {
        // Live mód: minden mintaadat-blokk „nem üres táblát” lát, így csak
        // a séma (CREATE TABLE IF NOT EXISTS) fut le, adat nem kerül be.
        $count = fn(string $table): int => 1;
    }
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

    // --- Második kör (2026-12-23): FAI, scorecard, kompetencia,
    //     nyilatkozatok, line clearance, tisztítás-napló ---
    $schema2 = [
        "CREATE TABLE IF NOT EXISTS fai_reports (
            id INT AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(30) NOT NULL UNIQUE,
            product_id INT NULL,
            inspector VARCHAR(100) NOT NULL DEFAULT '',
            status VARCHAR(30) NOT NULL DEFAULT 'draft',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (product_id) REFERENCES products(id)
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS fai_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            fai_id INT NOT NULL,
            control_plan_item_id INT NULL,
            characteristic VARCHAR(120) NOT NULL,
            spec VARCHAR(120) NOT NULL DEFAULT '',
            nominal DECIMAL(12,4) NULL,
            lower_limit DECIMAL(12,4) NULL,
            upper_limit DECIMAL(12,4) NULL,
            measured DECIMAL(12,4) NULL,
            deviation DECIMAL(12,4) NULL,
            result VARCHAR(20) NOT NULL DEFAULT 'pending',
            FOREIGN KEY (fai_id) REFERENCES fai_reports(id),
            FOREIGN KEY (control_plan_item_id) REFERENCES control_plan_items(id)
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS supplier_inspections (
            id INT AUTO_INCREMENT PRIMARY KEY,
            partner_id INT NULL,
            item_id INT NULL,
            lot_code VARCHAR(60) NOT NULL DEFAULT '',
            received_qty INT NOT NULL DEFAULT 0,
            inspected_qty INT NOT NULL DEFAULT 0,
            defective_qty INT NOT NULL DEFAULT 0,
            result VARCHAR(30) NOT NULL DEFAULT 'accepted',
            inspector VARCHAR(100) NOT NULL DEFAULT '',
            inspected_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (partner_id) REFERENCES partners(id),
            FOREIGN KEY (item_id) REFERENCES items(id)
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS competencies (
            id INT AUTO_INCREMENT PRIMARY KEY,
            person VARCHAR(100) NOT NULL,
            skill VARCHAR(150) NOT NULL,
            machine_id INT NULL,
            level INT NOT NULL DEFAULT 1,
            expires_date DATE NULL,
            trainer VARCHAR(100) NOT NULL DEFAULT '',
            FOREIGN KEY (machine_id) REFERENCES machines(id)
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS declarations (
            id INT AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(40) NOT NULL UNIQUE,
            title VARCHAR(200) NOT NULL,
            type VARCHAR(40) NOT NULL DEFAULT 'material',
            partner_id INT NULL,
            product_id INT NULL,
            issued_date DATE NULL,
            expires_date DATE NULL,
            FOREIGN KEY (partner_id) REFERENCES partners(id),
            FOREIGN KEY (product_id) REFERENCES products(id)
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS line_clearances (
            id INT AUTO_INCREMENT PRIMARY KEY,
            cleanroom_id INT NULL,
            machine_id INT NULL,
            from_product VARCHAR(120) NOT NULL DEFAULT '',
            to_product VARCHAR(120) NOT NULL DEFAULT '',
            prev_removed TINYINT(1) NOT NULL DEFAULT 0,
            docs_updated TINYINT(1) NOT NULL DEFAULT 0,
            labels_removed TINYINT(1) NOT NULL DEFAULT 0,
            material_cleared TINYINT(1) NOT NULL DEFAULT 0,
            cleaning_done TINYINT(1) NOT NULL DEFAULT 0,
            performed_by VARCHAR(100) NOT NULL DEFAULT '',
            verified_by VARCHAR(100) NOT NULL DEFAULT '',
            verified_at DATETIME NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'pending',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (cleanroom_id) REFERENCES cleanrooms(id),
            FOREIGN KEY (machine_id) REFERENCES machines(id)
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS cleaning_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            cleanroom_id INT NULL,
            method VARCHAR(150) NOT NULL DEFAULT '',
            agent VARCHAR(120) NOT NULL DEFAULT '',
            performed_by VARCHAR(100) NOT NULL DEFAULT '',
            verified_by VARCHAR(100) NOT NULL DEFAULT '',
            cleaned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            next_due_date DATE NULL,
            FOREIGN KEY (cleanroom_id) REFERENCES cleanrooms(id)
        ) ENGINE=InnoDB",
    ];
    foreach ($schema2 as $sql) {
        $pdo->exec($sql);
    }

    if ($count('fai_reports') === 0 && $count('control_plan_items') > 0) {
        $fai = $pdo->prepare(
            'INSERT INTO fai_reports (code, product_id, inspector, status, created_at) VALUES (?, ?, ?, ?, ?)'
        );
        $fai->execute(['FAI-2026-0001', $idBy('products', 'P-1001'), 'Minőség Mária', 'approved',
                       (new DateTimeImmutable())->modify('-9 days')->format('Y-m-d H:i:s')]);
        $faiId = (int)$pdo->lastInsertId();
        $cpStmt = $pdo->prepare('SELECT * FROM control_plan_items WHERE product_id = ? ORDER BY id');
        $cpStmt->execute([$idBy('products', 'P-1001')]);
        $itemStmt = $pdo->prepare(
            'INSERT INTO fai_items (fai_id, control_plan_item_id, characteristic, spec, nominal, lower_limit, upper_limit, measured, deviation, result)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $measuredDemo = [2.53, null];
        foreach ($cpStmt->fetchAll() as $i => $cp) {
            [$nominal, $lo, $hi] = Industry::parseSpec((string)$cp['spec']);
            $measured = $measuredDemo[$i] ?? null;
            $result = $measured !== null && $lo !== null
                ? ($measured >= $lo && $measured <= $hi ? 'pass' : 'fail') : 'pass';
            $itemStmt->execute([$faiId, (int)$cp['id'], $cp['characteristic'], $cp['spec'],
                                $nominal, $lo, $hi, $measured,
                                $measured !== null && $nominal !== null ? $measured - $nominal : null,
                                $result]);
        }
    }
    if ($count('supplier_inspections') === 0) {
        $stmt = $pdo->prepare(
            'INSERT INTO supplier_inspections
                (partner_id, item_id, lot_code, received_qty, inspected_qty, defective_qty, result, inspector, inspected_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ([
            ['B-001', 'A-1001', 'PP-2026-114', 3200, 320, 0, 'accepted', '-21 days'],
            ['B-001', 'A-1001', 'PP-2026-121', 5000, 500, 1, 'conditional', '-6 days'],
            ['B-001', 'A-1004', 'ABS-2026-063', 1200, 200, 0, 'accepted', '-30 days'],
            ['B-002', 'A-1002', 'PA6-2026-087', 1000, 200, 0, 'accepted', '-4 days'],
            ['B-002', 'A-1003', 'POM-2026-052', 800, 200, 9, 'rejected', '-12 days'],
        ] as [$partner, $item, $lot, $received, $inspected, $defective, $result, $when]) {
            $stmt->execute([$idBy('partners', $partner), $idBy('items', $item), $lot,
                            $received, $inspected, $defective, $result, 'Minőség Mária',
                            (new DateTimeImmutable())->modify($when)->format('Y-m-d H:i:s')]);
        }
    }
    if ($count('competencies') === 0) {
        $machineId = function (string $name) use ($pdo): ?int {
            $stmt = $pdo->prepare('SELECT id FROM machines WHERE name = ?');
            $stmt->execute([$name]);
            $id = $stmt->fetchColumn();
            return $id === false ? null : (int)$id;
        };
        $stmt = $pdo->prepare(
            'INSERT INTO competencies (person, skill, machine_id, level, expires_date, trainer)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        foreach ([
            ['Operátor Ottó', 'Fröccsöntés, beállítás', 'ENGEL 120/1', 4, '+300 days', 'Minőség Mária'],
            ['Operátor Ottó', 'Tisztateres öltözködés', null, 3, '+20 days', 'Minőség Mária'],
            ['Karbantartó Károly', 'Szerszámcsere', 'ENGEL 220/1', 3, '+180 days', 'Minőség Mária'],
            ['Új Kolléga', 'Fröccsöntés, felügyelettel', 'ENGEL 120/1', 2, '+90 days', 'Operátor Ottó'],
            ['Régi Kolléga', 'Csomagolás, címkézés', null, 3, '-15 days', 'Minőség Mária'],
        ] as [$person, $skill, $machine, $level, $expires, $trainer]) {
            $stmt->execute([$person, $skill, $machine ? $machineId($machine) : null,
                            $level, $day($expires), $trainer]);
        }
    }
    if ($count('declarations') === 0) {
        $stmt = $pdo->prepare(
            'INSERT INTO declarations (code, title, type, partner_id, product_id, issued_date, expires_date)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ([
            ['DECL-2026-01', 'REACH SVHC nyilatkozat – PP alapanyag', 'reach', 'B-001', null, '-200 days', '+165 days'],
            ['DECL-2026-02', 'RoHS megfelelőségi nyilatkozat – burkolat A', 'rohs', null, 'P-1001', '-300 days', '+40 days'],
            ['DECL-2026-03', 'IMDS anyagadatlap – csatlakozóház B', 'imds', null, 'P-1002', '-120 days', '+245 days'],
            ['DECL-2025-09', 'Konfliktusásvány nyilatkozat', 'conflict', 'B-002', null, '-400 days', '-35 days'],
        ] as [$code, $title, $type, $partner, $product, $issued, $expires]) {
            $stmt->execute([$code, $title, $type,
                            $partner ? $idBy('partners', $partner) : null,
                            $product ? $idBy('products', $product) : null,
                            $day($issued), $day($expires)]);
        }
    }
    if ($count('line_clearances') === 0) {
        $stmt = $pdo->prepare(
            'INSERT INTO line_clearances
                (cleanroom_id, from_product, to_product, prev_removed, docs_updated, labels_removed,
                 material_cleared, cleaning_done, performed_by, verified_by, verified_at, status, created_at)
             VALUES (?, ?, ?, 1, 1, 1, 1, 1, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$idBy('cleanrooms', 'CR-01'), 'Burkolat A', 'Csatlakozóház B',
                        'Operátor Ottó', 'Minőség Mária',
                        (new DateTimeImmutable())->modify('-3 hours')->format('Y-m-d H:i:s'),
                        'approved',
                        (new DateTimeImmutable())->modify('-4 hours')->format('Y-m-d H:i:s')]);
    }
    if ($count('cleaning_logs') === 0) {
        $stmt = $pdo->prepare(
            'INSERT INTO cleaning_logs (cleanroom_id, method, agent, performed_by, verified_by, cleaned_at, next_due_date)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ([
            ['CR-01', 'Fertőtlenítő felmosás + felülettörlés', '70% IPA', 'Operátor Ottó', 'Minőség Mária', '-1 days', '+6 days'],
            ['CR-02', 'Fertőtlenítő felmosás', 'Kvaterner ammónium', 'Operátor Ottó', 'Minőség Mária', '-2 days', '+5 days'],
            ['CR-03', 'Porszívózás HEPA szűrővel + felmosás', '70% IPA', 'Karbantartó Károly', '', '-3 days', '+4 days'],
        ] as [$room, $method, $agent, $by, $verified, $when, $next]) {
            $stmt->execute([$idBy('cleanrooms', $room), $method, $agent, $by, $verified,
                            (new DateTimeImmutable())->modify($when)->format('Y-m-d H:i:s'),
                            $day($next)]);
        }
    }
    // --- Második kör folytatása (2026-12-23): audit/LPA, ECN,
    //     diszpozíció/karantén, validáció, EDI/ASN nyilvántartás ---
    $schema3 = [
        "CREATE TABLE IF NOT EXISTS audits (
            id INT AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(30) NOT NULL UNIQUE,
            type VARCHAR(20) NOT NULL DEFAULT 'internal',
            area VARCHAR(150) NOT NULL DEFAULT '',
            planned_date DATE NULL,
            auditor VARCHAR(100) NOT NULL DEFAULT '',
            status VARCHAR(30) NOT NULL DEFAULT 'planned',
            score_percent DECIMAL(5,1) NULL
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS audit_findings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            audit_id INT NOT NULL,
            checkpoint VARCHAR(250) NOT NULL,
            result VARCHAR(20) NOT NULL DEFAULT 'conform',
            finding VARCHAR(300) NOT NULL DEFAULT '',
            action VARCHAR(300) NOT NULL DEFAULT '',
            owner VARCHAR(100) NOT NULL DEFAULT '',
            due_date DATE NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'open',
            FOREIGN KEY (audit_id) REFERENCES audits(id)
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS ecn_changes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(30) NOT NULL UNIQUE,
            title VARCHAR(200) NOT NULL,
            product_id INT NULL,
            process_desc VARCHAR(200) NOT NULL DEFAULT '',
            risk_level VARCHAR(20) NOT NULL DEFAULT 'medium',
            ppap_required TINYINT(1) NOT NULL DEFAULT 0,
            ppap_id INT NULL,
            customer_approval VARCHAR(30) NOT NULL DEFAULT 'not_required',
            status VARCHAR(30) NOT NULL DEFAULT 'draft',
            owner VARCHAR(100) NOT NULL DEFAULT '',
            due_date DATE NULL,
            FOREIGN KEY (product_id) REFERENCES products(id),
            FOREIGN KEY (ppap_id) REFERENCES ppap_packages(id)
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS dispositions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(30) NOT NULL UNIQUE,
            material_lot_id INT NULL,
            finished_lot_id INT NULL,
            location VARCHAR(100) NOT NULL DEFAULT '',
            reason VARCHAR(250) NOT NULL DEFAULT '',
            qty DECIMAL(12,2) NOT NULL DEFAULT 0,
            decision VARCHAR(30) NOT NULL DEFAULT 'pending',
            status VARCHAR(30) NOT NULL DEFAULT 'open',
            owner VARCHAR(100) NOT NULL DEFAULT '',
            due_date DATE NULL,
            FOREIGN KEY (material_lot_id) REFERENCES material_lots(id),
            FOREIGN KEY (finished_lot_id) REFERENCES finished_lots(id)
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS validations (
            id INT AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(30) NOT NULL UNIQUE,
            subject VARCHAR(200) NOT NULL,
            cleanroom_id INT NULL,
            machine_id INT NULL,
            phase VARCHAR(10) NOT NULL DEFAULT 'DQ',
            status VARCHAR(30) NOT NULL DEFAULT 'planned',
            protocol_no VARCHAR(60) NOT NULL DEFAULT '',
            requal_due_date DATE NULL,
            owner VARCHAR(100) NOT NULL DEFAULT '',
            FOREIGN KEY (cleanroom_id) REFERENCES cleanrooms(id),
            FOREIGN KEY (machine_id) REFERENCES machines(id)
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS edi_messages (
            id INT AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(30) NOT NULL UNIQUE,
            type VARCHAR(20) NOT NULL DEFAULT 'calloff',
            partner_id INT NULL,
            product_id INT NULL,
            finished_lot_id INT NULL,
            qty INT NOT NULL DEFAULT 0,
            due_date DATE NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'received',
            reference VARCHAR(100) NOT NULL DEFAULT '',
            FOREIGN KEY (partner_id) REFERENCES partners(id),
            FOREIGN KEY (product_id) REFERENCES products(id),
            FOREIGN KEY (finished_lot_id) REFERENCES finished_lots(id)
        ) ENGINE=InnoDB",
    ];
    foreach ($schema3 as $sql) {
        $pdo->exec($sql);
    }

    if ($count('audits') === 0) {
        $stmt = $pdo->prepare(
            'INSERT INTO audits (code, type, area, planned_date, auditor, status, score_percent)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute(['AUD-2026-0001', 'lpa', 'Fröccsöntő cella 1', $day('-7 days'),
                        'Minőség Mária', 'closed', 75.0]);
        $auditId = (int)$pdo->lastInsertId();
        $stmt->execute(['AUD-2026-0002', 'internal', 'Raktár és karantén', $day('+10 days'),
                        'Minőség Mária', 'in_progress', null]);
        $audit2Id = (int)$pdo->lastInsertId();
        $find = $pdo->prepare(
            'INSERT INTO audit_findings (audit_id, checkpoint, result, finding, action, owner, due_date, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ([
            [$auditId, 'Beállítási lap a gépnél van és érvényes?', 'conform', '', '', '', null, 'closed'],
            [$auditId, 'FIFO betartása az alapanyagoknál?', 'conform', '', '', '', null, 'closed'],
            [$auditId, 'Zárolt anyag elkülönítve és jelölve?', 'minor',
             'Egy zárolt sarzs jelölése hiányos volt', 'Jelölés pótlása, oktatás', 'Operátor Ottó', $day('-2 days'), 'closed'],
            [$auditId, 'Mérőeszköz kalibrálása érvényes?', 'conform', '', '', '', null, 'closed'],
            [$audit2Id, 'Karantén hely kijelölve és zárt?', 'conform', '', '', '', null, 'closed'],
            [$audit2Id, 'Lejárt alapanyag kivonva a készletből?', 'major',
             'Egy lejárt sarzs még jóváhagyott állapotban volt', 'Sarzs zárolása, készlet-átvizsgálás',
             'Minőség Mária', $day('+5 days'), 'open'],
        ] as $row) {
            $find->execute($row);
        }
    }
    if ($count('ecn_changes') === 0) {
        $ppapId = function (string $productCode) use ($pdo): ?int {
            $stmt = $pdo->prepare(
                'SELECT pp.id FROM ppap_packages pp JOIN products pr ON pr.id = pp.product_id
                 WHERE pr.code = ? ORDER BY pp.id LIMIT 1'
            );
            $stmt->execute([$productCode]);
            $id = $stmt->fetchColumn();
            return $id === false ? null : (int)$id;
        };
        $stmt = $pdo->prepare(
            'INSERT INTO ecn_changes (code, title, product_id, process_desc, risk_level, ppap_required,
                ppap_id, customer_approval, status, owner, due_date)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ([
            ['ECN-2026-0001', 'Szerszámbetét módosítás sorja ellen', 'P-1002', 'Fröccsöntés',
             'high', 1, 'P-1002', 'pending', 'approved', 'Minőség Mária', '+21 days'],
            ['ECN-2026-0002', 'Csomagolási egység 100-ról 120 db-ra', 'P-1001', 'Csomagolás',
             'low', 0, null, 'not_required', 'implemented', 'Operátor Ottó', '+7 days'],
        ] as [$code, $title, $product, $process, $risk, $required, $ppapProduct, $approval, $status, $owner, $due]) {
            $stmt->execute([$code, $title, $idBy('products', $product), $process, $risk, $required,
                            $ppapProduct ? $ppapId($ppapProduct) : null, $approval, $status, $owner, $day($due)]);
        }
    }
    if ($count('dispositions') === 0) {
        $stmt = $pdo->prepare(
            'INSERT INTO dispositions (code, material_lot_id, finished_lot_id, location, reason, qty, decision, status, owner, due_date)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute(['Q-2026-0001', $idBy('material_lots', 'POM-2026-052'), null,
                        'Karantén A1', 'Bejövő ellenőrzés: 9 hibás 200-ból, sarzs elutasítva',
                        800, 'pending', 'open', 'Minőség Mária', $day('+6 days')]);
    }
    if ($count('validations') === 0) {
        $machineId2 = function (string $name) use ($pdo): ?int {
            $stmt = $pdo->prepare('SELECT id FROM machines WHERE name = ?');
            $stmt->execute([$name]);
            $id = $stmt->fetchColumn();
            return $id === false ? null : (int)$id;
        };
        $stmt = $pdo->prepare(
            'INSERT INTO validations (code, subject, cleanroom_id, machine_id, phase, status, protocol_no, requal_due_date, owner)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ([
            ['VAL-2026-0001', 'Tisztatér 1 – fröccsöntő cella', 'CR-01', null, 'DQ', 'approved', 'VP-CR01-DQ', '+700 days'],
            ['VAL-2026-0002', 'Tisztatér 1 – fröccsöntő cella', 'CR-01', null, 'IQ', 'approved', 'VP-CR01-IQ', '+700 days'],
            ['VAL-2026-0003', 'Tisztatér 1 – fröccsöntő cella', 'CR-01', null, 'OQ', 'approved', 'VP-CR01-OQ', '+40 days'],
            ['VAL-2026-0004', 'Tisztatér 1 – fröccsöntő cella', 'CR-01', null, 'PQ', 'in_progress', 'VP-CR01-PQ', '+700 days'],
            ['VAL-2026-0005', 'ENGEL 120/1 fröccsöntő gép', null, 'ENGEL 120/1', 'IQ', 'approved', 'VP-ENGEL-IQ', '-10 days'],
        ] as [$code, $subject, $room, $machine, $phase, $status, $protocol, $due]) {
            $stmt->execute([$code, $subject, $room ? $idBy('cleanrooms', $room) : null,
                            $machine ? $machineId2($machine) : null, $phase, $status, $protocol,
                            $day($due), 'Minőség Mária']);
        }
    }
    if ($count('edi_messages') === 0) {
        $stmt = $pdo->prepare(
            'INSERT INTO edi_messages (code, type, partner_id, product_id, finished_lot_id, qty, due_date, status, reference)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ([
            ['DEL-2026-0001', 'calloff', 'V-001', 'P-1001', null, 8500, '+5 days', 'confirmed', 'Vevői lehívás, heti ütemezés'],
            ['DEL-2026-0002', 'calloff', 'V-002', 'P-1002', null, 6200, '+12 days', 'received', 'Vevői lehívás'],
            ['ASN-2026-0001', 'asn', 'V-001', 'P-1001', 'FG-2026-1201', 4200, '-2 days', 'shipped', 'Szállítási értesítő nyilvántartásban'],
        ] as [$code, $type, $partner, $product, $lot, $qty, $due, $status, $ref]) {
            $stmt->execute([$code, $type, $idBy('partners', $partner), $idBy('products', $product),
                            $lot ? $idBy('finished_lots', $lot) : null, $qty, $day($due), $status, $ref]);
        }
    }

}

if (PHP_SAPI === 'cli' && realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    if (!defined('APP_ROOT')) {
        define('APP_ROOT', dirname(__DIR__));
    }
    require APP_ROOT . '/src/Industry.php';
    $configFile = APP_ROOT . '/config.php';
    $config = require is_file($configFile) ? $configFile : APP_ROOT . '/config.example.php';
    $db = $config['db'];
    $pdo = new PDO(
        sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $db['host'], $db['port'], $db['name']),
        $db['user'],
        $db['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    industry_migrate($pdo);
    echo "Autóipari + tisztateres migráció kész (live módban csak séma, mintaadat nélkül).\n";
}
