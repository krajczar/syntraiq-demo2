<?php
declare(strict_types=1);

/**
 * Tisztateres bővítések és SPC adatrétege (2026-12-23).
 *
 * - Szenzoros környezeti adatgyűjtés: cleanroom_sensors (token csak
 *   SHA-256 hash-ként), a mérés a meglévő cleanroom_readings táblába
 *   kerül, az értékelés az Industry::evaluateReading logikája.
 * - Mikrobiológiai monitoring: mintavételi pontok és eredmények
 *   (cleanroom_sampling_points / cleanroom_micro_results).
 * - SPC szabályozókártya a meglévő measurements adatokból:
 *   individuals chart, within sigma mozgó terjedelemből
 *   (MRbar / d2, d2 = 1.128 kettes alcsoportra), overall sigma
 *   minta-szórásból, Cp/Cpk (within) és Pp/Ppk (overall),
 *   Western Electric szabályok 1–4.
 *
 * A táblákat a tools/migrate-clean-extensions.php hozza létre.
 */
final class CleanExtensions
{
    /** Mikrobiológiai módszerek (nyelvi kulcs: cleanext.micro.method.*). */
    public const MICRO_METHODS = ['contact_plate', 'swab', 'air_active', 'air_passive', 'personnel'];

    /** Trendgrafikonon választható környezeti jellemzők. */
    public const TREND_METRICS = ['particles_05', 'temperature', 'humidity', 'pressure_diff'];

    // --- Szenzorok ---

    public static function sensors(PDO $db): array
    {
        return $db->query(
            "SELECT s.id, s.cleanroom_id, s.code, s.name, s.active, s.last_seen_at, s.created_at,
                    cr.code AS room_code, cr.name AS room_name
             FROM cleanroom_sensors s
             JOIN cleanrooms cr ON cr.id = s.cleanroom_id
             ORDER BY s.active DESC, cr.code ASC, s.code ASC"
        )->fetchAll();
    }

    /**
     * Új szenzor felvétele. A nyers token csak a visszatérési értékben
     * szerepel (egyszeri megjelenítésre); adatbázisba kizárólag a
     * SHA-256 hash kerül. Null, ha nincs ilyen tiszta tér.
     * @return array{code:string, token:string}|null
     */
    public static function createSensor(PDO $db, int $roomId, string $code, string $name): ?array
    {
        $stmt = $db->prepare('SELECT id FROM cleanrooms WHERE id = :id');
        $stmt->execute(['id' => $roomId]);
        if (!$stmt->fetch()) {
            return null;
        }
        $token = bin2hex(random_bytes(32));
        $db->prepare(
            'INSERT INTO cleanroom_sensors (cleanroom_id, code, name, token_hash, active)
             VALUES (:r, :c, :n, :h, 1)'
        )->execute(['r' => $roomId, 'c' => $code, 'n' => $name, 'h' => hash('sha256', $token)]);
        return ['code' => $code, 'token' => $token];
    }

    /**
     * Szenzortoken rotálása (a régi token azonnal érvényét veszti).
     * A nyers token csak a visszatérési értékben szerepel.
     * @return array{code:string, token:string}|null
     */
    public static function rotateSensorToken(PDO $db, int $sensorId): ?array
    {
        $stmt = $db->prepare('SELECT code FROM cleanroom_sensors WHERE id = :id');
        $stmt->execute(['id' => $sensorId]);
        $code = $stmt->fetchColumn();
        if ($code === false) {
            return null;
        }
        $token = bin2hex(random_bytes(32));
        $db->prepare('UPDATE cleanroom_sensors SET token_hash = :h WHERE id = :id')
            ->execute(['h' => hash('sha256', $token), 'id' => $sensorId]);
        return ['code' => (string)$code, 'token' => $token];
    }

    /** Szenzor aktiválása/inaktiválása; inaktív szenzor tokenje nem fogad adatot. */
    public static function setSensorActive(PDO $db, int $sensorId, bool $active): ?string
    {
        $stmt = $db->prepare('SELECT code FROM cleanroom_sensors WHERE id = :id');
        $stmt->execute(['id' => $sensorId]);
        $code = $stmt->fetchColumn();
        if ($code === false) {
            return null;
        }
        $db->prepare('UPDATE cleanroom_sensors SET active = :a WHERE id = :id')
            ->execute(['a' => $active ? 1 : 0, 'id' => $sensorId]);
        return (string)$code;
    }

    /**
     * Szenzor azonosítása nyers token alapján (hash-összehasonlítás
     * az adatbázisban). A visszaadott sor tartalmazza az active
     * jelzőt is; inaktív szenzort a hívó utasít el (401).
     */
    public static function sensorByToken(PDO $db, string $token): ?array
    {
        if ($token === '' || strlen($token) > 200) {
            return null;
        }
        $stmt = $db->prepare(
            'SELECT s.*, cr.code AS room_code
             FROM cleanroom_sensors s
             JOIN cleanrooms cr ON cr.id = s.cleanroom_id
             WHERE s.token_hash = :h'
        );
        $stmt->execute(['h' => hash('sha256', $token)]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Szenzoros mérés rögzítése a cleanroom_readings táblába, az
     * Industry értékelési logikájával (ok / alert / action).
     * A measured_by mezőbe a szenzor kódja kerül ("sensor:CODE"),
     * így a kézi és a szenzoros mérések megkülönböztethetők.
     * @return array{id:int, result:string}|null null, ha a tiszta tér nem létezik
     */
    public static function recordSensorReading(PDO $db, array $sensor, int $particles,
        float $temperature, float $humidity, float $pressure, ?string $measuredAt): ?array
    {
        $stmt = $db->prepare('SELECT * FROM cleanrooms WHERE id = :id');
        $stmt->execute(['id' => (int)$sensor['cleanroom_id']]);
        $room = $stmt->fetch();
        if (!$room) {
            return null;
        }
        $result = Industry::evaluateReading($room, $particles, $temperature, $humidity, $pressure);
        $own = !$db->inTransaction();
        if ($own) {
            $db->beginTransaction();
        }
        try {
            $db->prepare(
                'INSERT INTO cleanroom_readings
                    (cleanroom_id, particles_05, temperature, humidity, pressure_diff, result, measured_by, measured_at)
                 VALUES (:r, :p, :t, :h, :pd, :res, :by, :at)'
            )->execute([
                'r' => (int)$sensor['cleanroom_id'],
                'p' => $particles,
                't' => $temperature,
                'h' => $humidity,
                'pd' => $pressure,
                'res' => $result,
                'by' => 'sensor:' . (string)$sensor['code'],
                'at' => $measuredAt ?? date('Y-m-d H:i:s'),
            ]);
            $id = (int)$db->lastInsertId();
            $db->prepare('UPDATE cleanroom_sensors SET last_seen_at = NOW() WHERE id = :id')
                ->execute(['id' => (int)$sensor['id']]);
            if ($own) {
                $db->commit();
            }
        } catch (Throwable $e) {
            if ($own) {
                $db->rollBack();
            }
            throw $e;
        }
        return ['id' => $id, 'result' => $result];
    }

    /**
     * Szenzoros JSON törzs validálása. Kötelező mezők: particles_05,
     * temperature, humidity, pressure_diff; measured_at opcionális
     * (ISO-8601 vagy "Y-m-d H:i:s", legfeljebb 1 nap jövő és 366 nap múlt).
     * @return array{values:?array, error:?string} error = hibás mező neve
     */
    public static function validateSensorPayload(array $payload): array
    {
        $particles = $payload['particles_05'] ?? null;
        if (!is_numeric($particles) || (float)$particles != (int)(float)$particles
            || (float)$particles < 0 || (float)$particles > 2000000000) {
            return ['values' => null, 'error' => 'particles_05'];
        }
        $ranges = [
            'temperature' => [-40.0, 80.0],
            'humidity' => [0.0, 100.0],
            'pressure_diff' => [-200.0, 200.0],
        ];
        $values = ['particles_05' => (int)(float)$particles];
        foreach ($ranges as $field => [$min, $max]) {
            $raw = $payload[$field] ?? null;
            if (!is_numeric($raw) || (float)$raw < $min || (float)$raw > $max) {
                return ['values' => null, 'error' => $field];
            }
            $values[$field] = (float)$raw;
        }
        $values['measured_at'] = null;
        if (isset($payload['measured_at']) && $payload['measured_at'] !== '' && $payload['measured_at'] !== null) {
            if (!is_string($payload['measured_at']) && !is_numeric($payload['measured_at'])) {
                return ['values' => null, 'error' => 'measured_at'];
            }
            $raw = (string)$payload['measured_at'];
            $dt = null;
            try {
                $dt = new DateTimeImmutable($raw);
            } catch (Throwable) {
                $dt = null;
            }
            if ($dt === null) {
                return ['values' => null, 'error' => 'measured_at'];
            }
            $dt = $dt->setTimezone(new DateTimeZone(date_default_timezone_get()));
            $now = new DateTimeImmutable();
            if ($dt > $now->modify('+1 day') || $dt < $now->modify('-366 days')) {
                return ['values' => null, 'error' => 'measured_at'];
            }
            $values['measured_at'] = $dt->format('Y-m-d H:i:s');
        }
        return ['values' => $values, 'error' => null];
    }

    // --- Környezeti trend ---

    /** Egy tiszta tér utolsó mérései időrendben (régi → új), grafikonhoz. */
    public static function trendReadings(PDO $db, int $roomId, int $limit = 60): array
    {
        $stmt = $db->prepare(
            'SELECT * FROM cleanroom_readings WHERE cleanroom_id = :r
             ORDER BY measured_at DESC, id DESC LIMIT :lim'
        );
        $stmt->bindValue('r', $roomId, PDO::PARAM_INT);
        $stmt->bindValue('lim', max(1, $limit), PDO::PARAM_INT);
        $stmt->execute();
        return array_reverse($stmt->fetchAll());
    }

    // --- Mikrobiológiai monitoring ---

    /**
     * Eredmény értékelése a pont határértéke alapján:
     * action = határérték felett, alert = a határérték felénél
     * magasabb (figyelmeztető szint), pass = rendben.
     * Nulla határértéknél bármilyen CFU action.
     */
    public static function evaluateMicro(int $cfu, int $limitCfu): string
    {
        if ($cfu > $limitCfu) {
            return 'action';
        }
        if ($limitCfu > 0 && $cfu > $limitCfu / 2) {
            return 'alert';
        }
        return 'pass';
    }

    /** Mintavételi pontok az utolsó eredménnyel és esedékességgel. */
    public static function samplingPoints(PDO $db): array
    {
        $rows = $db->query(
            "SELECT p.*, cr.code AS room_code, cr.name AS room_name,
                    (SELECT r.cfu FROM cleanroom_micro_results r WHERE r.point_id = p.id
                     ORDER BY r.sampled_at DESC, r.id DESC LIMIT 1) AS last_cfu,
                    (SELECT r.result FROM cleanroom_micro_results r WHERE r.point_id = p.id
                     ORDER BY r.sampled_at DESC, r.id DESC LIMIT 1) AS last_result,
                    (SELECT r.sampled_at FROM cleanroom_micro_results r WHERE r.point_id = p.id
                     ORDER BY r.sampled_at DESC, r.id DESC LIMIT 1) AS last_sampled_at
             FROM cleanroom_sampling_points p
             JOIN cleanrooms cr ON cr.id = p.cleanroom_id
             ORDER BY p.active DESC, cr.code ASC, p.code ASC"
        )->fetchAll();
        foreach ($rows as &$row) {
            [$status, $nextDue] = self::microDue($row);
            $row['due_status'] = $status;
            $row['next_due'] = $nextDue;
        }
        unset($row);
        return $rows;
    }

    /**
     * Esedékesség: never = még nem volt minta, overdue = lejárt,
     * due_soon = ma vagy 2 napon belül esedékes, ok = rendben.
     * @return array{string, ?string} [állapot, következő esedékesség dátuma]
     */
    public static function microDue(array $point): array
    {
        if (empty($point['last_sampled_at'])) {
            return ['never', null];
        }
        $frequency = max(1, (int)($point['frequency_days'] ?? 7));
        $next = (new DateTimeImmutable((string)$point['last_sampled_at']))
            ->modify('+' . $frequency . ' days');
        $today = new DateTimeImmutable('today');
        if ($next < $today) {
            return ['overdue', $next->format('Y-m-d')];
        }
        if ($next <= $today->modify('+2 days')) {
            return ['due_soon', $next->format('Y-m-d')];
        }
        return ['ok', $next->format('Y-m-d')];
    }

    public static function createSamplingPoint(PDO $db, int $roomId, string $code, string $location,
        string $method, int $limitCfu, int $frequencyDays): bool
    {
        $stmt = $db->prepare('SELECT id FROM cleanrooms WHERE id = :id');
        $stmt->execute(['id' => $roomId]);
        if (!$stmt->fetch()) {
            return false;
        }
        $db->prepare(
            'INSERT INTO cleanroom_sampling_points
                (cleanroom_id, code, location, method, limit_cfu, frequency_days, active)
             VALUES (:r, :c, :l, :m, :lim, :f, 1)'
        )->execute([
            'r' => $roomId, 'c' => $code, 'l' => $location,
            'm' => in_array($method, self::MICRO_METHODS, true) ? $method : 'contact_plate',
            'lim' => max(0, $limitCfu), 'f' => max(1, $frequencyDays),
        ]);
        return true;
    }

    /** Eredmény rögzítése; az értékelést a pont határértéke adja. Null, ha nincs ilyen pont. */
    public static function createMicroResult(PDO $db, int $pointId, int $cfu, string $sampledAt,
        string $sampler, string $organism, string $note): ?string
    {
        $stmt = $db->prepare('SELECT limit_cfu FROM cleanroom_sampling_points WHERE id = :id');
        $stmt->execute(['id' => $pointId]);
        $limit = $stmt->fetchColumn();
        if ($limit === false) {
            return null;
        }
        $result = self::evaluateMicro(max(0, $cfu), (int)$limit);
        $db->prepare(
            'INSERT INTO cleanroom_micro_results
                (point_id, cfu, result, sampled_at, sampler, organism, note)
             VALUES (:p, :cfu, :res, :at, :s, :o, :n)'
        )->execute([
            'p' => $pointId, 'cfu' => max(0, $cfu), 'res' => $result,
            'at' => $sampledAt, 's' => $sampler, 'o' => $organism, 'n' => $note,
        ]);
        return $result;
    }

    /** Legutóbbi mikrobiológiai eredmények pont- és téradatokkal. */
    public static function microResults(PDO $db, int $limit = 20): array
    {
        $stmt = $db->prepare(
            "SELECT r.*, p.code AS point_code, p.location, p.method, p.limit_cfu,
                    cr.code AS room_code
             FROM cleanroom_micro_results r
             JOIN cleanroom_sampling_points p ON p.id = r.point_id
             JOIN cleanrooms cr ON cr.id = p.cleanroom_id
             ORDER BY r.sampled_at DESC, r.id DESC LIMIT :lim"
        );
        $stmt->bindValue('lim', max(1, $limit), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Pontonkénti CFU-idősor mini trendgrafikonhoz (régi → új).
     * @return array<int, array<int, array{cfu:int, sampled_at:string, result:string}>>
     */
    public static function microTrends(PDO $db, int $perPoint = 12): array
    {
        $rows = $db->query(
            'SELECT point_id, cfu, result, sampled_at FROM cleanroom_micro_results
             ORDER BY sampled_at DESC, id DESC LIMIT 500'
        )->fetchAll();
        $byPoint = [];
        foreach ($rows as $row) {
            $pid = (int)$row['point_id'];
            if (count($byPoint[$pid] ?? []) < $perPoint) {
                $byPoint[$pid][] = [
                    'cfu' => (int)$row['cfu'],
                    'result' => (string)$row['result'],
                    'sampled_at' => (string)$row['sampled_at'],
                ];
            }
        }
        foreach ($byPoint as $pid => $series) {
            $byPoint[$pid] = array_reverse($series);
        }
        return $byPoint;
    }

    // --- SPC szabályozókártya (measurements) ---

    /** Választható termék + jellemző kombinációk a mérések alapján. */
    public static function spcOptions(PDO $db): array
    {
        return $db->query(
            'SELECT m.product_id, p.code AS product_code, p.name AS product_name,
                    m.characteristic, COUNT(*) AS n
             FROM measurements m
             JOIN products p ON p.id = m.product_id
             GROUP BY m.product_id, p.code, p.name, m.characteristic
             ORDER BY n DESC, p.code ASC, m.characteristic ASC'
        )->fetchAll();
    }

    /** Egy termék+jellemző utolsó mérései időrendben (régi → új). */
    public static function spcMeasurements(PDO $db, int $productId, string $characteristic,
        int $limit = 100): array
    {
        $stmt = $db->prepare(
            'SELECT * FROM measurements
             WHERE product_id = :p AND characteristic = :c
             ORDER BY measured_at DESC, id DESC LIMIT :lim'
        );
        $stmt->bindValue('p', $productId, PDO::PARAM_INT);
        $stmt->bindValue('c', $characteristic);
        $stmt->bindValue('lim', max(1, $limit), PDO::PARAM_INT);
        $stmt->execute();
        return array_reverse($stmt->fetchAll());
    }

    /**
     * Individuals chart statisztika.
     *
     * CL = átlag, UCL/LCL = átlag ± 3·sigma_within, ahol
     * sigma_within = MRbar / 1.128 (d2 kettes alcsoportra).
     * sigma_overall = minta-szórás (n-1 nevezővel).
     * Cp/Cpk a within, Pp/Ppk az overall szigmával számol —
     * a felületen is így, őszintén felcímkézve jelennek meg.
     * A specifikáció (USL/LSL) a névleges ± tűrés; ha a mérésekhez
     * eltérő specifikáció tartozik, azt a spec_varies jelzi, és a
     * legutóbbi mérés specifikációja érvényes.
     *
     * @param float[] $values időrendben
     */
    public static function spcStats(array $values, ?float $nominal, ?float $tolerance,
        bool $specVaries = false): array
    {
        $n = count($values);
        $stats = [
            'n' => $n,
            'mean' => null, 'mr_bar' => null,
            'sigma_within' => null, 'sigma_overall' => null,
            'cl' => null, 'ucl' => null, 'lcl' => null,
            'min' => null, 'max' => null,
            'usl' => null, 'lsl' => null,
            'cp' => null, 'cpk' => null, 'pp' => null, 'ppk' => null,
            'spec_varies' => $specVaries,
        ];
        if ($n === 0) {
            return $stats;
        }
        $mean = array_sum($values) / $n;
        $stats['mean'] = $mean;
        $stats['cl'] = $mean;
        $stats['min'] = min($values);
        $stats['max'] = max($values);
        if ($n >= 2) {
            $mrSum = 0.0;
            for ($i = 1; $i < $n; $i++) {
                $mrSum += abs($values[$i] - $values[$i - 1]);
            }
            $mrBar = $mrSum / ($n - 1);
            $stats['mr_bar'] = $mrBar;
            $stats['sigma_within'] = $mrBar / 1.128;
            $ss = 0.0;
            foreach ($values as $value) {
                $ss += ($value - $mean) ** 2;
            }
            $stats['sigma_overall'] = sqrt($ss / ($n - 1));
            $stats['ucl'] = $mean + 3 * $stats['sigma_within'];
            $stats['lcl'] = $mean - 3 * $stats['sigma_within'];
        }
        if ($nominal !== null && $tolerance !== null && $tolerance > 0) {
            $usl = $nominal + $tolerance;
            $lsl = $nominal - $tolerance;
            $stats['usl'] = $usl;
            $stats['lsl'] = $lsl;
            if (!empty($stats['sigma_within'])) {
                $sigma = $stats['sigma_within'];
                $stats['cp'] = ($usl - $lsl) / (6 * $sigma);
                $stats['cpk'] = min(($usl - $mean) / (3 * $sigma), ($mean - $lsl) / (3 * $sigma));
            }
            if (!empty($stats['sigma_overall'])) {
                $sigma = $stats['sigma_overall'];
                $stats['pp'] = ($usl - $lsl) / (6 * $sigma);
                $stats['ppk'] = min(($usl - $mean) / (3 * $sigma), ($mean - $lsl) / (3 * $sigma));
            }
        }
        return $stats;
    }

    /**
     * Western Electric szabályok 1–4 (within szigmával):
     * 1) egy pont 3σ-n kívül;
     * 2) 3 egymást követő pontból 2 ugyanazon az oldalon 2σ-n kívül;
     * 3) 5 egymást követő pontból 4 ugyanazon az oldalon 1σ-n kívül;
     * 4) 8 egymást követő pont a középvonal ugyanazon oldalán.
     *
     * @param float[] $values időrendben
     * @return array<int, array{rule:int, index:int, side:string}>
     *         index = a szabályt kiváltó pont 0-alapú sorszáma
     */
    public static function westernElectric(array $values, float $mean, ?float $sigma): array
    {
        $hits = [];
        $n = count($values);
        if ($sigma === null || $sigma <= 0 || $n === 0) {
            return $hits;
        }
        $z = array_map(fn(float $v): float => ($v - $mean) / $sigma, $values);
        for ($i = 0; $i < $n; $i++) {
            if (abs($z[$i]) > 3) {
                $hits[] = ['rule' => 1, 'index' => $i, 'side' => $z[$i] > 0 ? 'above' : 'below'];
            }
            if ($i >= 2) {
                foreach ([1, -1] as $side) {
                    $beyond = 0;
                    for ($j = $i - 2; $j <= $i; $j++) {
                        if ($side * $z[$j] > 2) {
                            $beyond++;
                        }
                    }
                    if ($beyond >= 2) {
                        $hits[] = ['rule' => 2, 'index' => $i,
                                   'side' => $side > 0 ? 'above' : 'below'];
                    }
                }
            }
            if ($i >= 4) {
                foreach ([1, -1] as $side) {
                    $beyond = 0;
                    for ($j = $i - 4; $j <= $i; $j++) {
                        if ($side * $z[$j] > 1) {
                            $beyond++;
                        }
                    }
                    if ($beyond >= 4) {
                        $hits[] = ['rule' => 3, 'index' => $i,
                                   'side' => $side > 0 ? 'above' : 'below'];
                    }
                }
            }
        }
        // 4. szabály: futamonként egyszer, a 8. pontnál jelezzük.
        $runSide = 0;
        $runLength = 0;
        for ($i = 0; $i < $n; $i++) {
            $side = $z[$i] > 0 ? 1 : ($z[$i] < 0 ? -1 : 0);
            if ($side !== 0 && $side === $runSide) {
                $runLength++;
            } else {
                $runSide = $side;
                $runLength = $side === 0 ? 0 : 1;
            }
            if ($runLength === 8) {
                $hits[] = ['rule' => 4, 'index' => $i,
                           'side' => $runSide > 0 ? 'above' : 'below'];
            }
        }
        usort($hits, fn(array $a, array $b): int => [$a['index'], $a['rule']] <=> [$b['index'], $b['rule']]);
        return $hits;
    }
}
