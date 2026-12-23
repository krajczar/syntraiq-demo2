<?php
declare(strict_types=1);

/**
 * Autóipari (IATF 16949 / AIAG core tools) és tisztateres
 * (ISO 14644) demómodulok adatrétege (2026-12-23).
 * A funkciókészlet az 1.0 MES moduljaira (PPAP, PFMEA, control plan,
 * MSA, genealógia, reklamáció, tisztater) és szabványkövetelményekre épül.
 */
final class Industry
{
    /** ISO 14644-1 részecskehatár >=0,5 µm, db/m3, osztályonként. */
    public const ISO_PARTICLE_LIMITS = [
        5 => 3520,
        6 => 35200,
        7 => 352000,
        8 => 3520000,
        9 => 35200000,
    ];

    // --- Autóipar: sarzsok és nyomonkövetés ---

    public static function materialLots(PDO $db): array
    {
        return $db->query(
            "SELECT ml.*, i.name AS item_name, i.code AS item_code, p.name AS partner_name
             FROM material_lots ml
             LEFT JOIN items i ON i.id = ml.item_id
             LEFT JOIN partners p ON p.id = ml.partner_id
             ORDER BY ml.received_date ASC, ml.id ASC"
        )->fetchAll();
    }

    public static function createMaterialLot(PDO $db, string $code, ?int $itemId, ?int $partnerId,
        float $qty, string $received, ?string $expiry, string $status): void
    {
        $db->prepare(
            'INSERT INTO material_lots (code, item_id, partner_id, qty, received_date, expiry_date, status)
             VALUES (:c, :i, :p, :q, :r, :e, :s)'
        )->execute(['c' => $code, 'i' => $itemId, 'p' => $partnerId, 'q' => $qty,
                    'r' => $received, 'e' => $expiry, 's' => $status]);
    }

    public static function finishedLots(PDO $db): array
    {
        return $db->query(
            "SELECT fl.*, pr.name AS product_name, pr.code AS product_code,
                    o.code AS order_code, pa.name AS partner_name
             FROM finished_lots fl
             LEFT JOIN products pr ON pr.id = fl.product_id
             LEFT JOIN orders o ON o.id = fl.order_id
             LEFT JOIN partners pa ON pa.id = fl.partner_id
             ORDER BY fl.created_at DESC, fl.id DESC"
        )->fetchAll();
    }

    public static function createFinishedLot(PDO $db, string $code, ?int $productId, ?int $orderId,
        ?int $partnerId, int $qty, string $status, ?int $materialLotId, float $materialQty): void
    {
        $own = !$db->inTransaction();
        if ($own) {
            $db->beginTransaction();
        }
        try {
            $db->prepare(
                'INSERT INTO finished_lots (code, product_id, order_id, partner_id, qty, status, label_code)
                 VALUES (:c, :pr, :o, :pa, :q, :s, :l)'
            )->execute(['c' => $code, 'pr' => $productId, 'o' => $orderId, 'pa' => $partnerId,
                        'q' => $qty, 's' => $status, 'l' => 'VDA-' . $code]);
            if ($materialLotId) {
                $db->prepare(
                    'INSERT INTO lot_genealogy (finished_lot_id, material_lot_id, qty)
                     VALUES (:f, :m, :q)'
                )->execute(['f' => (int)$db->lastInsertId(), 'm' => $materialLotId, 'q' => $materialQty]);
            }
            if ($own) {
                $db->commit();
            }
        } catch (Throwable $e) {
            if ($own) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /** Visszahívási keresés: sarzskód -> érintett kész sarzsok / alapanyagok. */
    public static function traceLot(PDO $db, string $code): array
    {
        $stmt = $db->prepare(
            "SELECT fl.code AS finished_code, fl.qty, fl.status, fl.label_code,
                    pr.name AS product_name, pa.name AS partner_name,
                    ml.code AS material_code, g.qty AS material_qty
             FROM lot_genealogy g
             JOIN finished_lots fl ON fl.id = g.finished_lot_id
             JOIN material_lots ml ON ml.id = g.material_lot_id
             LEFT JOIN products pr ON pr.id = fl.product_id
             LEFT JOIN partners pa ON pa.id = fl.partner_id
             WHERE ml.code LIKE :q OR fl.code LIKE :q
             ORDER BY fl.code, ml.code"
        );
        $stmt->execute(['q' => '%' . $code . '%']);
        return $stmt->fetchAll();
    }

    // --- Autóipar: APQP/PPAP, PFMEA, control plan, MSA, 8D ---

    public static function ppapPackages(PDO $db): array
    {
        return $db->query(
            "SELECT pp.*, pr.name AS product_name, pr.code AS product_code, pa.name AS partner_name
             FROM ppap_packages pp
             LEFT JOIN products pr ON pr.id = pp.product_id
             LEFT JOIN partners pa ON pa.id = pp.partner_id
             ORDER BY pp.due_date ASC, pp.id ASC"
        )->fetchAll();
    }

    public static function createPpap(PDO $db, ?int $productId, ?int $partnerId, int $level,
        int $phase, string $status, ?string $due, int $elementsDone): void
    {
        $db->prepare(
            'INSERT INTO ppap_packages (product_id, partner_id, level, apqp_phase, status, due_date, elements_done)
             VALUES (:pr, :pa, :l, :ph, :s, :d, :e)'
        )->execute(['pr' => $productId, 'pa' => $partnerId, 'l' => $level, 'ph' => $phase,
                    's' => $status, 'd' => $due, 'e' => max(0, min(18, $elementsDone))]);
    }

    public static function updatePpapStatus(PDO $db, int $id, string $status, int $elementsDone): void
    {
        $db->prepare('UPDATE ppap_packages SET status = :s, elements_done = :e WHERE id = :id')
            ->execute(['s' => $status, 'e' => max(0, min(18, $elementsDone)), 'id' => $id]);
    }

    public static function pfmeaItems(PDO $db): array
    {
        return $db->query(
            "SELECT pf.*, pr.name AS product_name, pr.code AS product_code,
                    (pf.severity * pf.occurrence * pf.detection) AS rpn
             FROM pfmea_items pf
             LEFT JOIN products pr ON pr.id = pf.product_id
             ORDER BY rpn DESC, pf.id ASC"
        )->fetchAll();
    }

    public static function createPfmea(PDO $db, ?int $productId, string $step, string $mode,
        int $severity, int $occurrence, int $detection, string $action, string $owner): void
    {
        $db->prepare(
            'INSERT INTO pfmea_items (product_id, process_step, failure_mode, severity, occurrence, detection, action, owner, status)
             VALUES (:pr, :st, :m, :s, :o, :d, :a, :ow, :status)'
        )->execute(['pr' => $productId, 'st' => $step, 'm' => $mode,
                    's' => max(1, min(10, $severity)), 'o' => max(1, min(10, $occurrence)),
                    'd' => max(1, min(10, $detection)), 'a' => $action, 'ow' => $owner,
                    'status' => 'open']);
    }

    /** AIAG-VDA Action Priority egyszerűsített demólogikával. */
    public static function actionPriority(int $s, int $o, int $d): string
    {
        if ($s >= 9 && $o >= 4) {
            return 'high';
        }
        if (($s >= 7 && $o >= 5) || ($s >= 9 && $d >= 7) || ($s * $o * $d) >= 200) {
            return 'high';
        }
        if (($s >= 7 && $o >= 3) || ($s >= 5 && $o >= 6) || ($s * $o * $d) >= 100) {
            return 'medium';
        }
        return 'low';
    }

    public static function controlPlanItems(PDO $db): array
    {
        return $db->query(
            "SELECT cp.*, pr.name AS product_name, pr.code AS product_code
             FROM control_plan_items cp
             LEFT JOIN products pr ON pr.id = cp.product_id
             ORDER BY cp.id ASC"
        )->fetchAll();
    }

    public static function createControlPlanItem(PDO $db, ?int $productId, string $characteristic,
        string $spec, string $method, string $frequency, string $reaction, bool $special): void
    {
        $db->prepare(
            'INSERT INTO control_plan_items (product_id, characteristic, spec, method, frequency, reaction_plan, special_char)
             VALUES (:pr, :c, :s, :m, :f, :r, :sp)'
        )->execute(['pr' => $productId, 'c' => $characteristic, 's' => $spec, 'm' => $method,
                    'f' => $frequency, 'r' => $reaction, 'sp' => $special ? 1 : 0]);
    }

    public static function msaStudies(PDO $db): array
    {
        return $db->query('SELECT * FROM msa_studies ORDER BY due_date ASC, id ASC')->fetchAll();
    }

    public static function createMsa(PDO $db, string $gauge, string $characteristic, string $type,
        float $grr, int $ndc, ?string $due): string
    {
        // AIAG MSA: %GRR < 10% elfogadható, 10-30% feltételes, > 30% nem.
        $result = $grr < 10 ? 'acceptable' : ($grr <= 30 ? 'conditional' : 'unacceptable');
        $db->prepare(
            'INSERT INTO msa_studies (gauge_name, characteristic, study_type, grr_percent, ndc, result, due_date)
             VALUES (:g, :c, :t, :grr, :n, :r, :d)'
        )->execute(['g' => $gauge, 'c' => $characteristic, 't' => $type, 'grr' => $grr,
                    'n' => $ndc, 'r' => $result, 'd' => $due]);
        return $result;
    }

    public static function claims8d(PDO $db): array
    {
        return $db->query(
            "SELECT c.*, pr.name AS product_name, pa.name AS partner_name
             FROM claims_8d c
             LEFT JOIN products pr ON pr.id = c.product_id
             LEFT JOIN partners pa ON pa.id = c.partner_id
             ORDER BY c.due_date ASC, c.id ASC"
        )->fetchAll();
    }

    public static function createClaim(PDO $db, ?int $partnerId, ?int $productId, string $title,
        string $owner, ?string $due): string
    {
        $code = '8D-' . date('Y') . '-' . str_pad((string)random_int(1, 999), 3, '0', STR_PAD_LEFT);
        $db->prepare(
            'INSERT INTO claims_8d (code, partner_id, product_id, title, step, owner, due_date, status)
             VALUES (:c, :pa, :pr, :t, :step, :o, :d, :s)'
        )->execute(['c' => $code, 'pa' => $partnerId, 'pr' => $productId, 't' => $title,
                    'step' => 'D0', 'o' => $owner, 'd' => $due, 's' => 'open']);
        return $code;
    }

    public static function updateClaimStep(PDO $db, int $id, string $step): void
    {
        $status = $step === 'D8' ? 'closed' : 'open';
        $db->prepare('UPDATE claims_8d SET step = :step, status = :s WHERE id = :id')
            ->execute(['step' => $step, 's' => $status, 'id' => $id]);
    }

    // --- Tisztatér ---

    public static function cleanrooms(PDO $db): array
    {
        return $db->query(
            "SELECT cr.*,
                    (SELECT particles_05 FROM cleanroom_readings r WHERE r.cleanroom_id = cr.id
                     ORDER BY r.measured_at DESC, r.id DESC LIMIT 1) AS last_particles,
                    (SELECT temperature FROM cleanroom_readings r WHERE r.cleanroom_id = cr.id
                     ORDER BY r.measured_at DESC, r.id DESC LIMIT 1) AS last_temp,
                    (SELECT humidity FROM cleanroom_readings r WHERE r.cleanroom_id = cr.id
                     ORDER BY r.measured_at DESC, r.id DESC LIMIT 1) AS last_humidity,
                    (SELECT pressure_diff FROM cleanroom_readings r WHERE r.cleanroom_id = cr.id
                     ORDER BY r.measured_at DESC, r.id DESC LIMIT 1) AS last_pressure,
                    (SELECT result FROM cleanroom_readings r WHERE r.cleanroom_id = cr.id
                     ORDER BY r.measured_at DESC, r.id DESC LIMIT 1) AS last_result,
                    (SELECT measured_at FROM cleanroom_readings r WHERE r.cleanroom_id = cr.id
                     ORDER BY r.measured_at DESC, r.id DESC LIMIT 1) AS last_at
             FROM cleanrooms cr ORDER BY cr.code ASC"
        )->fetchAll();
    }

    public static function createCleanroom(PDO $db, string $code, string $name, int $isoClass,
        float $tempMin, float $tempMax, float $humMin, float $humMax, float $pressureMin): void
    {
        $db->prepare(
            'INSERT INTO cleanrooms (code, name, iso_class, temp_min, temp_max, humidity_min, humidity_max, pressure_min)
             VALUES (:c, :n, :iso, :tmin, :tmax, :hmin, :hmax, :pmin)'
        )->execute(['c' => $code, 'n' => $name, 'iso' => $isoClass, 'tmin' => $tempMin,
                    'tmax' => $tempMax, 'hmin' => $humMin, 'hmax' => $humMax, 'pmin' => $pressureMin]);
    }

    /**
     * Környezeti mérés értékelése: action = határérték-túllépés,
     * alert = figyelmeztetési szint (részecskehatár 50%-a, vagy a
     * hőmérséklet/páratartalom/nyomás a sáv széléhez közel), ok = rendben.
     */
    public static function evaluateReading(array $room, int $particles, float $temp,
        float $humidity, float $pressure): string
    {
        $limit = self::ISO_PARTICLE_LIMITS[(int)$room['iso_class']] ?? PHP_INT_MAX;
        if ($particles > $limit
            || $temp < (float)$room['temp_min'] || $temp > (float)$room['temp_max']
            || $humidity < (float)$room['humidity_min'] || $humidity > (float)$room['humidity_max']
            || $pressure < (float)$room['pressure_min']) {
            return 'action';
        }
        if ($particles > $limit / 2
            || $temp < (float)$room['temp_min'] + 0.5 || $temp > (float)$room['temp_max'] - 0.5
            || $humidity < (float)$room['humidity_min'] + 5 || $humidity > (float)$room['humidity_max'] - 5
            || $pressure < (float)$room['pressure_min'] + 2) {
            return 'alert';
        }
        return 'ok';
    }

    public static function createReading(PDO $db, int $roomId, int $particles, float $temp,
        float $humidity, float $pressure, string $by): ?string
    {
        $stmt = $db->prepare('SELECT * FROM cleanrooms WHERE id = :id');
        $stmt->execute(['id' => $roomId]);
        $room = $stmt->fetch();
        if (!$room) {
            return null;
        }
        $result = self::evaluateReading($room, $particles, $temp, $humidity, $pressure);
        $db->prepare(
            'INSERT INTO cleanroom_readings
                (cleanroom_id, particles_05, temperature, humidity, pressure_diff, result, measured_by)
             VALUES (:r, :p, :t, :h, :pd, :res, :by)'
        )->execute(['r' => $roomId, 'p' => $particles, 't' => $temp, 'h' => $humidity,
                    'pd' => $pressure, 'res' => $result, 'by' => $by]);
        return $result;
    }

    public static function readings(PDO $db, int $limit = 20): array
    {
        $stmt = $db->prepare(
            "SELECT r.*, cr.code AS room_code, cr.iso_class
             FROM cleanroom_readings r JOIN cleanrooms cr ON cr.id = r.cleanroom_id
             ORDER BY r.measured_at DESC, r.id DESC LIMIT :lim"
        );
        $stmt->bindValue('lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function entries(PDO $db, int $limit = 20): array
    {
        $stmt = $db->prepare(
            "SELECT e.*, cr.code AS room_code
             FROM cleanroom_entries e JOIN cleanrooms cr ON cr.id = e.cleanroom_id
             ORDER BY e.entered_at DESC, e.id DESC LIMIT :lim"
        );
        $stmt->bindValue('lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function createEntry(PDO $db, int $roomId, string $person, string $purpose,
        bool $gowningOk): void
    {
        $db->prepare(
            'INSERT INTO cleanroom_entries (cleanroom_id, person, purpose, gowning_ok)
             VALUES (:r, :p, :pu, :g)'
        )->execute(['r' => $roomId, 'p' => $person, 'pu' => $purpose, 'g' => $gowningOk ? 1 : 0]);
    }

    public static function closeEntry(PDO $db, int $id): void
    {
        $db->prepare('UPDATE cleanroom_entries SET exited_at = NOW() WHERE id = :id AND exited_at IS NULL')
            ->execute(['id' => $id]);
    }

    // --- Autóipar: FAI, beszállítói scorecard, kompetencia, nyilatkozatok ---

    /** Specifikációból névleges érték és tűrés kiolvasása (pl. "2,50 ± 0,10 mm"). */
    public static function parseSpec(string $spec): array
    {
        if (preg_match('/([0-9]+(?:[.,][0-9]+)?)\s*(?:±|\+\/-)\s*([0-9]+(?:[.,][0-9]+)?)/u', $spec, $m)) {
            $nominal = (float)str_replace(',', '.', $m[1]);
            $tol = (float)str_replace(',', '.', $m[2]);
            return [$nominal, $nominal - $tol, $nominal + $tol];
        }
        return [null, null, null];
    }

    public static function faiReports(PDO $db): array
    {
        return $db->query(
            "SELECT f.*, pr.name AS product_name, pr.code AS product_code,
                    (SELECT COUNT(*) FROM fai_items i WHERE i.fai_id = f.id) AS item_count,
                    (SELECT COUNT(*) FROM fai_items i WHERE i.fai_id = f.id AND i.result = 'pass') AS pass_count,
                    (SELECT COUNT(*) FROM fai_items i WHERE i.fai_id = f.id AND i.result = 'fail') AS fail_count
             FROM fai_reports f LEFT JOIN products pr ON pr.id = f.product_id
             ORDER BY f.id DESC"
        )->fetchAll();
    }

    public static function faiItems(PDO $db, int $faiId): array
    {
        $stmt = $db->prepare('SELECT * FROM fai_items WHERE fai_id = :id ORDER BY id ASC');
        $stmt->execute(['id' => $faiId]);
        return $stmt->fetchAll();
    }

    /** FAI létrehozása a termék control plan jellemzőivel előtöltve. */
    public static function createFai(PDO $db, ?int $productId, string $inspector): string
    {
        $code = 'FAI-' . date('Y') . '-' . str_pad((string)random_int(1, 9999), 4, '0', STR_PAD_LEFT);
        $own = !$db->inTransaction();
        if ($own) {
            $db->beginTransaction();
        }
        try {
            $db->prepare(
                'INSERT INTO fai_reports (code, product_id, inspector, status) VALUES (:c, :pr, :i, :s)'
            )->execute(['c' => $code, 'pr' => $productId, 'i' => $inspector, 's' => 'draft']);
            $faiId = (int)$db->lastInsertId();
            $stmt = $db->prepare(
                'SELECT * FROM control_plan_items WHERE product_id = :pr ORDER BY id ASC'
            );
            $stmt->execute(['pr' => $productId]);
            $ins = $db->prepare(
                'INSERT INTO fai_items (fai_id, control_plan_item_id, characteristic, spec, nominal, lower_limit, upper_limit, result)
                 VALUES (:f, :cp, :ch, :sp, :n, :lo, :hi, :r)'
            );
            foreach ($stmt->fetchAll() as $cp) {
                [$nominal, $lo, $hi] = self::parseSpec((string)$cp['spec']);
                $ins->execute(['f' => $faiId, 'cp' => (int)$cp['id'],
                               'ch' => $cp['characteristic'], 'sp' => $cp['spec'],
                               'n' => $nominal, 'lo' => $lo, 'hi' => $hi, 'r' => 'pending']);
            }
            if ($own) {
                $db->commit();
            }
        } catch (Throwable $e) {
            if ($own) {
                $db->rollBack();
            }
            throw $e;
        }
        return $code;
    }

    /** Mért érték rögzítése: eltérés és megfelelés számolva, ha van határ. */
    public static function recordFaiMeasured(PDO $db, int $itemId, ?float $measured, string $manualResult): void
    {
        $stmt = $db->prepare('SELECT * FROM fai_items WHERE id = :id');
        $stmt->execute(['id' => $itemId]);
        $item = $stmt->fetch();
        if (!$item) {
            return;
        }
        $deviation = ($measured !== null && $item['nominal'] !== null)
            ? $measured - (float)$item['nominal'] : null;
        if ($measured !== null && $item['lower_limit'] !== null && $item['upper_limit'] !== null) {
            $result = ($measured >= (float)$item['lower_limit'] && $measured <= (float)$item['upper_limit'])
                ? 'pass' : 'fail';
        } else {
            $result = in_array($manualResult, ['pass', 'fail', 'na'], true) ? $manualResult : 'pending';
        }
        $db->prepare('UPDATE fai_items SET measured = :m, deviation = :d, result = :r WHERE id = :id')
            ->execute(['m' => $measured, 'd' => $deviation, 'r' => $result, 'id' => $itemId]);
    }

    public static function updateFaiStatus(PDO $db, int $id, string $status): void
    {
        $db->prepare('UPDATE fai_reports SET status = :s WHERE id = :id')
            ->execute(['s' => $status, 'id' => $id]);
    }

    public static function supplierInspections(PDO $db, int $limit = 20): array
    {
        $stmt = $db->prepare(
            "SELECT si.*, pa.name AS partner_name, i.name AS item_name
             FROM supplier_inspections si
             LEFT JOIN partners pa ON pa.id = si.partner_id
             LEFT JOIN items i ON i.id = si.item_id
             ORDER BY si.inspected_at DESC, si.id DESC LIMIT :lim"
        );
        $stmt->bindValue('lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function createSupplierInspection(PDO $db, ?int $partnerId, ?int $itemId,
        string $lotCode, int $received, int $inspected, int $defective, string $inspector): string
    {
        $result = $defective === 0 ? 'accepted' : ($inspected > 0 && $defective / $inspected <= 0.02
            ? 'conditional' : 'rejected');
        $db->prepare(
            'INSERT INTO supplier_inspections
                (partner_id, item_id, lot_code, received_qty, inspected_qty, defective_qty, result, inspector)
             VALUES (:pa, :i, :l, :r, :ins, :d, :res, :by)'
        )->execute(['pa' => $partnerId, 'i' => $itemId, 'l' => $lotCode, 'r' => $received,
                    'ins' => $inspected, 'd' => $defective, 'res' => $result, 'by' => $inspector]);
        return $result;
    }

    /** Beszállítói scorecard: PPM és A/B/C minősítés a bejövő ellenőrzésekből. */
    public static function supplierScorecard(PDO $db): array
    {
        $rows = $db->query(
            "SELECT pa.id, pa.code, pa.name,
                    COUNT(si.id) AS inspections,
                    COALESCE(SUM(si.received_qty), 0) AS received,
                    COALESCE(SUM(si.defective_qty), 0) AS defective,
                    COALESCE(SUM(si.result = 'rejected'), 0) AS rejected_lots
             FROM partners pa
             LEFT JOIN supplier_inspections si ON si.partner_id = pa.id
             WHERE pa.type IN ('supplier', 'both') AND pa.active = 1
             GROUP BY pa.id, pa.code, pa.name ORDER BY pa.name ASC"
        )->fetchAll();
        foreach ($rows as &$row) {
            $received = (int)$row['received'];
            $row['ppm'] = $received > 0 ? (int)round((int)$row['defective'] / $received * 1000000) : null;
            $row['grade'] = $row['ppm'] === null ? 'none'
                : ($row['ppm'] <= 100 ? 'A' : ($row['ppm'] <= 1000 ? 'B' : 'C'));
        }
        return $rows;
    }

    public static function competencies(PDO $db): array
    {
        return $db->query(
            "SELECT c.*, m.name AS machine_name FROM competencies c
             LEFT JOIN machines m ON m.id = c.machine_id
             ORDER BY c.person ASC, c.skill ASC"
        )->fetchAll();
    }

    public static function createCompetency(PDO $db, string $person, string $skill,
        ?int $machineId, int $level, ?string $expires, string $trainer): void
    {
        $db->prepare(
            'INSERT INTO competencies (person, skill, machine_id, level, expires_date, trainer)
             VALUES (:p, :s, :m, :l, :e, :t)'
        )->execute(['p' => $person, 's' => $skill, 'm' => $machineId,
                    'l' => max(1, min(4, $level)), 'e' => $expires, 't' => $trainer]);
    }

    /** Kapuzás: önálló munkavégzés csak 3+ szinttel és érvényes képesítéssel. */
    public static function competencyStatus(array $row): string
    {
        $expires = $row['expires_date'] ?? null;
        if ($expires && $expires < date('Y-m-d')) {
            return 'expired';
        }
        if ($expires && $expires <= date('Y-m-d', strtotime('+30 days'))) {
            return 'expiring';
        }
        return 'valid';
    }

    public static function declarations(PDO $db): array
    {
        return $db->query(
            "SELECT d.*, pa.name AS partner_name, pr.name AS product_name
             FROM declarations d
             LEFT JOIN partners pa ON pa.id = d.partner_id
             LEFT JOIN products pr ON pr.id = d.product_id
             ORDER BY d.expires_date ASC, d.id ASC"
        )->fetchAll();
    }

    public static function createDeclaration(PDO $db, string $code, string $title, string $type,
        ?int $partnerId, ?int $productId, ?string $issued, ?string $expires): void
    {
        $db->prepare(
            'INSERT INTO declarations (code, title, type, partner_id, product_id, issued_date, expires_date)
             VALUES (:c, :t, :ty, :pa, :pr, :i, :e)'
        )->execute(['c' => $code, 't' => $title, 'ty' => $type, 'pa' => $partnerId,
                    'pr' => $productId, 'i' => $issued, 'e' => $expires]);
    }

    public static function declarationStatus(array $row): string
    {
        $expires = $row['expires_date'] ?? null;
        if (!$expires) {
            return 'valid';
        }
        if ($expires < date('Y-m-d')) {
            return 'expired';
        }
        if ($expires <= date('Y-m-d', strtotime('+60 days'))) {
            return 'expiring';
        }
        return 'valid';
    }

    public static function finishedLot(PDO $db, int $id): ?array
    {
        $stmt = $db->prepare(
            "SELECT fl.*, pr.name AS product_name, pr.code AS product_code,
                    o.code AS order_code, pa.name AS partner_name, pa.code AS partner_code
             FROM finished_lots fl
             LEFT JOIN products pr ON pr.id = fl.product_id
             LEFT JOIN orders o ON o.id = fl.order_id
             LEFT JOIN partners pa ON pa.id = fl.partner_id
             WHERE fl.id = :id"
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    // --- Tisztatér: line clearance és tisztítás-napló ---

    public static function lineClearances(PDO $db, int $limit = 20): array
    {
        $stmt = $db->prepare(
            "SELECT lc.*, cr.code AS room_code, m.name AS machine_name
             FROM line_clearances lc
             LEFT JOIN cleanrooms cr ON cr.id = lc.cleanroom_id
             LEFT JOIN machines m ON m.id = lc.machine_id
             ORDER BY lc.id DESC LIMIT :lim"
        );
        $stmt->bindValue('lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function createLineClearance(PDO $db, ?int $roomId, ?int $machineId,
        string $fromProduct, string $toProduct, array $checks, string $performedBy): void
    {
        $db->prepare(
            'INSERT INTO line_clearances
                (cleanroom_id, machine_id, from_product, to_product, prev_removed, docs_updated,
                 labels_removed, material_cleared, cleaning_done, performed_by, status)
             VALUES (:r, :m, :fp, :tp, :c1, :c2, :c3, :c4, :c5, :by, :s)'
        )->execute(['r' => $roomId, 'm' => $machineId, 'fp' => $fromProduct, 'tp' => $toProduct,
                    'c1' => !empty($checks['prev_removed']) ? 1 : 0,
                    'c2' => !empty($checks['docs_updated']) ? 1 : 0,
                    'c3' => !empty($checks['labels_removed']) ? 1 : 0,
                    'c4' => !empty($checks['material_cleared']) ? 1 : 0,
                    'c5' => !empty($checks['cleaning_done']) ? 1 : 0,
                    'by' => $performedBy, 's' => 'pending']);
    }

    /** Két személyes jóváhagyás: a jóváhagyó nem lehet a végrehajtó. */
    public static function approveLineClearance(PDO $db, int $id, string $verifiedBy, bool $approve): ?string
    {
        $stmt = $db->prepare('SELECT * FROM line_clearances WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        if (!$row || $row['status'] !== 'pending') {
            return 'not_pending';
        }
        if (mb_strtolower(trim($verifiedBy)) === mb_strtolower(trim((string)$row['performed_by']))) {
            return 'same_person';
        }
        if ($approve && !((int)$row['prev_removed'] && (int)$row['docs_updated']
            && (int)$row['labels_removed'] && (int)$row['material_cleared'] && (int)$row['cleaning_done'])) {
            return 'incomplete';
        }
        $db->prepare(
            'UPDATE line_clearances SET status = :s, verified_by = :v, verified_at = NOW() WHERE id = :id'
        )->execute(['s' => $approve ? 'approved' : 'rejected', 'v' => $verifiedBy, 'id' => $id]);
        return null;
    }

    public static function cleaningLogs(PDO $db, int $limit = 20): array
    {
        $stmt = $db->prepare(
            "SELECT cl.*, cr.code AS room_code FROM cleaning_logs cl
             LEFT JOIN cleanrooms cr ON cr.id = cl.cleanroom_id
             ORDER BY cl.cleaned_at DESC, cl.id DESC LIMIT :lim"
        );
        $stmt->bindValue('lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function createCleaningLog(PDO $db, ?int $roomId, string $method, string $agent,
        string $performedBy, string $verifiedBy, ?string $nextDue): void
    {
        $db->prepare(
            'INSERT INTO cleaning_logs (cleanroom_id, method, agent, performed_by, verified_by, next_due_date)
             VALUES (:r, :m, :a, :by, :v, :n)'
        )->execute(['r' => $roomId, 'm' => $method, 'a' => $agent,
                    'by' => $performedBy, 'v' => $verifiedBy, 'n' => $nextDue]);
    }

    // --- Második kör: audit/LPA, ECN, diszpozíció, validáció, EDI/ASN ---

    public static function audits(PDO $db): array
    {
        return $db->query(
            "SELECT a.*,
                    (SELECT COUNT(*) FROM audit_findings f WHERE f.audit_id = a.id) AS finding_count,
                    (SELECT COUNT(*) FROM audit_findings f WHERE f.audit_id = a.id AND f.status = 'open') AS open_count,
                    (SELECT COUNT(*) FROM audit_findings f WHERE f.audit_id = a.id AND f.result = 'conform') AS conform_count,
                    (SELECT COUNT(*) FROM audit_findings f WHERE f.audit_id = a.id AND f.result IN ('minor','major')) AS nonconform_count
             FROM audits a ORDER BY a.planned_date ASC, a.id DESC"
        )->fetchAll();
    }

    public static function auditFindings(PDO $db, int $auditId): array
    {
        $stmt = $db->prepare('SELECT * FROM audit_findings WHERE audit_id = :id ORDER BY id ASC');
        $stmt->execute(['id' => $auditId]);
        return $stmt->fetchAll();
    }

    public static function createAudit(PDO $db, string $type, string $area, ?string $planned, string $auditor): string
    {
        $code = 'AUD-' . date('Y') . '-' . str_pad((string)random_int(1, 9999), 4, '0', STR_PAD_LEFT);
        $db->prepare('INSERT INTO audits (code, type, area, planned_date, auditor, status) VALUES (:c,:t,:a,:p,:au,:s)')
            ->execute(['c' => $code, 't' => $type, 'a' => $area, 'p' => $planned, 'au' => $auditor, 's' => 'planned']);
        return $code;
    }

    public static function createAuditFinding(PDO $db, int $auditId, string $checkpoint, string $result,
        string $finding, string $action, string $owner, ?string $due): void
    {
        $status = $result === 'conform' || $result === 'na' ? 'closed' : 'open';
        $db->prepare(
            'INSERT INTO audit_findings (audit_id, checkpoint, result, finding, action, owner, due_date, status)
             VALUES (:a,:c,:r,:f,:ac,:o,:d,:s)'
        )->execute(['a' => $auditId, 'c' => $checkpoint, 'r' => $result, 'f' => $finding,
                    'ac' => $action, 'o' => $owner, 'd' => $due, 's' => $status]);
        $db->prepare("UPDATE audits SET status = 'in_progress' WHERE id = :id AND status = 'planned'")
            ->execute(['id' => $auditId]);
    }

    public static function closeAuditFinding(PDO $db, int $id): void
    {
        $db->prepare("UPDATE audit_findings SET status = 'closed' WHERE id = :id")->execute(['id' => $id]);
    }

    /** Kapu: audit csak megállapítással és nyitott tétel nélkül zárható; pontszám számolva. */
    public static function closeAudit(PDO $db, int $id): ?string
    {
        $stmt = $db->prepare('SELECT * FROM audits WHERE id = :id');
        $stmt->execute(['id' => $id]);
        if (!$stmt->fetch()) {
            return 'no_findings';
        }
        $counts = $db->prepare(
            "SELECT COUNT(*) AS total,
                    SUM(status = 'open') AS open_count,
                    SUM(result = 'conform') AS conform_count,
                    SUM(result IN ('minor','major')) AS nonconform_count
             FROM audit_findings WHERE audit_id = :id"
        );
        $counts->execute(['id' => $id]);
        $row = $counts->fetch();
        if ((int)$row['total'] === 0) {
            return 'no_findings';
        }
        if ((int)$row['open_count'] > 0) {
            return 'open_findings';
        }
        $scored = (int)$row['conform_count'] + (int)$row['nonconform_count'];
        $score = $scored > 0 ? round((int)$row['conform_count'] / $scored * 100, 1) : null;
        $db->prepare("UPDATE audits SET status = 'closed', score_percent = :s WHERE id = :id")
            ->execute(['s' => $score, 'id' => $id]);
        return null;
    }

    public static function ecnChanges(PDO $db): array
    {
        return $db->query(
            "SELECT e.*, pr.name AS product_name, pp.status AS ppap_status,
                    pp.elements_done AS ppap_elements
             FROM ecn_changes e
             LEFT JOIN products pr ON pr.id = e.product_id
             LEFT JOIN ppap_packages pp ON pp.id = e.ppap_id
             ORDER BY e.due_date ASC, e.id DESC"
        )->fetchAll();
    }

    public static function createEcn(PDO $db, string $title, ?int $productId, string $process,
        string $risk, bool $ppapRequired, ?int $ppapId, string $customerApproval,
        string $owner, ?string $due): string
    {
        $code = 'ECN-' . date('Y') . '-' . str_pad((string)random_int(1, 9999), 4, '0', STR_PAD_LEFT);
        if ($ppapRequired && $customerApproval === 'not_required') {
            $customerApproval = 'pending';
        }
        $db->prepare(
            'INSERT INTO ecn_changes (code, title, product_id, process_desc, risk_level, ppap_required,
                ppap_id, customer_approval, status, owner, due_date)
             VALUES (:c,:t,:pr,:p,:r,:req,:pp,:ca,:s,:o,:d)'
        )->execute(['c' => $code, 't' => $title, 'pr' => $productId, 'p' => $process, 'r' => $risk,
                    'req' => $ppapRequired ? 1 : 0, 'pp' => $ppapId, 'ca' => $customerApproval,
                    's' => 'draft', 'o' => $owner, 'd' => $due]);
        return $code;
    }

    /** PPAP-kapu: bevezetés/lezárás csak kész újrabeküldéssel és vevői jóváhagyással. */
    public static function updateEcnStatus(PDO $db, int $id, string $status, string $customerApproval): ?string
    {
        $stmt = $db->prepare(
            'SELECT e.*, pp.status AS ppap_status FROM ecn_changes e
             LEFT JOIN ppap_packages pp ON pp.id = e.ppap_id WHERE e.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $ecn = $stmt->fetch();
        if (!$ecn) {
            return 'ppap_gate';
        }
        if (in_array($status, ['implemented', 'closed'], true) && (int)$ecn['ppap_required'] === 1) {
            $ppapOk = in_array($ecn['ppap_status'] ?? '', ['approved', 'conditional'], true);
            if (!$ppapOk || $customerApproval !== 'approved') {
                return 'ppap_gate';
            }
        }
        $db->prepare('UPDATE ecn_changes SET status = :s, customer_approval = :ca WHERE id = :id')
            ->execute(['s' => $status, 'ca' => $customerApproval, 'id' => $id]);
        return null;
    }

    /** ECN-kapu a PPAP oldalon: jóváhagyás csak 18/18 elemmel, ha ECN újrabeküldést kér. */
    public static function ppapEcnGate(PDO $db, int $ppapId, string $newStatus, int $elementsDone): bool
    {
        if (!in_array($newStatus, ['approved', 'conditional'], true) || $elementsDone >= 18) {
            return false;
        }
        $stmt = $db->prepare(
            "SELECT COUNT(*) FROM ecn_changes WHERE ppap_id = :id AND ppap_required = 1 AND status != 'closed'"
        );
        $stmt->execute(['id' => $ppapId]);
        return (int)$stmt->fetchColumn() > 0;
    }

    public static function dispositions(PDO $db): array
    {
        return $db->query(
            "SELECT d.*, ml.code AS material_code, fl.code AS finished_code
             FROM dispositions d
             LEFT JOIN material_lots ml ON ml.id = d.material_lot_id
             LEFT JOIN finished_lots fl ON fl.id = d.finished_lot_id
             ORDER BY d.due_date ASC, d.id DESC"
        )->fetchAll();
    }

    public static function createDisposition(PDO $db, ?int $materialLotId, ?int $finishedLotId,
        string $location, string $reason, float $qty, string $owner, ?string $due): string
    {
        $code = 'Q-' . date('Y') . '-' . str_pad((string)random_int(1, 9999), 4, '0', STR_PAD_LEFT);
        $db->prepare(
            'INSERT INTO dispositions (code, material_lot_id, finished_lot_id, location, reason, qty, decision, status, owner, due_date)
             VALUES (:c,:m,:f,:l,:r,:q,:d,:s,:o,:due)'
        )->execute(['c' => $code, 'm' => $materialLotId, 'f' => $finishedLotId, 'l' => $location,
                    'r' => $reason, 'q' => $qty, 'd' => 'pending', 's' => 'open', 'o' => $owner, 'due' => $due]);
        // Karanténba vétel: a sarzs zárolódik.
        if ($materialLotId) {
            $db->prepare("UPDATE material_lots SET status = 'quarantine' WHERE id = :id")->execute(['id' => $materialLotId]);
        }
        if ($finishedLotId) {
            $db->prepare("UPDATE finished_lots SET status = 'quarantine' WHERE id = :id")->execute(['id' => $finishedLotId]);
        }
        return $code;
    }

    /** Döntés és lezárás; a döntés visszahat a sarzs állapotára. */
    public static function decideDisposition(PDO $db, int $id, string $decision, bool $close): ?string
    {
        $stmt = $db->prepare('SELECT * FROM dispositions WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        if (!$row) {
            return 'no_decision';
        }
        if ($close && $decision === 'pending') {
            return 'no_decision';
        }
        $materialStatus = match ($decision) {
            'use_as_is' => 'approved',
            'scrap', 'return' => 'rejected',
            default => 'quarantine',
        };
        $finishedStatus = match ($decision) {
            'use_as_is' => 'in_stock',
            'scrap', 'return' => 'scrapped',
            default => 'quarantine',
        };
        if ($row['material_lot_id']) {
            $db->prepare('UPDATE material_lots SET status = :s WHERE id = :id')
                ->execute(['s' => $materialStatus, 'id' => (int)$row['material_lot_id']]);
        }
        if ($row['finished_lot_id']) {
            $db->prepare('UPDATE finished_lots SET status = :s WHERE id = :id')
                ->execute(['s' => $finishedStatus, 'id' => (int)$row['finished_lot_id']]);
        }
        $db->prepare('UPDATE dispositions SET decision = :d, status = :s WHERE id = :id')
            ->execute(['d' => $decision, 's' => $close ? 'closed' : ($decision === 'pending' ? 'open' : 'decided'),
                       'id' => $id]);
        return null;
    }

    public const VALIDATION_PHASES = ['DQ', 'IQ', 'OQ', 'PQ', 'PV'];

    public static function validations(PDO $db): array
    {
        return $db->query(
            "SELECT v.*, cr.code AS room_code, m.name AS machine_name
             FROM validations v
             LEFT JOIN cleanrooms cr ON cr.id = v.cleanroom_id
             LEFT JOIN machines m ON m.id = v.machine_id
             ORDER BY v.requal_due_date ASC, v.id DESC"
        )->fetchAll();
    }

    /** Fázissorrend-kapu: jóváhagyás csak az előző fázis jóváhagyása után. */
    public static function createValidation(PDO $db, string $subject, ?int $roomId, ?int $machineId,
        string $phase, string $status, string $protocol, ?string $requalDue, string $owner): ?string
    {
        if ($status === 'approved') {
            $idx = array_search($phase, self::VALIDATION_PHASES, true);
            if ($idx !== false && $idx > 0) {
                $stmt = $db->prepare(
                    "SELECT COUNT(*) FROM validations WHERE subject = :s AND phase = :p AND status = 'approved'"
                );
                $stmt->execute(['s' => $subject, 'p' => self::VALIDATION_PHASES[$idx - 1]]);
                if ((int)$stmt->fetchColumn() === 0) {
                    return 'phase_order';
                }
            }
        }
        $code = 'VAL-' . date('Y') . '-' . str_pad((string)random_int(1, 9999), 4, '0', STR_PAD_LEFT);
        $db->prepare(
            'INSERT INTO validations (code, subject, cleanroom_id, machine_id, phase, status, protocol_no, requal_due_date, owner)
             VALUES (:c,:s,:r,:m,:p,:st,:pr,:due,:o)'
        )->execute(['c' => $code, 's' => $subject, 'r' => $roomId, 'm' => $machineId, 'p' => $phase,
                    'st' => $status, 'pr' => $protocol, 'due' => $requalDue, 'o' => $owner]);
        return null;
    }

    public static function validationStatus(array $row): string
    {
        $due = $row['requal_due_date'] ?? null;
        if (!$due) {
            return 'valid';
        }
        if ($due < date('Y-m-d')) {
            return 'expired';
        }
        if ($due <= date('Y-m-d', strtotime('+60 days'))) {
            return 'expiring';
        }
        return 'valid';
    }

    public static function ediMessages(PDO $db, int $limit = 30): array
    {
        $stmt = $db->prepare(
            "SELECT e.*, pa.name AS partner_name, pr.name AS product_name, fl.code AS finished_code
             FROM edi_messages e
             LEFT JOIN partners pa ON pa.id = e.partner_id
             LEFT JOIN products pr ON pr.id = e.product_id
             LEFT JOIN finished_lots fl ON fl.id = e.finished_lot_id
             ORDER BY e.due_date ASC, e.id DESC LIMIT :lim"
        );
        $stmt->bindValue('lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function createEdiMessage(PDO $db, string $type, ?int $partnerId, ?int $productId,
        ?int $finishedLotId, int $qty, ?string $due, string $status, string $reference): string
    {
        $code = ($type === 'asn' ? 'ASN-' : 'DEL-') . date('Y') . '-'
            . str_pad((string)random_int(1, 9999), 4, '0', STR_PAD_LEFT);
        $db->prepare(
            'INSERT INTO edi_messages (code, type, partner_id, product_id, finished_lot_id, qty, due_date, status, reference)
             VALUES (:c,:t,:pa,:pr,:f,:q,:d,:s,:r)'
        )->execute(['c' => $code, 't' => $type, 'pa' => $partnerId, 'pr' => $productId,
                    'f' => $finishedLotId, 'q' => $qty, 'd' => $due, 's' => $status, 'r' => $reference]);
        if ($type === 'asn' && $finishedLotId && $status === 'shipped') {
            $db->prepare("UPDATE finished_lots SET asn_status = 'sent', status = 'shipped' WHERE id = :id")
                ->execute(['id' => $finishedLotId]);
        }
        return $code;
    }
}
