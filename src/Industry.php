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
}
