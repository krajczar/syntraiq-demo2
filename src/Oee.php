<?php
declare(strict_types=1);

/**
 * OEE veszteségbontás (TPM / Six Big Losses) és élő folyamatképesség
 * (Cp/Cpk, Pp/Ppk) származtatott információként (2026-12-24).
 *
 * OEE-modell gépenként, időszakonként (műszak = utolsó 8 óra,
 * nap = utolsó 24 óra, hét = utolsó 7 nap):
 *
 *   PPT   = tervezett termelési idő (perc) = az időszak hossza.
 *           Feltételezés: folyamatos üzem az időszakban; tervezett
 *           leállás (szünet, karbantartási ablak) nincs levonva,
 *           mert ilyen adatot a rendszer még nem rögzít.
 *   L1    = meghibásodás (downtime_events: breakdown)
 *   L2    = beállítás/átállás (downtime_events: setup)
 *   OT    = üzemidő = PPT − L1 − L2
 *   A     = rendelkezésre állás = OT / PPT
 *   L3    = üresjárat / kis megállás (downtime_events: minor_stop)
 *   ideal = összes darab × ideális ciklusidő / fészekszám (perc)
 *           ideális ciklusidő: a gép aktuális rendelése termékének
 *           névleges ciklusideje (products.cycle_time), fészekszám
 *           ugyanonnan. Darabszám: telemetria (good+scrap), annak
 *           hiányában gyártási rögzítés (production_entries).
 *   L4    = sebességveszteség = OT − L3 − ideal (alsó korlát 0;
 *           ha ideal > OT − L3, a teljesítmény 100%-on sapkázott,
 *           és ezt a felület jelzi — adatminőségi figyelmeztetés)
 *   P     = teljesítmény = ideal / OT (sapka 100%)
 *   L5    = folyamatselej ideje = folyamatselej × ideális ciklus / fészek
 *   L6    = indítási selejt ideje, ugyanígy; indítási selejt csak
 *           production_entries reason='startup' rögzítésből ismert,
 *           telemetriából nem különíthető el (őszintén jelölve).
 *   Q     = minőség = jó / (jó + selejt)
 *   OEE   = A × P × Q = értékes idő / PPT, ahol
 *           értékes idő = jó darab × ideális ciklus / fészek.
 *   Ellenőrzés: L1+L2+L3+L4+L5+L6+értékes idő = PPT
 *   (sapkázott teljesítmény esetén az azonosság nem áll fenn,
 *   a különbözet a 'capped' jelzés mellett értelmezendő).
 *
 * Élő Cpk: a meglévő SPC statisztikára épül
 * (CleanExtensions::spcStats — within szigma MRbar/1,128,
 * overall szigma minta-szórás), közös adatforrással:
 *   - measurements: termék × jellemző, tűrés a mérésdefinícióból;
 *   - telemetria ciklusidő gépenként: névleges a termék
 *     ciklusideje, tűrés ±10% (becslés, felületen jelölve).
 * Képességsávok (AIAG SPC): Cpk < 1,00 nem képes;
 * 1,00–1,33 határeset; 1,33–1,67 képes; ≥ 1,67 kiváló.
 * Trend: az adatsor első és második felének Cpk-különbsége;
 * riasztás, ha Cpk < 1,33 vagy a trend −0,10 alatt van.
 */
final class Oee
{
    /** Időszakok percben: műszak / nap / hét (gördülő ablak). */
    public const PERIODS = ['shift' => 480, 'day' => 1440, 'week' => 10080];

    /** Állásidő-kategóriák (Six Big Losses 1–3; 4–6 számított). */
    public const DOWNTIME_CATEGORIES = ['breakdown', 'setup', 'minor_stop'];

    /** Ciklusidő-Cpk tűrése a névleges arányában (becslés). */
    public const CYCLE_TOLERANCE_RATIO = 0.10;

    /**
     * Egy gép OEE-bontása az időszakra. Tiszta számítás, adatbázis
     * nélkül is tesztelhető.
     *
     * @param array{breakdown:float,setup:float,minor_stop:float} $downtime perc
     * @return array<string, float|bool|null>
     */
    public static function compute(int $plannedMinutes, array $downtime,
        int $good, int $scrapProcess, int $scrapStartup,
        float $idealCycleSec, int $cavities): array
    {
        $ppt = max(0, $plannedMinutes);
        $l1 = max(0.0, (float)($downtime['breakdown'] ?? 0));
        $l2 = max(0.0, (float)($downtime['setup'] ?? 0));
        $l3 = max(0.0, (float)($downtime['minor_stop'] ?? 0));
        $ot = max(0.0, $ppt - $l1 - $l2);
        $total = $good + $scrapProcess + $scrapStartup;
        $perPieceMin = ($idealCycleSec > 0 && $cavities > 0)
            ? $idealCycleSec / $cavities / 60.0 : 0.0;
        $ideal = $total * $perPieceMin;
        $valuable = $good * $perPieceMin;
        $l5 = $scrapProcess * $perPieceMin;
        $l6 = $scrapStartup * $perPieceMin;
        $speedRaw = $ot - $l3 - $ideal;
        $capped = $perPieceMin > 0 && $speedRaw < 0;
        // Ideális ciklusidő nélkül a sebesség- és selejtveszteség,
        // valamint az értékes idő nem számolható: null, nem nulla.
        $l4 = $perPieceMin > 0 ? max(0.0, $speedRaw) : null;

        $availability = $ppt > 0 ? $ot / $ppt : null;
        $performance = $ot > 0 && $perPieceMin > 0
            ? min(1.0, $ideal / $ot) : null;
        $quality = $total > 0 ? $good / $total : null;
        $oee = ($availability !== null && $performance !== null && $quality !== null)
            ? $availability * $performance * $quality : null;

        return [
            'planned_minutes' => (float)$ppt,
            'operating_minutes' => $ot,
            'loss_breakdown' => $l1,
            'loss_setup' => $l2,
            'loss_minor_stop' => $l3,
            'loss_speed' => $l4,
            'loss_scrap_process' => $perPieceMin > 0 ? $l5 : null,
            'loss_scrap_startup' => $perPieceMin > 0 ? $l6 : null,
            'valuable_minutes' => $perPieceMin > 0 ? $valuable : null,
            'ideal_minutes' => $perPieceMin > 0 ? $ideal : null,
            'availability' => $availability,
            'performance' => $performance,
            'quality' => $quality,
            'oee' => $oee,
            'good' => (float)$good,
            'scrap_process' => (float)$scrapProcess,
            'scrap_startup' => (float)$scrapStartup,
            'capped' => $capped,
            'has_counts' => $total > 0,
            'has_ideal_cycle' => $perPieceMin > 0,
        ];
    }

    /** Képességsáv Cpk alapján (AIAG SPC küszöbök). */
    public static function capabilityBand(?float $cpk): ?string
    {
        if ($cpk === null) {
            return null;
        }
        return match (true) {
            $cpk < 1.0 => 'not_capable',
            $cpk < 1.33 => 'marginal',
            $cpk < 1.67 => 'capable',
            default => 'excellent',
        };
    }

    /**
     * Gépenkénti OEE-bontás az időszakra, összesítővel.
     *
     * @return array{period:string,from:string,to:string,machines:array,total:array}
     */
    public static function breakdown(PDO $db, string $period): array
    {
        $minutes = self::PERIODS[$period] ?? self::PERIODS['day'];
        $to = new DateTimeImmutable();
        $from = $to->modify("-{$minutes} minutes");
        $fromSql = $from->format('Y-m-d H:i:s');
        $toSql = $to->format('Y-m-d H:i:s');

        $machines = $db->query(
            'SELECT m.id, m.name, m.status, m.cycle_time AS machine_cycle_time,
                    p.cycle_time AS nominal_cycle_time, p.cavities,
                    p.name AS product_name
             FROM machines m
             LEFT JOIN orders o ON o.id = m.current_order_id
             LEFT JOIN products p ON p.id = o.product_id
             WHERE m.active = 1 ORDER BY m.name'
        )->fetchAll();

        $downtime = [];
        if (self::tableExists($db, 'downtime_events')) {
            $stmt = $db->prepare(
                'SELECT machine_id, category, SUM(minutes) AS minutes
                 FROM downtime_events
                 WHERE started_at >= :from AND started_at < :to
                 GROUP BY machine_id, category'
            );
            $stmt->execute(['from' => $fromSql, 'to' => $toSql]);
            foreach ($stmt->fetchAll() as $row) {
                $downtime[(int)$row['machine_id']][(string)$row['category']]
                    = (float)$row['minutes'];
            }
        }

        $rows = [];
        foreach ($machines as $machine) {
            $id = (int)$machine['id'];
            [$good, $scrap, $source] = self::counts($db, $id, $fromSql, $toSql);
            $startup = self::startupScrap($db, $id, $fromSql, $toSql);
            // Az indítási selejt a telemetriai selejt része lehet;
            // külön rögzítésből csak annyit különítünk el, amennyi
            // a selejtösszegbe belefér.
            $startup = min($startup, $scrap);
            $idealCycle = (float)($machine['nominal_cycle_time'] ?? 0);
            $cavities = (int)($machine['cavities'] ?? 0);
            $calc = self::compute($minutes, $downtime[$id] ?? [],
                $good, $scrap - $startup, $startup, $idealCycle, $cavities);
            $rows[] = $calc + [
                'machine_id' => $id,
                'machine_name' => (string)$machine['name'],
                'status' => (string)$machine['status'],
                'product_name' => $machine['product_name'],
                'ideal_cycle_sec' => $idealCycle > 0 ? $idealCycle : null,
                'cavities' => $cavities > 0 ? $cavities : null,
                'count_source' => $source,
                'andon_calls' => self::andonCalls($db, $id, $fromSql, $toSql),
            ];
        }

        // Összesítő: az összetevők időösszegeiből (nem átlagok átlaga),
        // csak az ideális ciklusidővel rendelkező gépekre, hogy a
        // teljesítmény és az OEE ugyanarra a gépkörre vonatkozzon.
        // Ha egy gépen sincs ideális ciklus, minden gép szerepel,
        // a teljesítmény és az OEE ilyenkor nem számolható.
        $known = array_values(array_filter(
            $rows, fn(array $row): bool => $row['has_ideal_cycle']));
        $base = $known ?: $rows;
        $sum = fn(string $key): float => array_sum(array_column($base, $key));
        $ppt = $sum('planned_minutes');
        $ot = $sum('operating_minutes');
        $ideal = $sum('ideal_minutes');
        $goodTotal = (int)$sum('good');
        $scrapTotal = (int)($sum('scrap_process') + $sum('scrap_startup'));
        $total = [
            'planned_minutes' => $ppt,
            'operating_minutes' => $ot,
            'loss_breakdown' => $sum('loss_breakdown'),
            'loss_setup' => $sum('loss_setup'),
            'loss_minor_stop' => $sum('loss_minor_stop'),
            'loss_speed' => $sum('loss_speed'),
            'loss_scrap_process' => $sum('loss_scrap_process'),
            'loss_scrap_startup' => $sum('loss_scrap_startup'),
            'valuable_minutes' => $sum('valuable_minutes'),
            'availability' => $ppt > 0 ? $ot / $ppt : null,
            'performance' => $ot > 0 ? min(1.0, $ideal / $ot) : null,
            'quality' => ($goodTotal + $scrapTotal) > 0
                ? $goodTotal / ($goodTotal + $scrapTotal) : null,
        ];
        $total['oee'] = ($total['availability'] !== null
            && $total['performance'] !== null && $total['quality'] !== null)
            ? $total['availability'] * $total['performance'] * $total['quality']
            : null;
        $total['machines_included'] = count($base);
        $total['machines_total'] = count($rows);

        return [
            'period' => $period,
            'from' => $fromSql,
            'to' => $toSql,
            'machines' => $rows,
            'total' => $total,
        ];
    }

    /** Jó/selejt darab: telemetria, hiányában gyártási rögzítés. */
    private static function counts(PDO $db, int $machineId,
        string $from, string $to): array
    {
        $stmt = $db->prepare(
            'SELECT COALESCE(SUM(good),0) AS good, COALESCE(SUM(scrap),0) AS scrap,
                    COUNT(*) AS rows_count
             FROM telemetry
             WHERE machine_id = :m AND ts >= :from AND ts < :to'
        );
        $stmt->execute(['m' => $machineId, 'from' => $from, 'to' => $to]);
        $row = $stmt->fetch();
        if ((int)$row['rows_count'] > 0) {
            return [(int)$row['good'], (int)$row['scrap'], 'telemetry'];
        }
        $stmt = $db->prepare(
            'SELECT COALESCE(SUM(pe.good),0) AS good,
                    COALESCE(SUM(pe.scrap),0) AS scrap
             FROM production_entries pe
             JOIN orders o ON o.id = pe.order_id
             WHERE o.machine_id = :m AND pe.created_at >= :from
               AND pe.created_at < :to'
        );
        $stmt->execute(['m' => $machineId, 'from' => $from, 'to' => $to]);
        $row = $stmt->fetch();
        $good = (int)$row['good'];
        $scrap = (int)$row['scrap'];
        return [$good, $scrap, ($good + $scrap) > 0 ? 'production_entries' : 'none'];
    }

    /** Indítási selejt külön rögzítésből (reason='startup'). */
    private static function startupScrap(PDO $db, int $machineId,
        string $from, string $to): int
    {
        $stmt = $db->prepare(
            "SELECT COALESCE(SUM(pe.scrap),0)
             FROM production_entries pe
             JOIN orders o ON o.id = pe.order_id
             WHERE o.machine_id = :m AND pe.reason = 'startup'
               AND pe.created_at >= :from AND pe.created_at < :to"
        );
        $stmt->execute(['m' => $machineId, 'from' => $from, 'to' => $to]);
        return (int)$stmt->fetchColumn();
    }

    private static function andonCalls(PDO $db, int $machineId,
        string $from, string $to): int
    {
        if (!self::tableExists($db, 'andon_calls')) {
            return 0;
        }
        $stmt = $db->prepare(
            'SELECT COUNT(*) FROM andon_calls
             WHERE machine_id = :m AND created_at >= :from AND created_at < :to'
        );
        $stmt->execute(['m' => $machineId, 'from' => $from, 'to' => $to]);
        return (int)$stmt->fetchColumn();
    }

    /** Állásidő-esemény rögzítése. Hiba esetén nyelvi kulcsot ad vissza. */
    public static function recordDowntime(PDO $db, int $machineId,
        string $category, int $minutes, string $note, string $createdBy): ?string
    {
        if (!in_array($category, self::DOWNTIME_CATEGORIES, true)
            || $minutes < 1 || $minutes > 10080) {
            return 'oee.downtime.error.invalid';
        }
        $stmt = $db->prepare('SELECT COUNT(*) FROM machines WHERE id = :id AND active = 1');
        $stmt->execute(['id' => $machineId]);
        if ((int)$stmt->fetchColumn() === 0) {
            return 'oee.downtime.error.machine';
        }
        $stmt = $db->prepare(
            'INSERT INTO downtime_events
                (machine_id, category, started_at, minutes, note, created_by)
             VALUES (:m, :c, NOW(), :min, :note, :by)'
        );
        $stmt->execute([
            'm' => $machineId, 'c' => $category, 'min' => $minutes,
            'note' => mb_substr(trim($note), 0, 300), 'by' => $createdBy,
        ]);
        return null;
    }

    /** Legutóbbi állásidő-események listához. */
    public static function recentDowntime(PDO $db, int $limit = 10): array
    {
        if (!self::tableExists($db, 'downtime_events')) {
            return [];
        }
        $stmt = $db->prepare(
            'SELECT d.*, m.name AS machine_name
             FROM downtime_events d JOIN machines m ON m.id = d.machine_id
             ORDER BY d.started_at DESC, d.id DESC LIMIT :lim'
        );
        $stmt->bindValue('lim', max(1, $limit), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Élő folyamatképesség minden mérési jellemzőre és gépi
     * ciklusidőre. Közös adatforrás az SPC szabályozókártyával
     * (measurements), illetve a telemetriával.
     *
     * @return array{measurements:array, cycle_times:array}
     */
    public static function capability(PDO $db): array
    {
        $measurementRows = [];
        foreach (CleanExtensions::spcOptions($db) as $option) {
            $rows = CleanExtensions::spcMeasurements(
                $db, (int)$option['product_id'], (string)$option['characteristic'], 200);
            $values = array_map(fn(array $r): float => (float)$r['measured'], $rows);
            $last = $rows ? $rows[count($rows) - 1] : null;
            $nominal = $last ? (float)$last['nominal'] : null;
            $tolerance = $last ? (float)$last['tolerance'] : null;
            $measurementRows[] = self::capabilityRow($values, $nominal, $tolerance) + [
                'product_code' => (string)$option['product_code'],
                'product_name' => (string)$option['product_name'],
                'characteristic' => (string)$option['characteristic'],
                'nominal' => $nominal,
                'tolerance' => $tolerance,
            ];
        }

        $cycleRows = [];
        $machines = $db->query(
            'SELECT m.id, m.name, m.cycle_time AS machine_cycle_time,
                    p.cycle_time AS nominal_cycle_time, p.name AS product_name
             FROM machines m
             LEFT JOIN orders o ON o.id = m.current_order_id
             LEFT JOIN products p ON p.id = o.product_id
             WHERE m.active = 1 ORDER BY m.name'
        )->fetchAll();
        foreach ($machines as $machine) {
            $stmt = $db->prepare(
                'SELECT cycle_time FROM telemetry
                 WHERE machine_id = :m AND cycle_time IS NOT NULL AND cycle_time > 0
                 ORDER BY ts DESC, id DESC LIMIT 500'
            );
            $stmt->execute(['m' => (int)$machine['id']]);
            $values = array_reverse(array_map(
                fn(array $r): float => (float)$r['cycle_time'], $stmt->fetchAll()));
            $nominal = (float)($machine['nominal_cycle_time'] ?? 0);
            if ($nominal <= 0) {
                $nominal = (float)$machine['machine_cycle_time'];
            }
            $tolerance = $nominal > 0 ? $nominal * self::CYCLE_TOLERANCE_RATIO : null;
            $cycleRows[] = self::capabilityRow($values, $nominal > 0 ? $nominal : null, $tolerance) + [
                'machine_name' => (string)$machine['name'],
                'product_name' => $machine['product_name'],
                'nominal' => $nominal > 0 ? $nominal : null,
                'tolerance' => $tolerance,
            ];
        }

        return ['measurements' => $measurementRows, 'cycle_times' => $cycleRows];
    }

    /**
     * Egy adatsor képessége: Cp/Cpk (within), Pp/Ppk (overall),
     * sáv, trend (második fél − első fél Cpk), riasztás.
     *
     * @param float[] $values időrendben
     */
    public static function capabilityRow(array $values,
        ?float $nominal, ?float $tolerance): array
    {
        $stats = CleanExtensions::spcStats($values, $nominal, $tolerance);
        $trend = null;
        $n = count($values);
        if ($n >= 10) {
            $half = intdiv($n, 2);
            $first = CleanExtensions::spcStats(
                array_slice($values, 0, $half), $nominal, $tolerance);
            $second = CleanExtensions::spcStats(
                array_slice($values, $half), $nominal, $tolerance);
            if ($first['cpk'] !== null && $second['cpk'] !== null) {
                $trend = $second['cpk'] - $first['cpk'];
            }
        }
        $cpk = $stats['cpk'];
        return [
            'n' => $n,
            'mean' => $stats['mean'],
            'cp' => $stats['cp'],
            'cpk' => $cpk,
            'pp' => $stats['pp'],
            'ppk' => $stats['ppk'],
            'band' => self::capabilityBand($cpk),
            'trend' => $trend,
            'alert' => $cpk !== null && ($cpk < 1.33 || ($trend !== null && $trend < -0.10)),
            'few_data' => $n < 25,
        ];
    }

    private static function tableExists(PDO $db, string $table): bool
    {
        $stmt = $db->prepare(
            'SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t'
        );
        $stmt->execute(['t' => $table]);
        return (int)$stmt->fetchColumn() > 0;
    }
}
