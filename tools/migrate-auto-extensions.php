<?php
declare(strict_types=1);
/**
 * Autóipari bővítések táblái (idempotens migráció, 2026-12-23):
 * SSCC címkék, PPAP csatolmányok és PFMEA/control plan/MSA kapcsolatok,
 * beszállítói PPAP, SCAR, CSR nyilvántartás.
 *
 * Előfeltétel: a migrate-industry.php már lefutott (finished_lots,
 * ppap_packages, pfmea_items, control_plan_items, msa_studies,
 * partners, products táblák), mert az új táblák ezekre hivatkoznak FK-val.
 *
 * Mintaadat csak akkor kerül be, ha a settings tábla nem létezik vagy
 * az app_mode beállítás nem 'live', és csak üres táblákba.
 * Használat a szerveren: php tools/migrate-auto-extensions.php
 */

function auto_extensions_migrate(PDO $pdo, ?bool $withSampleData = null): void
{
    $schema = [
        "CREATE TABLE IF NOT EXISTS sscc_labels (
            id INT AUTO_INCREMENT PRIMARY KEY,
            finished_lot_id INT NOT NULL,
            sscc CHAR(18) NOT NULL UNIQUE,
            company_prefix VARCHAR(12) NOT NULL,
            serial_reference VARCHAR(16) NOT NULL,
            is_demo_prefix TINYINT(1) NOT NULL DEFAULT 0,
            partner_name VARCHAR(150) NOT NULL DEFAULT '',
            product_code VARCHAR(30) NOT NULL DEFAULT '',
            product_name VARCHAR(150) NOT NULL DEFAULT '',
            lot_code VARCHAR(60) NOT NULL DEFAULT '',
            qty INT NOT NULL DEFAULT 0,
            created_by VARCHAR(100) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_sscc_lot (finished_lot_id),
            FOREIGN KEY (finished_lot_id) REFERENCES finished_lots(id)
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS ppap_attachments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ppap_id INT NOT NULL,
            original_name VARCHAR(255) NOT NULL,
            stored_name VARCHAR(80) NOT NULL UNIQUE,
            mime_type VARCHAR(120) NOT NULL,
            size_bytes BIGINT NOT NULL DEFAULT 0,
            sha256 CHAR(64) NOT NULL DEFAULT '',
            uploaded_by VARCHAR(100) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_ppap_att_ppap (ppap_id),
            FOREIGN KEY (ppap_id) REFERENCES ppap_packages(id)
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS ppap_links (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ppap_id INT NOT NULL,
            link_type VARCHAR(20) NOT NULL,
            pfmea_item_id INT NULL,
            control_plan_item_id INT NULL,
            msa_study_id INT NULL,
            note VARCHAR(250) NOT NULL DEFAULT '',
            created_by VARCHAR(100) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_ppap_link_pfmea (ppap_id, pfmea_item_id),
            UNIQUE KEY uq_ppap_link_control (ppap_id, control_plan_item_id),
            UNIQUE KEY uq_ppap_link_msa (ppap_id, msa_study_id),
            FOREIGN KEY (ppap_id) REFERENCES ppap_packages(id),
            FOREIGN KEY (pfmea_item_id) REFERENCES pfmea_items(id),
            FOREIGN KEY (control_plan_item_id) REFERENCES control_plan_items(id),
            FOREIGN KEY (msa_study_id) REFERENCES msa_studies(id)
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS supplier_ppap (
            id INT AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(30) NOT NULL UNIQUE,
            partner_id INT NOT NULL,
            product_id INT NULL,
            level INT NOT NULL DEFAULT 3,
            status VARCHAR(30) NOT NULL DEFAULT 'requested',
            due_date DATE NULL,
            owner VARCHAR(100) NOT NULL DEFAULT '',
            note VARCHAR(500) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY idx_supplier_ppap_partner (partner_id),
            FOREIGN KEY (partner_id) REFERENCES partners(id),
            FOREIGN KEY (product_id) REFERENCES products(id)
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS supplier_scars (
            id INT AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(30) NOT NULL UNIQUE,
            partner_id INT NOT NULL,
            supplier_ppap_id INT NULL,
            title VARCHAR(200) NOT NULL,
            description VARCHAR(2000) NOT NULL DEFAULT '',
            severity VARCHAR(20) NOT NULL DEFAULT 'major',
            status VARCHAR(30) NOT NULL DEFAULT 'open',
            issued_date DATE NULL,
            due_date DATE NULL,
            response VARCHAR(2000) NOT NULL DEFAULT '',
            corrective_action VARCHAR(2000) NOT NULL DEFAULT '',
            owner VARCHAR(100) NOT NULL DEFAULT '',
            closed_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY idx_scar_partner (partner_id),
            FOREIGN KEY (partner_id) REFERENCES partners(id),
            FOREIGN KEY (supplier_ppap_id) REFERENCES supplier_ppap(id)
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS csr_requirements (
            id INT AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(30) NOT NULL UNIQUE,
            partner_id INT NULL,
            customer_name VARCHAR(150) NOT NULL DEFAULT '',
            requirement VARCHAR(500) NOT NULL,
            source VARCHAR(200) NOT NULL DEFAULT '',
            version VARCHAR(60) NOT NULL DEFAULT '',
            compliance_status VARCHAR(30) NOT NULL DEFAULT 'not_assessed',
            owner VARCHAR(100) NOT NULL DEFAULT '',
            due_date DATE NULL,
            note VARCHAR(500) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY idx_csr_partner (partner_id),
            FOREIGN KEY (partner_id) REFERENCES partners(id)
        ) ENGINE=InnoDB",
    ];
    foreach ($schema as $sql) {
        $pdo->query($sql);
    }

    $tableExists = function (string $table) use ($pdo): bool {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
        );
        $stmt->execute([$table]);
        return (int)$stmt->fetchColumn() > 0;
    };

    if ($withSampleData === false) {
        return;
    }
    // Mintaadat csak nem-éles módban: settings nélkül vagy app_mode != 'live'.
    $sampleAllowed = true;
    if ($tableExists('settings')) {
        $stmt = $pdo->prepare(
            "SELECT setting_value FROM settings WHERE setting_key = 'app_mode'"
        );
        $stmt->execute();
        $appMode = $stmt->fetchColumn();
        $sampleAllowed = $withSampleData === true || $appMode === false || (string)$appMode !== 'live';
    }
    if (!$sampleAllowed) {
        return;
    }
    // Mintaadathoz kellenek a törzsadatok is; nélkülük csak a séma készül el.
    foreach (['partners', 'products', 'finished_lots', 'ppap_packages'] as $needed) {
        if (!$tableExists($needed)) {
            return;
        }
    }

    $count = fn(string $table): int =>
        (int)$pdo->query("SELECT COUNT(*) FROM $table")->fetchColumn();
    $idBy = function (string $table, string $code) use ($pdo): ?int {
        $stmt = $pdo->prepare("SELECT id FROM $table WHERE code = ?");
        $stmt->execute([$code]);
        $id = $stmt->fetchColumn();
        return $id === false ? null : (int)$id;
    };
    $today = new DateTimeImmutable('today');
    $day = fn(string $mod): string => $today->modify($mod)->format('Y-m-d');

    if ($count('supplier_ppap') === 0) {
        $stmt = $pdo->prepare(
            'INSERT INTO supplier_ppap (code, partner_id, product_id, level, status, due_date, owner, note)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ([
            ['SPPAP-2026-0001', 'B-001', 'P-1001', 3, 'submitted', '+14 days',
             'Minőség Mária', 'PP alapanyag PPAP újrabeküldés anyagváltás miatt'],
            ['SPPAP-2026-0002', 'B-002', 'P-1002', 3, 'requested', '+30 days',
             'Minőség Mária', 'PA6 granulátum éves PPAP'],
        ] as [$code, $partner, $product, $level, $status, $due, $owner, $note]) {
            $partnerId = $idBy('partners', $partner);
            if ($partnerId === null) {
                continue;
            }
            $stmt->execute([$code, $partnerId, $idBy('products', $product),
                            $level, $status, $day($due), $owner, $note]);
        }
    }

    if ($count('supplier_scars') === 0) {
        $stmt = $pdo->prepare(
            'INSERT INTO supplier_scars
                (code, partner_id, supplier_ppap_id, title, description, severity,
                 status, issued_date, due_date, response, corrective_action, owner)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $scarPartner = $idBy('partners', 'B-002');
        if ($scarPartner !== null) {
            $stmt->execute([
                'SCAR-2026-0001', $scarPartner, null,
                'POM sarzs méreteltérése bejövő ellenőrzésen',
                'A POM-2026-052 sarzsból 200 db-ból 9 hibás volt; a sarzs zárolva.',
                'major', 'responded', $day('-10 days'), $day('+11 days'),
                'A beszállító elismerte a szerszámkopást, válogatást vállalt.',
                '', 'Minőség Mária',
            ]);
        }
    }

    if ($count('csr_requirements') === 0) {
        $stmt = $pdo->prepare(
            'INSERT INTO csr_requirements
                (code, partner_id, customer_name, requirement, source, version,
                 compliance_status, owner, due_date, note)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ([
            ['CSR-2026-0001', 'V-001', 'AutoPlast Kft.',
             'PPAP Level 3 minden új termékre, IMDS adatszolgáltatással',
             'AutoPlast Supplier Quality Manual', '2026.1',
             'compliant', 'Minőség Mária', '+180 days', ''],
            ['CSR-2026-0002', 'V-001', 'AutoPlast Kft.',
             'CQI-23 fröccsöntési folyamataudit évente',
             'AutoPlast Supplier Quality Manual', '2026.1',
             'partial', 'Minőség Mária', '+45 days', 'Audit időpont egyeztetés alatt'],
            ['CSR-2026-0003', 'V-002', 'ElectroHouse Zrt.',
             'VDA 4994 címke és DESADV minden szállítmányhoz',
             'ElectroHouse Logisztikai Kézikönyv', '3.2',
             'not_assessed', 'Operátor Ottó', '+60 days', ''],
        ] as [$code, $partner, $customer, $requirement, $source, $version,
                $status, $owner, $due, $note]) {
            $stmt->execute([$code, $idBy('partners', $partner), $customer, $requirement,
                            $source, $version, $status, $owner, $day($due), $note]);
        }
    }

    // PPAP kapcsolat minta: a P-1001 termék PPAP csomagjához a termék
    // PFMEA és control plan tételei, valamint a jellemzőhöz illő MSA.
    if ($count('ppap_links') === 0
        && $tableExists('pfmea_items') && $tableExists('control_plan_items')
        && $tableExists('msa_studies')) {
        $ppapStmt = $pdo->prepare(
            "SELECT pp.id FROM ppap_packages pp
             JOIN products pr ON pr.id = pp.product_id
             WHERE pr.code = 'P-1001' ORDER BY pp.id LIMIT 1"
        );
        $ppapStmt->execute();
        $ppapId = $ppapStmt->fetchColumn();
        if ($ppapId !== false) {
            $link = $pdo->prepare(
                'INSERT INTO ppap_links (ppap_id, link_type, pfmea_item_id, created_by)
                 VALUES (?, ?, ?, ?)'
            );
            $pfmea = $pdo->prepare(
                "SELECT pf.id FROM pfmea_items pf
                 JOIN products pr ON pr.id = pf.product_id
                 WHERE pr.code = 'P-1001' ORDER BY pf.id LIMIT 1"
            );
            $pfmea->execute();
            $pfmeaId = $pfmea->fetchColumn();
            if ($pfmeaId !== false) {
                $link->execute([(int)$ppapId, 'pfmea', (int)$pfmeaId, 'mintaadat']);
            }
            $control = $pdo->prepare(
                "SELECT cp.id FROM control_plan_items cp
                 JOIN products pr ON pr.id = cp.product_id
                 WHERE pr.code = 'P-1001' ORDER BY cp.id LIMIT 1"
            );
            $control->execute();
            $controlId = $control->fetchColumn();
            if ($controlId !== false) {
                $pdo->prepare(
                    'INSERT INTO ppap_links (ppap_id, link_type, control_plan_item_id, created_by)
                     VALUES (?, ?, ?, ?)'
                )->execute([(int)$ppapId, 'control_plan', (int)$controlId, 'mintaadat']);
            }
            $msa = $pdo->prepare(
                "SELECT ms.id FROM msa_studies ms
                 JOIN control_plan_items cp
                     ON LOWER(TRIM(cp.characteristic)) = LOWER(TRIM(ms.characteristic))
                 JOIN products pr ON pr.id = cp.product_id
                 WHERE pr.code = 'P-1001' ORDER BY ms.id LIMIT 1"
            );
            $msa->execute();
            $msaId = $msa->fetchColumn();
            if ($msaId !== false) {
                $pdo->prepare(
                    'INSERT INTO ppap_links (ppap_id, link_type, msa_study_id, created_by)
                     VALUES (?, ?, ?, ?)'
                )->execute([(int)$ppapId, 'msa', (int)$msaId, 'mintaadat']);
            }
        }
    }

    // SSCC minta címke demó cégprefixszel egy meglévő késztermék-sarzshoz.
    if ($count('sscc_labels') === 0) {
        $lotStmt = $pdo->prepare(
            "SELECT fl.id, fl.code, fl.qty, pr.code AS product_code,
                    pr.name AS product_name, pa.name AS partner_name
             FROM finished_lots fl
             LEFT JOIN products pr ON pr.id = fl.product_id
             LEFT JOIN partners pa ON pa.id = fl.partner_id
             ORDER BY fl.id LIMIT 1"
        );
        $lotStmt->execute();
        $lot = $lotStmt->fetch(PDO::FETCH_ASSOC);
        if ($lot) {
            // Demó prefix (5990000), bővítő jegy 0, sorozatszám 1.
            $body = '0' . '5990000' . '000000001';
            $sum = 0;
            $multiplyByThree = true;
            for ($i = strlen($body) - 1; $i >= 0; $i--) {
                $digit = (int)$body[$i];
                $sum += $multiplyByThree ? $digit * 3 : $digit;
                $multiplyByThree = !$multiplyByThree;
            }
            $sscc = $body . ((10 - ($sum % 10)) % 10);
            $pdo->prepare(
                'INSERT INTO sscc_labels
                    (finished_lot_id, sscc, company_prefix, serial_reference, is_demo_prefix,
                     partner_name, product_code, product_name, lot_code, qty, created_by)
                 VALUES (?, ?, ?, ?, 1, ?, ?, ?, ?, ?, ?)'
            )->execute([
                (int)$lot['id'], $sscc, '5990000', '000000001',
                (string)($lot['partner_name'] ?? ''), (string)($lot['product_code'] ?? ''),
                (string)($lot['product_name'] ?? ''), (string)$lot['code'],
                (int)$lot['qty'], 'mintaadat',
            ]);
        }
    }
    // ppap_attachments mintaadat szándékosan nincs: fájl nélküli sor
    // törött letöltést adna; csatolmány csak valódi feltöltésből készül.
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
    auto_extensions_migrate($pdo);
    echo "Autóipari bővítések migrációja kész.\n";
}
