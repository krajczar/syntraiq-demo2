<?php
declare(strict_types=1);

/**
 * ENGEL CSV (a meglévő edge sender formátuma) → telemetria események.
 *
 * Két alakot ismer fel, ugyanazokat, amelyeket az 1.0 MES fogad:
 *  1. Fejlécsoros: metaadat-sorok (gépszám, szerszámszám…), mezőnév-sor
 *     ("idő";"Ciklusszám tényleges értéke [SZx]";…), mértékegység-sor,
 *     majd adatsorok. A mezőnév lehet "leírás [KÓD]", "KÓD[egység]"
 *     vagy csupasz kód is.
 *  2. Definíciós blokk ("Parameterliste"): KÓD;leírás sorok adják az
 *     oszlopok sorrendjét, az adatsor első cellája az időbélyeg.
 *
 * Elválasztó alapból ';' (felismeri a ',' és tab elválasztást is),
 * tizedesjel magyar vessző vagy pont, idézőjeles mezők, UTF-8 BOM és
 * Windows-1250 kódolás kezelve.
 *
 * Csak a telemetriához szükséges mezőket emeli ki:
 *   ts, cycle_time ([ZUs]), shot_counter ([SZx]),
 *   scrap_cumulative ([ASZ], kumulált selejt), illetve közvetlen
 *   good / scrap / status oszlop, ha a CSV ilyet tartalmaz.
 * A többi folyamatparamétert a Demo 2.0 nem tárolja.
 */
final class CsvTelemetryParser
{
    /** ENGEL paraméterkód → telemetria mező. */
    private const CODE_MAP = [
        'szx' => 'shot_counter',
        'zus' => 'cycle_time',
        'asz' => 'scrap_cumulative',
    ];

    /**
     * @return array{rows: list<array{ts:?string, cycle_time:?float, shot_counter:?int,
     *               scrap_cumulative:?int, good:?int, scrap:?int, status:?string}>,
     *               skipped: int}
     * @throws InvalidArgumentException üres / felismerhetetlen CSV esetén
     */
    public static function parse(string $raw): array
    {
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
        if (!mb_check_encoding($raw, 'UTF-8')) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1250');
        }
        $lines = array_values(array_filter(
            preg_split('/\r\n|\r|\n/', $raw) ?: [],
            static fn(string $l): bool => trim($l) !== ''
        ));
        if ($lines === []) {
            throw new InvalidArgumentException('empty_csv');
        }

        $delimiter = self::detectDelimiter($lines);
        $grid = array_map(
            static fn(string $l): array => self::splitCells($l, $delimiter),
            $lines
        );

        // 1) Fejlécsor keresése: legalább 2 felismerhető oszlop.
        $headerIdx = -1;
        $colIndex = [];
        foreach ($grid as $i => $cells) {
            $map = [];
            $used = [];
            foreach ($cells as $pos => $cell) {
                $field = self::mapHeaderCell($cell);
                if ($field !== null && !isset($used[$field])) {
                    $used[$field] = true;
                    $map[$pos] = $field;
                }
            }
            if (count($map) >= 2
                && (isset($used['ts']) || isset($used['shot_counter']) || isset($used['cycle_time']))) {
                $headerIdx = $i;
                $colIndex = $map;
                break;
            }
        }

        if ($headerIdx >= 0) {
            $dataStart = $headerIdx + 1;
            // Mértékegység-sor átugrása, ha a következő sor nem adatsor.
            if (isset($grid[$dataStart]) && !self::isDataRow($grid[$dataStart], $colIndex)) {
                $dataStart++;
            }
        } else {
            // 2) Definíciós blokk: az első adatsor előtti KÓD;leírás sorok.
            $firstData = -1;
            foreach ($grid as $i => $cells) {
                if (isset($cells[0]) && self::parseTimestamp($cells[0]) !== null) {
                    $firstData = $i;
                    break;
                }
            }
            if ($firstData < 1) {
                throw new InvalidArgumentException('unrecognized_csv');
            }
            $colIndex = [0 => 'ts'];
            $used = ['ts' => true];
            // Csak a legalább kétcellás (KÓD;leírás) sorok számítanak oszlopnak;
            // az egycellás metaadat-sorok (gépszám stb.) nem tolhatják el.
            $pos = 1;
            for ($i = 0; $i < $firstData; $i++) {
                if (count($grid[$i]) < 2 || trim($grid[$i][0] ?? '') === '') {
                    continue;
                }
                $code = mb_strtolower(trim($grid[$i][0]));
                $field = self::CODE_MAP[$code] ?? null;
                if ($field !== null && !isset($used[$field])) {
                    $used[$field] = true;
                    $colIndex[$pos] = $field;
                }
                $pos++;
            }
            if (!isset($used['shot_counter']) && !isset($used['cycle_time'])) {
                throw new InvalidArgumentException('unrecognized_csv');
            }
            $dataStart = $firstData;
        }

        $rows = [];
        $skipped = 0;
        for ($i = $dataStart, $n = count($grid); $i < $n; $i++) {
            $row = [
                'ts' => null, 'cycle_time' => null, 'shot_counter' => null,
                'scrap_cumulative' => null, 'good' => null, 'scrap' => null,
                'status' => null,
            ];
            foreach ($colIndex as $pos => $field) {
                $value = trim($grid[$i][$pos] ?? '');
                if ($value === '') {
                    continue;
                }
                switch ($field) {
                    case 'ts':
                        $row['ts'] = self::parseTimestamp($value);
                        break;
                    case 'cycle_time':
                        $num = self::parseNumber($value, $delimiter);
                        $row['cycle_time'] = ($num !== null && $num > 0 && $num <= 3600)
                            ? $num : null;
                        break;
                    case 'shot_counter':
                    case 'scrap_cumulative':
                    case 'good':
                    case 'scrap':
                        $num = self::parseNumber($value, $delimiter);
                        $row[$field] = ($num !== null && $num >= 0) ? (int)round($num) : null;
                        break;
                    case 'status':
                        $row['status'] = self::parseStatus($value);
                        break;
                }
            }
            if ($row['ts'] === null && $row['shot_counter'] === null && $row['cycle_time'] === null) {
                $skipped++;
                continue;
            }
            $rows[] = $row;
        }

        if ($rows === []) {
            throw new InvalidArgumentException('no_data_rows');
        }
        // Időrendbe rendezés (a delta-számítás feltételezi); stabil rendezés.
        usort($rows, static fn(array $a, array $b): int =>
            [$a['ts'] ?? '', $a['shot_counter'] ?? 0] <=> [$b['ts'] ?? '', $b['shot_counter'] ?? 0]);

        return ['rows' => $rows, 'skipped' => $skipped];
    }

    private static function detectDelimiter(array $lines): string
    {
        $counts = [';' => 0, ',' => 0, "\t" => 0];
        foreach (array_slice($lines, 0, 15) as $line) {
            foreach ($counts as $d => $_) {
                $counts[$d] += substr_count($line, $d);
            }
        }
        // Tizedesvessző miatt a ',' csak akkor elválasztó, ha nincs ';'.
        if ($counts[';'] > 0) {
            return ';';
        }
        return $counts["\t"] > $counts[','] ? "\t" : ',';
    }

    /** @return list<string> */
    private static function splitCells(string $line, string $delimiter): array
    {
        $cells = str_getcsv($line, $delimiter);
        return array_map(static function ($c): string {
            $c = trim((string)$c);
            if (strlen($c) >= 2 && $c[0] === '"' && str_ends_with($c, '"')) {
                $c = trim(substr($c, 1, -1));
            }
            return $c;
        }, $cells);
    }

    private static function mapHeaderCell(string $cell): ?string
    {
        $key = mb_strtolower(trim($cell));
        if ($key === '') {
            return null;
        }
        // "leírás [KÓD]" és "KÓD[egység]" alak.
        if (preg_match('/^(.*?)\s*\[([^\]]*)\]\s*$/u', $key, $m)) {
            foreach ([$m[1], $m[2]] as $part) {
                $field = self::CODE_MAP[trim($part)] ?? null;
                if ($field !== null) {
                    return $field;
                }
            }
        }
        if (isset(self::CODE_MAP[$key])) {
            return self::CODE_MAP[$key];
        }
        return match (true) {
            in_array($key, ['idő', 'ido', 'time', 'timestamp', 'ts', 'dátum', 'datum', 'date'], true)
                => 'ts',
            str_contains($key, 'ciklusszám') || str_contains($key, 'shot_counter')
                || str_contains($key, 'shot counter') || str_contains($key, 'cycle count')
                => 'shot_counter',
            str_contains($key, 'ciklusidő') || str_contains($key, 'cycle_time')
                || str_contains($key, 'cycle time')
                => 'cycle_time',
            str_contains($key, 'selejt') && (str_contains($key, 'mindösszesen')
                || str_contains($key, 'összesen') || str_contains($key, 'cumulative')
                || str_contains($key, 'total'))
                => 'scrap_cumulative',
            in_array($key, ['scrap', 'selejt'], true) => 'scrap',
            in_array($key, ['good', 'jó', 'jo', 'good_count'], true) => 'good',
            in_array($key, ['status', 'állapot', 'allapot', 'state'], true) => 'status',
            default => null,
        };
    }

    /** Adatsor-e (időbélyeg vagy számszerű löket/ciklusidő), vagy mértékegység-sor. */
    private static function isDataRow(array $cells, array $colIndex): bool
    {
        foreach ($colIndex as $pos => $field) {
            $value = trim($cells[$pos] ?? '');
            if ($value === '') {
                continue;
            }
            if ($field === 'ts' && self::parseTimestamp($value) !== null) {
                return true;
            }
            if (($field === 'shot_counter' || $field === 'cycle_time')
                && self::parseNumber($value, ';') !== null) {
                return true;
            }
        }
        return false;
    }

    private static function parseTimestamp(string $value): ?string
    {
        $value = trim($value);
        $formats = [
            'Y-m-d H:i:s', 'Y-m-d\TH:i:s', 'Y.m.d. H:i:s', 'Y.m.d H:i:s',
            'Y.m.d. H:i', 'd.m.Y H:i:s', 'd.m.Y H:i', 'Y-m-d H:i',
        ];
        foreach ($formats as $fmt) {
            $dt = DateTimeImmutable::createFromFormat($fmt, $value);
            if ($dt !== false) {
                $year = (int)$dt->format('Y');
                return ($year >= 2000 && $year <= 2100) ? $dt->format('Y-m-d H:i:s') : null;
            }
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $value)) {
            $ts = strtotime($value);
            if ($ts !== false) {
                return date('Y-m-d H:i:s', $ts);
            }
        }
        return null;
    }

    private static function parseNumber(string $value, string $delimiter): ?float
    {
        $v = str_replace([' ', "\u{00A0}"], '', trim($value));
        if ($v === '' || !preg_match('/^-?[\d.,]+$/', $v)) {
            return null;
        }
        if (str_contains($v, ',') && str_contains($v, '.')) {
            // 1.250,7 alak: pont az ezres-, vessző a tizedesjel.
            $v = str_replace(',', '.', str_replace('.', '', $v));
        } elseif (str_contains($v, ',')) {
            $v = str_replace(',', '.', $v);
        }
        return is_numeric($v) ? (float)$v : null;
    }

    private static function parseStatus(string $value): ?string
    {
        return match (mb_strtolower(trim($value))) {
            'running', 'fut', 'termel', 'run' => 'running',
            'idle', 'áll', 'all', 'stop' => 'idle',
            'setup', 'beállítás', 'beallitas', 'átállás', 'atallas' => 'setup',
            'alarm', 'riasztás', 'riasztas', 'hiba' => 'alarm',
            'off', 'ki', 'kikapcsolva' => 'off',
            default => null,
        };
    }
}
