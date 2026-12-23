<?php
declare(strict_types=1);

/**
 * Autóipari bővítések adatrétege (2026-12-23): EDIFACT fájlszintű
 * DELFOR/DESADV, SSCC/VDA 4994 jellegű címke, PPAP csatolmány és
 * PFMEA/control plan/MSA kapcsolat, beszállítói PPAP/SCAR, CSR.
 *
 * Fontos határ: az EDIFACT itt fájlgenerálás és fájlfeldolgozás.
 * Nincs VAN/szolgáltatói kapcsolat, nincs automatikus küldés/fogadás;
 * a fájlt a felhasználó tölti le, illetve tölti fel.
 *
 * A bootstrap nem tölti be ezt az osztályt: az automotive-extensions.php
 * és a ppap-attachment.php külön require-eli, hogy a párhuzamos munka
 * fájljaihoz ne kelljen nyúlni.
 */
final class AutoExtensions
{
    public const SUPPLIER_PPAP_STATUSES = ['requested', 'submitted', 'approved', 'conditional', 'rejected'];
    public const SCAR_STATUSES = ['open', 'responded', 'in_progress', 'closed'];
    public const SCAR_SEVERITIES = ['minor', 'major', 'critical'];
    public const CSR_STATUSES = ['not_assessed', 'compliant', 'partial', 'non_compliant', 'not_applicable'];
    public const LINK_TYPES = ['pfmea', 'control_plan', 'msa'];

    /** PPAP csatolmány: legfeljebb 10 MB. */
    public const ATTACHMENT_MAX_BYTES = 10485760;

    /** Engedélyezett kiterjesztés => elfogadható MIME típusok (finfo alapján). */
    public const ATTACHMENT_TYPES = [
        'pdf' => ['application/pdf'],
        'png' => ['image/png'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'txt' => ['text/plain'],
        'csv' => ['text/csv', 'text/plain', 'application/csv', 'text/x-csv', 'application/vnd.ms-excel'],
        // A libmagic egyes verziói az OOXML fájlt application/zip-ként ismerik fel.
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
    ];

    /** Demó GS1 cégprefix, ha a beállításokban nincs valódi. Nem éles azonosító. */
    public const DEMO_COMPANY_PREFIX = '5990000';

    // --- Közös segédek ---

    public static function tableExists(PDO $db, string $table): bool
    {
        $stmt = $db->prepare(
            'SELECT COUNT(*) FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t'
        );
        $stmt->execute(['t' => $table]);
        return (int)$stmt->fetchColumn() > 0;
    }

    /** Beállítás olvasása akkor is, ha a settings tábla még nem létezik. */
    public static function settingValue(PDO $db, string $key, string $default = ''): string
    {
        try {
            if (!self::tableExists($db, 'settings')) {
                return $default;
            }
            $stmt = $db->prepare('SELECT setting_value FROM settings WHERE setting_key = :k');
            $stmt->execute(['k' => $key]);
            $value = $stmt->fetchColumn();
            return $value === false ? $default : (string)$value;
        } catch (PDOException) {
            return $default;
        }
    }

    /** Érvényes Y-m-d dátum vagy null (üres/hibás bemenetre is null). */
    public static function validDate(?string $value): ?string
    {
        $value = trim((string)$value);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
            return null;
        }
        return checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $value : null;
    }

    /**
     * Egyedi kód generálása (PREFIX-ÉÉÉÉ-NNNN), létezés-ellenőrzéssel.
     * A táblanév csak belső fehérlistáról jöhet.
     */
    private static function nextCode(PDO $db, string $table, string $prefix): string
    {
        $allowed = ['edi_messages', 'supplier_ppap', 'supplier_scars', 'csr_requirements'];
        if (!in_array($table, $allowed, true)) {
            throw new InvalidArgumentException('nextCode: ismeretlen tábla');
        }
        for ($attempt = 0; $attempt < 50; $attempt++) {
            $code = $prefix . '-' . date('Y') . '-'
                . str_pad((string)random_int(1, 9999), 4, '0', STR_PAD_LEFT);
            $stmt = $db->prepare("SELECT COUNT(*) FROM $table WHERE code = :c");
            $stmt->execute(['c' => $code]);
            if ((int)$stmt->fetchColumn() === 0) {
                return $code;
            }
        }
        throw new RuntimeException('nextCode: nem sikerült egyedi kódot generálni');
    }

    private static function rowExists(PDO $db, string $table, int $id): bool
    {
        $allowed = ['partners', 'products', 'ppap_packages', 'pfmea_items',
                    'control_plan_items', 'msa_studies', 'supplier_ppap'];
        if (!in_array($table, $allowed, true)) {
            throw new InvalidArgumentException('rowExists: ismeretlen tábla');
        }
        $stmt = $db->prepare("SELECT COUNT(*) FROM $table WHERE id = :id");
        $stmt->execute(['id' => $id]);
        return (int)$stmt->fetchColumn() > 0;
    }

    // --- EDIFACT: generálás meglévő edi_messages sorból ---

    /** EDI üzenet a kapcsolódó partner/termék/sarzs adatokkal, vagy null. */
    public static function ediMessageById(PDO $db, int $id): ?array
    {
        $stmt = $db->prepare(
            "SELECT e.*, pa.name AS partner_name, pa.code AS partner_code,
                    pr.name AS product_name, pr.code AS product_code,
                    fl.code AS finished_code, fl.qty AS finished_qty
             FROM edi_messages e
             LEFT JOIN partners pa ON pa.id = e.partner_id
             LEFT JOIN products pr ON pr.id = e.product_id
             LEFT JOIN finished_lots fl ON fl.id = e.finished_lot_id
             WHERE e.id = :id"
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** EDIFACT adatelem escape-elése a ? release karakterrel. */
    private static function ediEscape(string $value): string
    {
        $value = trim(str_replace(["\r", "\n", "\0"], ' ', $value));
        return strtr($value, ['?' => '??', '+' => '?+', ':' => '?:', "'" => "?'"]);
    }

    /**
     * DELFOR vagy DESADV fájl tartalma egy edi_messages sorból.
     * Szegmensek: UNA/UNB/UNH/BGM/DTM/NAD/LIN/QTY/RFF/GIN/UNT/UNZ.
     * @return array{filename:string, content:string}|null
     */
    public static function generateEdifact(PDO $db, int $ediId, string $type): ?array
    {
        if (!in_array($type, ['DELFOR', 'DESADV'], true)) {
            return null;
        }
        $row = self::ediMessageById($db, $ediId);
        if ($row === null) {
            return null;
        }
        $company = self::settingValue($db, 'company_name', 'Syntraiq MES DEMO');
        $prefix = self::companyPrefix($db);
        $senderId = $prefix['is_demo'] ? 'SYNTRAIQ-DEMO' : $prefix['prefix'];
        $receiverId = trim((string)($row['partner_code'] ?? '')) !== ''
            ? (string)$row['partner_code'] : 'PARTNER';
        $controlRef = date('ymdHis') . str_pad((string)$ediId, 4, '0', STR_PAD_LEFT);
        $reference = trim((string)$row['code']) !== '' ? (string)$row['code'] : $controlRef;
        $productCode = trim((string)($row['product_code'] ?? '')) !== ''
            ? (string)$row['product_code']
            : ($row['product_id'] ? 'ITEM-' . (int)$row['product_id'] : 'UNKNOWN');
        $qty = max(0, (int)$row['qty']);

        $message = [];
        $message[] = 'UNH+1+' . $type . ':D:96A:UN';
        $message[] = 'BGM+' . ($type === 'DELFOR' ? '241' : '351') . '+'
            . self::ediEscape($reference) . '+9';
        $message[] = 'DTM+137:' . date('Ymd') . ':102';
        $due = self::validDate($row['due_date'] ?? null);
        if ($due !== null) {
            // DELFOR: 2 = kért szállítási dátum; DESADV: 11 = feladási dátum.
            $message[] = 'DTM+' . ($type === 'DELFOR' ? '2' : '11') . ':'
                . str_replace('-', '', $due) . ':102';
        }
        if (trim((string)($row['partner_name'] ?? '')) !== '' || $receiverId !== 'PARTNER') {
            $message[] = 'NAD+BY+' . self::ediEscape($receiverId) . '::92++'
                . self::ediEscape((string)($row['partner_name'] ?? ''));
        }
        $message[] = 'NAD+SU+' . self::ediEscape($senderId) . '::92++'
            . self::ediEscape($company);
        $freeReference = trim((string)($row['reference'] ?? ''));
        if ($freeReference !== '' && $freeReference !== $reference) {
            $message[] = 'RFF+ON:' . self::ediEscape(mb_substr($freeReference, 0, 70));
        }
        $message[] = 'LIN+1++' . self::ediEscape($productCode) . ':SA';
        // DELFOR QTY 113 = szállítandó mennyiség; DESADV QTY 12 = feladott mennyiség.
        $message[] = 'QTY+' . ($type === 'DELFOR' ? '113' : '12') . ':' . $qty . ':PCE';
        if (trim((string)($row['finished_code'] ?? '')) !== '') {
            $message[] = 'RFF+BT:' . self::ediEscape((string)$row['finished_code']);
            $sscc = self::ssccForFinishedLot($db, (int)($row['finished_lot_id'] ?? 0));
            if ($sscc !== null) {
                $message[] = 'GIN+BJ+' . $sscc;
            }
        }
        $message[] = 'UNT+' . (count($message) + 1) . '+1';

        $segments = array_merge(
            ['UNB+UNOY:3+' . self::ediEscape($senderId) . '+' . self::ediEscape($receiverId)
                . '+' . date('ymd') . ':' . date('Hi') . '+' . $controlRef],
            $message,
            ['UNZ+1+' . $controlRef]
        );
        $content = "UNA:+.? '\n" . implode("'\n", $segments) . "'\n";
        $safeCode = preg_replace('/[^A-Za-z0-9_-]/', '-', $reference) ?: 'message';
        return [
            'filename' => strtolower($type) . '-' . $safeCode . '.edi',
            'content' => $content,
        ];
    }

    private static function ssccForFinishedLot(PDO $db, int $finishedLotId): ?string
    {
        if ($finishedLotId <= 0) {
            return null;
        }
        try {
            if (!self::tableExists($db, 'sscc_labels')) {
                return null;
            }
            $stmt = $db->prepare(
                'SELECT sscc FROM sscc_labels WHERE finished_lot_id = :id ORDER BY id DESC LIMIT 1'
            );
            $stmt->execute(['id' => $finishedLotId]);
            $sscc = $stmt->fetchColumn();
            return $sscc === false ? null : (string)$sscc;
        } catch (PDOException) {
            return null;
        }
    }

    // --- EDIFACT: feltöltött fájl biztonságos feldolgozása ---

    /**
     * EDIFACT (DELFOR/DESADV) parse. Szerkezeti hibára ok=false és
     * hibakód jár vissza; a részlet (detail) a felhasználó fájljából
     * származhat, megjelenítéskor escape-elni kell (t() paraméter).
     *
     * Ellenőrzések: UNA elválasztók, UNB/UNZ keret és kontrollreferencia,
     * UNH/UNT párok és szegmensszám, támogatott üzenettípus, BGM,
     * LIN sorok, QTY számérték, DTM dátumformátum és érvényesség.
     * Ismeretlen (de szabályos) szegmenst átugrunk, mert a valós
     * DELFOR/DESADV fájlok sok további szegmenst tartalmaznak.
     *
     * @return array{ok:bool, error:?string, detail:string, messages:array, segment_count:int}
     */
    public static function parseEdifact(string $content): array
    {
        $fail = fn(string $error, string $detail = ''): array => [
            'ok' => false, 'error' => $error, 'detail' => $detail,
            'messages' => [], 'segment_count' => 0,
        ];

        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        }
        if (trim($content) === '') {
            return $fail('empty');
        }
        if (strlen($content) > 1048576) {
            return $fail('too_large');
        }
        if (str_contains($content, "\0") || preg_match('//u', $content) !== 1) {
            return $fail('encoding');
        }

        // Alapértelmezett EDIFACT elválasztók; UNA felülírhatja.
        $compSep = ':';
        $elemSep = '+';
        $decimalSep = '.';
        $release = '?';
        $segmentSep = "'";
        if (str_starts_with($content, 'UNA')) {
            if (strlen($content) < 9) {
                return $fail('una');
            }
            $compSep = $content[3];
            $elemSep = $content[4];
            $decimalSep = $content[5];
            $release = $content[6];
            $segmentSep = $content[8];
            $separators = [$compSep, $elemSep, $decimalSep, $release, $segmentSep];
            if (count(array_unique($separators)) !== 5) {
                return $fail('una');
            }
            foreach ($separators as $sep) {
                if (ctype_alnum($sep)) {
                    return $fail('una');
                }
            }
            $content = substr($content, 9);
        }

        // Tokenizálás a release karakter figyelembevételével.
        $segments = [];
        $elements = [];
        $components = [];
        $buffer = '';
        $length = strlen($content);
        for ($i = 0; $i < $length; $i++) {
            $char = $content[$i];
            if ($char === $release && $i + 1 < $length) {
                $buffer .= $content[$i + 1];
                $i++;
                continue;
            }
            if ($char === $compSep) {
                $components[] = trim($buffer);
                $buffer = '';
            } elseif ($char === $elemSep) {
                $components[] = trim($buffer);
                $elements[] = $components;
                $components = [];
                $buffer = '';
            } elseif ($char === $segmentSep) {
                $components[] = trim($buffer);
                $elements[] = $components;
                $segments[] = $elements;
                $elements = [];
                $components = [];
                $buffer = '';
            } else {
                $buffer .= $char;
            }
            if (strlen($buffer) > 500) {
                return $fail('segment_too_long');
            }
        }
        if (trim($buffer) !== '' || $elements !== [] || $components !== []) {
            return $fail('unterminated');
        }
        // Záró üres szegmensek (pl. fájlvégi sortörés után) rendben vannak.
        while ($segments !== []) {
            $last = $segments[count($segments) - 1];
            if (count($last) === 1 && ($last[0][0] ?? '') === '') {
                array_pop($segments);
            } else {
                break;
            }
        }
        if ($segments === []) {
            return $fail('empty');
        }
        if (count($segments) > 5000) {
            return $fail('too_many_segments');
        }
        foreach ($segments as $segment) {
            $tag = $segment[0][0] ?? '';
            if (!preg_match('/^[A-Z][A-Z0-9]{2}$/', $tag)) {
                return $fail('segment_tag', mb_substr($tag, 0, 20));
            }
            if (count($segment) > 60) {
                return $fail('segment_too_long', $tag);
            }
        }

        $tagOf = fn(array $segment): string => $segment[0][0] ?? '';
        $element = fn(array $segment, int $index, int $component = 0): string =>
            $segment[$index][$component] ?? '';

        if ($tagOf($segments[0]) !== 'UNB') {
            return $fail('missing_unb', $tagOf($segments[0]));
        }
        if ($tagOf($segments[count($segments) - 1]) !== 'UNZ') {
            return $fail('missing_unz', $tagOf($segments[count($segments) - 1]));
        }
        $controlRef = $element($segments[0], 5);
        if ($controlRef === '') {
            return $fail('missing_control_ref');
        }
        $unz = $segments[count($segments) - 1];
        if ($element($unz, 2) !== $controlRef) {
            return $fail('control_ref_mismatch');
        }
        $declaredMessages = $element($unz, 1);
        if (!ctype_digit($declaredMessages)) {
            return $fail('message_count');
        }

        $messages = [];
        $index = 1;
        $lastIndex = count($segments) - 1; // UNZ indexe
        while ($index < $lastIndex) {
            if ($tagOf($segments[$index]) !== 'UNH') {
                return $fail('missing_unh', $tagOf($segments[$index]));
            }
            $start = $index;
            $messageRef = $element($segments[$index], 1);
            $type = strtoupper($element($segments[$index], 2));
            if (!in_array($type, ['DELFOR', 'DESADV'], true)) {
                return $fail('unsupported_type', mb_substr($type, 0, 20));
            }
            $index++;
            $body = [];
            while ($index < $lastIndex && $tagOf($segments[$index]) !== 'UNT') {
                if ($tagOf($segments[$index]) === 'UNH') {
                    return $fail('missing_unt');
                }
                $body[] = $segments[$index];
                $index++;
            }
            if ($index >= $lastIndex) {
                return $fail('missing_unt');
            }
            $unt = $segments[$index];
            $actualCount = $index - $start + 1;
            if (!ctype_digit($element($unt, 1)) || (int)$element($unt, 1) !== $actualCount) {
                return $fail('segment_count_mismatch', $element($unt, 1));
            }
            if ($element($unt, 2) !== $messageRef) {
                return $fail('message_ref_mismatch');
            }
            $index++;

            $parsed = self::parseEdifactMessage($type, $body, $element, $decimalSep, $controlRef);
            if (!$parsed['ok']) {
                return $fail($parsed['error'], $parsed['detail']);
            }
            $messages[] = $parsed['message'];
        }
        if ($messages === []) {
            return $fail('no_message');
        }
        if ((int)$declaredMessages !== count($messages)) {
            return $fail('message_count');
        }
        return [
            'ok' => true, 'error' => null, 'detail' => '',
            'messages' => $messages, 'segment_count' => count($segments),
        ];
    }

    /**
     * Egy UNH..UNT üzenet tartalmi feldolgozása (BGM/DTM/NAD/LIN/QTY/RFF/GIN).
     * @return array{ok:bool, error:?string, detail:string, message:?array}
     */
    private static function parseEdifactMessage(
        string $type, array $body, callable $element, string $decimalSep, string $controlRef
    ): array {
        $fail = fn(string $error, string $detail = ''): array =>
            ['ok' => false, 'error' => $error, 'detail' => $detail, 'message' => null];

        $reference = '';
        $dates = [];
        $parties = [];
        $lines = [];
        $current = null;
        $orderReference = '';

        foreach ($body as $segment) {
            $tag = $segment[0][0] ?? '';
            if ($tag === 'BGM') {
                $reference = $element($segment, 2);
            } elseif ($tag === 'DTM') {
                $qualifier = $element($segment, 1, 0);
                $value = $element($segment, 1, 1);
                $format = $element($segment, 1, 2);
                $date = self::parseEdiDate($value, $format);
                if ($date === null) {
                    return $fail('invalid_date', mb_substr($value, 0, 20));
                }
                if (!isset($dates[$qualifier])) {
                    $dates[$qualifier] = $date;
                }
            } elseif ($tag === 'NAD') {
                $qualifier = strtoupper($element($segment, 1));
                if (!isset($parties[$qualifier])) {
                    $parties[$qualifier] = [
                        'code' => $element($segment, 2, 0),
                        'name' => $element($segment, 4, 0),
                    ];
                }
            } elseif ($tag === 'LIN') {
                if ($current !== null) {
                    $lines[] = $current;
                }
                $current = [
                    'item_code' => $element($segment, 3, 0),
                    'quantities' => [],
                    'lot_code' => '',
                    'sscc' => '',
                ];
            } elseif ($tag === 'QTY') {
                $qualifier = $element($segment, 1, 0);
                $raw = str_replace($decimalSep, '.', $element($segment, 1, 1));
                if (!is_numeric($raw) || (float)$raw < 0) {
                    return $fail('invalid_qty', mb_substr($element($segment, 1, 1), 0, 20));
                }
                if ($current !== null && !isset($current['quantities'][$qualifier])) {
                    $current['quantities'][$qualifier] = (float)$raw;
                }
            } elseif ($tag === 'RFF') {
                $qualifier = strtoupper($element($segment, 1, 0));
                $value = $element($segment, 1, 1);
                if ($qualifier === 'BT' && $current !== null && $current['lot_code'] === '') {
                    $current['lot_code'] = $value;
                } elseif ($qualifier === 'ON' && $orderReference === '') {
                    $orderReference = $value;
                }
            } elseif ($tag === 'GIN') {
                // GIN+BJ+<SSCC>: a feladott egység SSCC azonosítója.
                if (strtoupper($element($segment, 1, 0)) === 'BJ' && $current !== null) {
                    $current['sscc'] = preg_replace('/\D/', '', $element($segment, 2, 0)) ?? '';
                }
            }
            // Minden más szabályos szegmenst (CPS, PAC, PIA, IMD stb.) átugrunk.
        }
        if ($current !== null) {
            $lines[] = $current;
        }
        if ($reference === '') {
            $reference = $controlRef;
        }
        if ($lines === []) {
            return $fail('no_lines');
        }
        $finalLines = [];
        foreach ($lines as $line) {
            if (trim($line['item_code']) === '') {
                return $fail('line_without_item');
            }
            $qty = 0;
            foreach (['12', '113', '21', '47', '1'] as $preferred) {
                if (isset($line['quantities'][$preferred])) {
                    $qty = (int)round($line['quantities'][$preferred]);
                    break;
                }
            }
            if ($qty === 0 && $line['quantities'] !== []) {
                $qty = (int)round((float)reset($line['quantities']));
            }
            $finalLines[] = [
                'item_code' => trim($line['item_code']),
                'qty' => $qty,
                'lot_code' => trim($line['lot_code']),
                'sscc' => $line['sscc'],
            ];
        }
        $due = $type === 'DELFOR'
            ? ($dates['2'] ?? $dates['64'] ?? $dates['137'] ?? null)
            : ($dates['11'] ?? $dates['2'] ?? $dates['137'] ?? null);
        return ['ok' => true, 'error' => null, 'detail' => '', 'message' => [
            'type' => $type,
            'reference' => mb_substr($reference, 0, 100),
            'order_reference' => mb_substr($orderReference, 0, 100),
            'document_date' => $dates['137'] ?? null,
            'due_date' => $due,
            'buyer_code' => $parties['BY']['code'] ?? '',
            'buyer_name' => $parties['BY']['name'] ?? '',
            'delivery_code' => $parties['DP']['code'] ?? '',
            'supplier_code' => $parties['SU']['code'] ?? ($parties['SE']['code'] ?? ''),
            'lines' => $finalLines,
        ]];
    }

    /** DTM dátum (102/203/204/101/201 formátum) Y-m-d alakra, vagy null. */
    private static function parseEdiDate(string $value, string $format): ?string
    {
        $value = trim($value);
        $year = $month = $day = null;
        if ($format === '102' && preg_match('/^(\d{4})(\d{2})(\d{2})$/', $value, $m)) {
            [, $year, $month, $day] = $m;
        } elseif (($format === '203' || $format === '204')
            && preg_match('/^(\d{4})(\d{2})(\d{2})\d{4}(\d{2})?$/', $value, $m)) {
            [, $year, $month, $day] = $m;
        } elseif ($format === '101' && preg_match('/^(\d{2})(\d{2})(\d{2})$/', $value, $m)) {
            $year = '20' . $m[1];
            $month = $m[2];
            $day = $m[3];
        } elseif ($format === '201' && preg_match('/^(\d{2})(\d{2})(\d{2})\d{4}$/', $value, $m)) {
            $year = '20' . $m[1];
            $month = $m[2];
            $day = $m[3];
        } else {
            return null;
        }
        if (!checkdate((int)$month, (int)$day, (int)$year)) {
            return null;
        }
        return sprintf('%04d-%02d-%02d', (int)$year, (int)$month, (int)$day);
    }

    /**
     * Feltöltött EDIFACT rögzítése az edi_messages táblába, LIN soronként.
     * Partner/termék/sarzs kódegyezés alapján kapcsolódik; ami nem
     * található, üres marad (a referencia őrzi a BGM hivatkozást).
     * Ugyanaz a BGM referencia kétszer nem rögzíthető.
     *
     * @return array{ok:bool, error:?string, detail:string, created:string[], messages:array}
     */
    public static function importEdifact(PDO $db, string $content): array
    {
        $parsed = self::parseEdifact($content);
        if (!$parsed['ok']) {
            return ['ok' => false, 'error' => $parsed['error'], 'detail' => $parsed['detail'],
                    'created' => [], 'messages' => []];
        }
        // Duplikáció-ellenőrzés minden üzenetre, még beszúrás előtt.
        $seen = [];
        foreach ($parsed['messages'] as $message) {
            $reference = $message['reference'];
            if (isset($seen[$reference])) {
                return ['ok' => false, 'error' => 'duplicate', 'detail' => $reference,
                        'created' => [], 'messages' => []];
            }
            $seen[$reference] = true;
            $stmt = $db->prepare(
                'SELECT COUNT(*) FROM edi_messages WHERE code = :r OR reference = :r'
            );
            $stmt->execute(['r' => $reference]);
            if ((int)$stmt->fetchColumn() > 0) {
                return ['ok' => false, 'error' => 'duplicate', 'detail' => $reference,
                        'created' => [], 'messages' => []];
            }
        }

        $idByCode = function (string $table, string $code) use ($db): ?int {
            if (trim($code) === '') {
                return null;
            }
            $allowed = ['partners', 'products', 'finished_lots'];
            if (!in_array($table, $allowed, true)) {
                return null;
            }
            $stmt = $db->prepare("SELECT id FROM $table WHERE code = :c LIMIT 1");
            $stmt->execute(['c' => trim($code)]);
            $id = $stmt->fetchColumn();
            return $id === false ? null : (int)$id;
        };

        $created = [];
        $own = !$db->inTransaction();
        if ($own) {
            $db->beginTransaction();
        }
        try {
            $insert = $db->prepare(
                'INSERT INTO edi_messages
                    (code, type, partner_id, product_id, finished_lot_id, qty, due_date, status, reference)
                 VALUES (:c, :t, :pa, :pr, :f, :q, :d, :s, :r)'
            );
            foreach ($parsed['messages'] as $message) {
                $isDelfor = $message['type'] === 'DELFOR';
                $partnerId = $idByCode('partners', $message['buyer_code'])
                    ?? $idByCode('partners', $message['delivery_code'])
                    ?? $idByCode('partners', $message['supplier_code']);
                foreach ($message['lines'] as $line) {
                    $finishedLotId = $idByCode('finished_lots', $line['lot_code']);
                    if ($finishedLotId === null && $line['sscc'] !== ''
                        && self::tableExists($db, 'sscc_labels')) {
                        $stmt = $db->prepare(
                            'SELECT finished_lot_id FROM sscc_labels WHERE sscc = :s LIMIT 1'
                        );
                        $stmt->execute(['s' => $line['sscc']]);
                        $found = $stmt->fetchColumn();
                        $finishedLotId = $found === false ? null : (int)$found;
                    }
                    $code = self::nextCode($db, 'edi_messages', $isDelfor ? 'DEL' : 'ASN');
                    $insert->execute([
                        'c' => $code,
                        't' => $isDelfor ? 'calloff' : 'asn',
                        'pa' => $partnerId,
                        'pr' => $idByCode('products', $line['item_code']),
                        'f' => $finishedLotId,
                        'q' => $line['qty'],
                        'd' => $message['due_date'],
                        's' => 'received',
                        'r' => $message['reference'],
                    ]);
                    $created[] = $code;
                }
            }
            if ($own) {
                $db->commit();
            }
        } catch (Throwable $e) {
            if ($own && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
        return ['ok' => true, 'error' => null, 'detail' => '',
                'created' => $created, 'messages' => $parsed['messages']];
    }

    // --- SSCC / VDA 4994 jellegű címke ---

    /**
     * GS1 cégprefix a beállításokból (gs1_company_prefix,
     * sscc_company_prefix vagy company_prefix kulcs), különben demó prefix.
     * @return array{prefix:string, is_demo:bool, extension_digit:string}
     */
    public static function companyPrefix(PDO $db): array
    {
        foreach (['gs1_company_prefix', 'sscc_company_prefix', 'company_prefix'] as $key) {
            $digits = preg_replace('/\D/', '', self::settingValue($db, $key)) ?? '';
            $length = strlen($digits);
            if ($length >= 6 && $length <= 12 && trim($digits, '0') !== '') {
                return ['prefix' => $digits, 'is_demo' => false,
                        'extension_digit' => self::extensionDigit($db)];
            }
        }
        return ['prefix' => self::DEMO_COMPANY_PREFIX, 'is_demo' => true,
                'extension_digit' => self::extensionDigit($db)];
    }

    private static function extensionDigit(PDO $db): string
    {
        $value = trim(self::settingValue($db, 'sscc_extension_digit', '0'));
        return preg_match('/^[0-9]$/', $value) ? $value : '0';
    }

    /**
     * GS1 ellenőrző számjegy a 17 jegyű SSCC törzsre: jobbról haladva
     * minden második számjegy (a ellenőrző jegy melletti az első) 3-as
     * szorzót kap; az ellenőrző jegy a 10-re kiegészítés.
     */
    public static function ssccCheckDigit(string $body17): int
    {
        $sum = 0;
        $multiplyByThree = true;
        for ($i = strlen($body17) - 1; $i >= 0; $i--) {
            $digit = (int)$body17[$i];
            $sum += $multiplyByThree ? $digit * 3 : $digit;
            $multiplyByThree = !$multiplyByThree;
        }
        return (10 - ($sum % 10)) % 10;
    }

    /** 18 jegyű SSCC érvényességének ellenőrzése (formátum + ellenőrző jegy). */
    public static function isValidSscc(string $sscc): bool
    {
        return (bool)preg_match('/^\d{18}$/', $sscc)
            && self::ssccCheckDigit(substr($sscc, 0, 17)) === (int)$sscc[17];
    }

    public static function ssccLabels(PDO $db, int $limit = 30): array
    {
        $stmt = $db->prepare(
            "SELECT sl.*, fl.code AS current_lot_code
             FROM sscc_labels sl
             LEFT JOIN finished_lots fl ON fl.id = sl.finished_lot_id
             ORDER BY sl.id DESC LIMIT :lim"
        );
        $stmt->bindValue('lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function ssccLabelById(PDO $db, int $id): ?array
    {
        $stmt = $db->prepare('SELECT * FROM sscc_labels WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Új SSCC címke egy késztermék-sarzshoz. A címkeadatok (partner,
     * termék, sarzs, mennyiség) pillanatképként tárolódnak, hogy az
     * újranyomtatás később is ugyanazt mutassa.
     * @return array{ok:bool, error:?string, label:?array}
     */
    public static function createSsccLabel(PDO $db, int $finishedLotId, string $createdBy): array
    {
        $stmt = $db->prepare(
            "SELECT fl.*, pr.name AS product_name, pr.code AS product_code,
                    pa.name AS partner_name, pa.code AS partner_code
             FROM finished_lots fl
             LEFT JOIN products pr ON pr.id = fl.product_id
             LEFT JOIN partners pa ON pa.id = fl.partner_id
             WHERE fl.id = :id"
        );
        $stmt->execute(['id' => $finishedLotId]);
        $lot = $stmt->fetch();
        if (!$lot) {
            return ['ok' => false, 'error' => 'not_found', 'label' => null];
        }
        $prefixInfo = self::companyPrefix($db);
        $prefix = $prefixInfo['prefix'];
        // SSCC törzs: bővítő jegy (1) + cégprefix + sorozatszám = 17 jegy.
        $serialLength = 16 - strlen($prefix);
        $maxSerial = (10 ** $serialLength) - 1;

        $stmt = $db->prepare(
            'SELECT COALESCE(MAX(CAST(serial_reference AS UNSIGNED)), 0)
             FROM sscc_labels WHERE company_prefix = :p'
        );
        $stmt->execute(['p' => $prefix]);
        $nextSerial = (int)$stmt->fetchColumn() + 1;

        $insert = $db->prepare(
            'INSERT INTO sscc_labels
                (finished_lot_id, sscc, company_prefix, serial_reference, is_demo_prefix,
                 partner_name, product_code, product_name, lot_code, qty, created_by)
             VALUES (:f, :sscc, :prefix, :serial, :demo, :partner, :pcode, :pname, :lot, :qty, :by)'
        );
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $serial = ($attempt === 0 && $nextSerial <= $maxSerial)
                ? $nextSerial
                : random_int(1, $maxSerial);
            $serialText = str_pad((string)$serial, $serialLength, '0', STR_PAD_LEFT);
            $body = $prefixInfo['extension_digit'] . $prefix . $serialText;
            $sscc = $body . self::ssccCheckDigit($body);
            try {
                $insert->execute([
                    'f' => $finishedLotId,
                    'sscc' => $sscc,
                    'prefix' => $prefix,
                    'serial' => $serialText,
                    'demo' => $prefixInfo['is_demo'] ? 1 : 0,
                    'partner' => mb_substr((string)($lot['partner_name'] ?? ''), 0, 150),
                    'pcode' => mb_substr((string)($lot['product_code'] ?? ''), 0, 30),
                    'pname' => mb_substr((string)($lot['product_name'] ?? ''), 0, 150),
                    'lot' => mb_substr((string)$lot['code'], 0, 60),
                    'qty' => max(0, (int)$lot['qty']),
                    'by' => mb_substr($createdBy, 0, 100),
                ]);
                return ['ok' => true, 'error' => null,
                        'label' => self::ssccLabelById($db, (int)$db->lastInsertId())];
            } catch (PDOException $e) {
                if ((string)$e->getCode() !== '23000') {
                    throw $e;
                }
                // Ütköző SSCC (párhuzamos generálás): új sorozatszámmal újra.
            }
        }
        return ['ok' => false, 'error' => 'sscc_collision', 'label' => null];
    }

    /**
     * ZPL címke (4x6 hüvelyk, 203 dpi) VDA 4994 jellegű elrendezéssel.
     * A vonalkód Code 128 az SSCC 18 jegyével; az ember által olvasható
     * alak az (00) alkalmazásazonosítóval szerepel.
     * @param array<string,string> $labels mezőfeliratok (honosítva adhatók át)
     */
    public static function buildZpl(array $label, array $labels = []): string
    {
        $labels += [
            'partner' => 'Partner', 'product' => 'Product', 'lot' => 'Lot',
            'qty' => 'Qty', 'date' => 'Date', 'sscc' => 'SSCC',
            'title' => 'VDA 4994 / SSCC',
        ];
        $clean = fn($value): string => trim(str_replace(
            ['^', '~', '\\', "\r", "\n", "\0"], ' ', (string)$value
        ));
        $date = '';
        if (!empty($label['created_at'])) {
            $timestamp = strtotime((string)$label['created_at']);
            $date = $timestamp === false ? '' : date('Y-m-d', $timestamp);
        }
        $sscc = preg_replace('/\D/', '', (string)($label['sscc'] ?? '')) ?? '';
        $lines = [
            '^XA',
            '^CI28',
            '^PW812',
            '^LL1218',
            '^LH0,0',
            '^FO40,30^GB732,1150,3^FS',
            '^FO60,55^A0N,44,44^FD' . $clean($labels['title']) . '^FS',
            '^FO40,120^GB732,3,3^FS',
            '^FO60,145^A0N,30,30^FD' . $clean($labels['partner']) . ':^FS',
            '^FO60,185^A0N,40,40^FD' . $clean($label['partner_name'] ?? '') . '^FS',
            '^FO40,245^GB732,3,3^FS',
            '^FO60,270^A0N,30,30^FD' . $clean($labels['product']) . ':^FS',
            '^FO60,310^A0N,40,40^FD' . $clean(trim(
                (string)($label['product_code'] ?? '') . ' ' . (string)($label['product_name'] ?? '')
            )) . '^FS',
            '^FO40,370^GB732,3,3^FS',
            '^FO60,395^A0N,30,30^FD' . $clean($labels['lot']) . ':^FS',
            '^FO60,435^A0N,48,48^FD' . $clean($label['lot_code'] ?? '') . '^FS',
            '^FO430,395^A0N,30,30^FD' . $clean($labels['qty']) . ':^FS',
            '^FO430,435^A0N,48,48^FD' . (int)($label['qty'] ?? 0) . '^FS',
            '^FO60,505^A0N,30,30^FD' . $clean($labels['date']) . ': ' . $date . '^FS',
            '^FO40,560^GB732,3,3^FS',
            '^FO60,590^A0N,30,30^FD' . $clean($labels['sscc']) . ':^FS',
            '^FO60,630^A0N,44,44^FD(00)' . $sscc . '^FS',
            '^FO60,700^BY3^BCN,220,Y,N,N^FD' . $sscc . '^FS',
            '^XZ',
        ];
        return implode("\n", $lines) . "\n";
    }

    // --- PPAP dokumentumcsatolás ---

    public static function attachmentDir(): string
    {
        $root = defined('APP_ROOT') ? APP_ROOT : dirname(__DIR__);
        return $root . '/storage/uploads/ppap';
    }

    private static function ensureAttachmentDir(): string
    {
        $dir = self::attachmentDir();
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        // Védőfájlok: a csatolmány csak a ppap-attachment.php-n át érhető el.
        if (!is_file($dir . '/.htaccess')) {
            @file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n");
        }
        if (!is_file($dir . '/index.html')) {
            @file_put_contents($dir . '/index.html', '');
        }
        return $dir;
    }

    public static function ppapAttachments(PDO $db, int $limit = 50): array
    {
        $stmt = $db->prepare(
            "SELECT a.*, pr.name AS product_name, pr.code AS product_code,
                    pa.name AS partner_name
             FROM ppap_attachments a
             JOIN ppap_packages pp ON pp.id = a.ppap_id
             LEFT JOIN products pr ON pr.id = pp.product_id
             LEFT JOIN partners pa ON pa.id = pp.partner_id
             ORDER BY a.id DESC LIMIT :lim"
        );
        $stmt->bindValue('lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function attachmentById(PDO $db, int $id): ?array
    {
        $stmt = $db->prepare('SELECT * FROM ppap_attachments WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** A csatolmány fájlútvonala, ha a tárolt név szabályos és a könyvtáron belül van. */
    public static function attachmentPath(array $attachment): ?string
    {
        $stored = (string)($attachment['stored_name'] ?? '');
        if (!preg_match('/^[a-f0-9]{32}\.(pdf|png|jpg|jpeg|txt|csv|xlsx|docx)$/', $stored)) {
            return null;
        }
        $dir = realpath(self::attachmentDir());
        if ($dir === false) {
            return null;
        }
        $path = realpath($dir . DIRECTORY_SEPARATOR . $stored);
        if ($path === false || !str_starts_with($path, $dir . DIRECTORY_SEPARATOR)) {
            return null;
        }
        return $path;
    }

    /**
     * PPAP csatolmány biztonságos feltöltése: méret-, kiterjesztés- és
     * MIME-ellenőrzés, véletlen tárolt név, eredeti név metaadatként.
     * @param array $file egy $_FILES elem
     * @return array{ok:bool, error:?string, detail:string, attachment:?array}
     */
    public static function storePpapAttachment(
        PDO $db, int $ppapId, array $file, string $uploadedBy
    ): array {
        $fail = fn(string $error, string $detail = ''): array =>
            ['ok' => false, 'error' => $error, 'detail' => $detail, 'attachment' => null];

        if (!self::rowExists($db, 'ppap_packages', $ppapId)) {
            return $fail('ppap_not_found');
        }
        $uploadError = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($uploadError === UPLOAD_ERR_NO_FILE) {
            return $fail('no_file');
        }
        if ($uploadError === UPLOAD_ERR_INI_SIZE || $uploadError === UPLOAD_ERR_FORM_SIZE) {
            return $fail('too_large');
        }
        if ($uploadError !== UPLOAD_ERR_OK) {
            return $fail('upload_failed');
        }
        $tmpName = (string)($file['tmp_name'] ?? '');
        if ($tmpName === '' || !is_uploaded_file($tmpName)) {
            return $fail('upload_failed');
        }
        $size = filesize($tmpName);
        if ($size === false || $size === 0) {
            return $fail('empty_file');
        }
        if ($size > self::ATTACHMENT_MAX_BYTES) {
            return $fail('too_large');
        }
        $originalName = basename(str_replace('\\', '/', (string)($file['name'] ?? '')));
        $originalName = trim(preg_replace('/[\x00-\x1F\x7F]/u', '', $originalName) ?? '');
        if ($originalName === '') {
            $originalName = 'file';
        }
        $originalName = mb_substr($originalName, 0, 200);
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (!isset(self::ATTACHMENT_TYPES[$extension])) {
            return $fail('bad_type', $extension);
        }
        $mime = 'application/octet-stream';
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $detected = finfo_file($finfo, $tmpName);
                if (is_string($detected) && $detected !== '') {
                    $mime = $detected;
                }
            }
        } elseif (function_exists('mime_content_type')) {
            $detected = mime_content_type($tmpName);
            if (is_string($detected) && $detected !== '') {
                $mime = $detected;
            }
        }
        if (!in_array($mime, self::ATTACHMENT_TYPES[$extension], true)) {
            return $fail('bad_mime', $mime);
        }

        $dir = self::ensureAttachmentDir();
        $storedName = bin2hex(random_bytes(16)) . '.' . $extension;
        $target = $dir . DIRECTORY_SEPARATOR . $storedName;
        if (!move_uploaded_file($tmpName, $target)) {
            return $fail('upload_failed');
        }
        @chmod($target, 0640);
        try {
            $db->prepare(
                'INSERT INTO ppap_attachments
                    (ppap_id, original_name, stored_name, mime_type, size_bytes, sha256, uploaded_by)
                 VALUES (:pp, :orig, :stored, :mime, :size, :sha, :by)'
            )->execute([
                'pp' => $ppapId,
                'orig' => $originalName,
                'stored' => $storedName,
                'mime' => $mime,
                'size' => $size,
                'sha' => hash_file('sha256', $target) ?: '',
                'by' => mb_substr($uploadedBy, 0, 100),
            ]);
        } catch (Throwable $e) {
            @unlink($target);
            throw $e;
        }
        return ['ok' => true, 'error' => null, 'detail' => '',
                'attachment' => self::attachmentById($db, (int)$db->lastInsertId())];
    }

    // --- PPAP élő kapcsolat: PFMEA / control plan / MSA ---

    /** Kapcsolattípus => [cél tábla, FK oszlop a ppap_links táblában]. */
    private const LINK_TARGETS = [
        'pfmea' => ['pfmea_items', 'pfmea_item_id'],
        'control_plan' => ['control_plan_items', 'control_plan_item_id'],
        'msa' => ['msa_studies', 'msa_study_id'],
    ];

    public static function ppapLinks(PDO $db, int $limit = 100): array
    {
        $stmt = $db->prepare(
            "SELECT l.*, pr.name AS product_name, pr.code AS product_code,
                    pa.name AS partner_name,
                    CASE l.link_type
                        WHEN 'pfmea' THEN pf.process_step
                        WHEN 'control_plan' THEN cp.characteristic
                        ELSE ms.gauge_name
                    END AS target_label,
                    CASE l.link_type
                        WHEN 'pfmea' THEN pf.failure_mode
                        WHEN 'control_plan' THEN cp.spec
                        ELSE ms.characteristic
                    END AS target_detail
             FROM ppap_links l
             JOIN ppap_packages pp ON pp.id = l.ppap_id
             LEFT JOIN products pr ON pr.id = pp.product_id
             LEFT JOIN partners pa ON pa.id = pp.partner_id
             LEFT JOIN pfmea_items pf ON pf.id = l.pfmea_item_id
             LEFT JOIN control_plan_items cp ON cp.id = l.control_plan_item_id
             LEFT JOIN msa_studies ms ON ms.id = l.msa_study_id
             ORDER BY pr.name, l.link_type, l.id
             LIMIT :lim"
        );
        $stmt->bindValue('lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * PPAP csomag összekapcsolása PFMEA/control plan/MSA rekorddal.
     * @return array{ok:bool, error:?string}
     */
    public static function createPpapLink(
        PDO $db, int $ppapId, string $type, int $targetId, string $note, string $createdBy
    ): array {
        if (!isset(self::LINK_TARGETS[$type])) {
            return ['ok' => false, 'error' => 'bad_link_type'];
        }
        [$table, $column] = self::LINK_TARGETS[$type];
        if (!self::rowExists($db, 'ppap_packages', $ppapId)
            || !self::rowExists($db, $table, $targetId)) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        $stmt = $db->prepare(
            "SELECT COUNT(*) FROM ppap_links WHERE ppap_id = :pp AND $column = :target"
        );
        $stmt->execute(['pp' => $ppapId, 'target' => $targetId]);
        if ((int)$stmt->fetchColumn() > 0) {
            return ['ok' => false, 'error' => 'duplicate'];
        }
        $db->prepare(
            "INSERT INTO ppap_links (ppap_id, link_type, $column, note, created_by)
             VALUES (:pp, :type, :target, :note, :by)"
        )->execute([
            'pp' => $ppapId, 'type' => $type, 'target' => $targetId,
            'note' => mb_substr(trim($note), 0, 250),
            'by' => mb_substr($createdBy, 0, 100),
        ]);
        return ['ok' => true, 'error' => null];
    }

    public static function deletePpapLink(PDO $db, int $id): bool
    {
        $stmt = $db->prepare('DELETE FROM ppap_links WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Termék szerinti kapcsolási javaslatok: a PPAP csomag termékéhez
     * tartozó, még nem kapcsolt PFMEA/control plan tételek, valamint
     * MSA tanulmányok, amelyek jellemzője szerepel a termék control
     * planjében (az msa_studies táblának nincs product_id oszlopa).
     * @return array<int,array{ppap_id:int, product_label:string, type:string,
     *                         target_id:int, label:string, detail:string}>
     */
    public static function ppapLinkSuggestions(PDO $db): array
    {
        $suggestions = [];
        $queries = [
            'pfmea' => "SELECT pp.id AS ppap_id, pf.id AS target_id,
                            pf.process_step AS label, pf.failure_mode AS detail,
                            pr.code AS product_code, pr.name AS product_name
                        FROM pfmea_items pf
                        JOIN ppap_packages pp ON pp.product_id = pf.product_id
                        JOIN products pr ON pr.id = pp.product_id
                        LEFT JOIN ppap_links l
                            ON l.ppap_id = pp.id AND l.pfmea_item_id = pf.id
                        WHERE l.id IS NULL
                        ORDER BY pr.name, pf.id LIMIT 50",
            'control_plan' => "SELECT pp.id AS ppap_id, cp.id AS target_id,
                            cp.characteristic AS label, cp.spec AS detail,
                            pr.code AS product_code, pr.name AS product_name
                        FROM control_plan_items cp
                        JOIN ppap_packages pp ON pp.product_id = cp.product_id
                        JOIN products pr ON pr.id = pp.product_id
                        LEFT JOIN ppap_links l
                            ON l.ppap_id = pp.id AND l.control_plan_item_id = cp.id
                        WHERE l.id IS NULL
                        ORDER BY pr.name, cp.id LIMIT 50",
            'msa' => "SELECT DISTINCT pp.id AS ppap_id, ms.id AS target_id,
                            ms.gauge_name AS label, ms.characteristic AS detail,
                            pr.code AS product_code, pr.name AS product_name
                        FROM msa_studies ms
                        JOIN control_plan_items cp
                            ON LOWER(TRIM(cp.characteristic)) = LOWER(TRIM(ms.characteristic))
                        JOIN ppap_packages pp ON pp.product_id = cp.product_id
                        JOIN products pr ON pr.id = pp.product_id
                        LEFT JOIN ppap_links l
                            ON l.ppap_id = pp.id AND l.msa_study_id = ms.id
                        WHERE l.id IS NULL
                        ORDER BY pr.name, ms.id LIMIT 50",
        ];
        foreach ($queries as $type => $sql) {
            foreach ($db->query($sql)->fetchAll() as $row) {
                $suggestions[] = [
                    'ppap_id' => (int)$row['ppap_id'],
                    'product_label' => trim((string)$row['product_code'] . ' · '
                        . (string)$row['product_name']),
                    'type' => $type,
                    'target_id' => (int)$row['target_id'],
                    'label' => (string)$row['label'],
                    'detail' => (string)$row['detail'],
                ];
            }
        }
        return $suggestions;
    }

    // --- Beszállítói PPAP és SCAR ---

    public static function supplierPpaps(PDO $db): array
    {
        return $db->query(
            "SELECT sp.*, pa.name AS partner_name, pa.code AS partner_code,
                    pr.name AS product_name, pr.code AS product_code
             FROM supplier_ppap sp
             LEFT JOIN partners pa ON pa.id = sp.partner_id
             LEFT JOIN products pr ON pr.id = sp.product_id
             ORDER BY sp.due_date IS NULL, sp.due_date ASC, sp.id DESC"
        )->fetchAll();
    }

    public static function createSupplierPpap(
        PDO $db, int $partnerId, ?int $productId, int $level, string $status,
        ?string $dueDate, string $owner, string $note
    ): string {
        $code = self::nextCode($db, 'supplier_ppap', 'SPPAP');
        $db->prepare(
            'INSERT INTO supplier_ppap
                (code, partner_id, product_id, level, status, due_date, owner, note)
             VALUES (:c, :pa, :pr, :level, :status, :due, :owner, :note)'
        )->execute([
            'c' => $code, 'pa' => $partnerId, 'pr' => $productId,
            'level' => max(1, min(5, $level)),
            'status' => in_array($status, self::SUPPLIER_PPAP_STATUSES, true) ? $status : 'requested',
            'due' => $dueDate,
            'owner' => mb_substr(trim($owner), 0, 100),
            'note' => mb_substr(trim($note), 0, 500),
        ]);
        return $code;
    }

    public static function updateSupplierPpap(
        PDO $db, int $id, string $status, ?string $dueDate, string $owner
    ): bool {
        if (!in_array($status, self::SUPPLIER_PPAP_STATUSES, true)) {
            return false;
        }
        $stmt = $db->prepare(
            'UPDATE supplier_ppap SET status = :status, due_date = :due, owner = :owner
             WHERE id = :id'
        );
        $stmt->execute([
            'status' => $status, 'due' => $dueDate,
            'owner' => mb_substr(trim($owner), 0, 100), 'id' => $id,
        ]);
        return self::rowExists($db, 'supplier_ppap', $id);
    }

    public static function supplierScars(PDO $db): array
    {
        return $db->query(
            "SELECT sc.*, pa.name AS partner_name, pa.code AS partner_code,
                    sp.code AS supplier_ppap_code
             FROM supplier_scars sc
             LEFT JOIN partners pa ON pa.id = sc.partner_id
             LEFT JOIN supplier_ppap sp ON sp.id = sc.supplier_ppap_id
             ORDER BY sc.status = 'closed', sc.due_date IS NULL, sc.due_date ASC, sc.id DESC"
        )->fetchAll();
    }

    public static function createScar(
        PDO $db, int $partnerId, ?int $supplierPpapId, string $title, string $description,
        string $severity, ?string $dueDate, string $owner
    ): string {
        $code = self::nextCode($db, 'supplier_scars', 'SCAR');
        $db->prepare(
            'INSERT INTO supplier_scars
                (code, partner_id, supplier_ppap_id, title, description, severity,
                 status, issued_date, due_date, owner)
             VALUES (:c, :pa, :sp, :title, :desc, :severity, :status, :issued, :due, :owner)'
        )->execute([
            'c' => $code, 'pa' => $partnerId, 'sp' => $supplierPpapId,
            'title' => mb_substr(trim($title), 0, 200),
            'desc' => mb_substr(trim($description), 0, 2000),
            'severity' => in_array($severity, self::SCAR_SEVERITIES, true) ? $severity : 'major',
            'status' => 'open',
            'issued' => date('Y-m-d'),
            'due' => $dueDate,
            'owner' => mb_substr(trim($owner), 0, 100),
        ]);
        return $code;
    }

    /**
     * SCAR válasz/intézkedés/státusz mentése kapuval: lezárás csak
     * kitöltött javító intézkedéssel lehetséges.
     * @return array{ok:bool, error:?string}
     */
    public static function updateScar(
        PDO $db, int $id, string $status, string $response, string $correctiveAction,
        ?string $dueDate, string $owner
    ): array {
        if (!in_array($status, self::SCAR_STATUSES, true)) {
            return ['ok' => false, 'error' => 'bad_status'];
        }
        $stmt = $db->prepare('SELECT id, corrective_action FROM supplier_scars WHERE id = :id');
        $stmt->execute(['id' => $id]);
        if (!$stmt->fetch()) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        if ($status === 'closed' && trim($correctiveAction) === '') {
            return ['ok' => false, 'error' => 'scar_gate'];
        }
        $db->prepare(
            'UPDATE supplier_scars
             SET status = :status, response = :response,
                 corrective_action = :action, due_date = :due, owner = :owner,
                 closed_at = :closed
             WHERE id = :id'
        )->execute([
            'status' => $status,
            'response' => mb_substr(trim($response), 0, 2000),
            'action' => mb_substr(trim($correctiveAction), 0, 2000),
            'due' => $dueDate,
            'owner' => mb_substr(trim($owner), 0, 100),
            'closed' => $status === 'closed' ? date('Y-m-d H:i:s') : null,
            'id' => $id,
        ]);
        return ['ok' => true, 'error' => null];
    }

    // --- CSR (Customer Specific Requirements) nyilvántartás ---

    public static function csrRequirements(PDO $db): array
    {
        return $db->query(
            "SELECT csr.*, pa.name AS partner_name, pa.code AS partner_code
             FROM csr_requirements csr
             LEFT JOIN partners pa ON pa.id = csr.partner_id
             ORDER BY csr.due_date IS NULL, csr.due_date ASC, csr.id DESC"
        )->fetchAll();
    }

    public static function createCsr(
        PDO $db, ?int $partnerId, string $customerName, string $requirement,
        string $source, string $version, string $status, string $owner,
        ?string $dueDate, string $note
    ): string {
        $customerName = trim($customerName);
        if ($customerName === '' && $partnerId !== null) {
            $stmt = $db->prepare('SELECT name FROM partners WHERE id = :id');
            $stmt->execute(['id' => $partnerId]);
            $customerName = (string)($stmt->fetchColumn() ?: '');
        }
        $code = self::nextCode($db, 'csr_requirements', 'CSR');
        $db->prepare(
            'INSERT INTO csr_requirements
                (code, partner_id, customer_name, requirement, source, version,
                 compliance_status, owner, due_date, note)
             VALUES (:c, :pa, :customer, :req, :source, :version, :status, :owner, :due, :note)'
        )->execute([
            'c' => $code, 'pa' => $partnerId,
            'customer' => mb_substr($customerName, 0, 150),
            'req' => mb_substr(trim($requirement), 0, 500),
            'source' => mb_substr(trim($source), 0, 200),
            'version' => mb_substr(trim($version), 0, 60),
            'status' => in_array($status, self::CSR_STATUSES, true) ? $status : 'not_assessed',
            'owner' => mb_substr(trim($owner), 0, 100),
            'due' => $dueDate,
            'note' => mb_substr(trim($note), 0, 500),
        ]);
        return $code;
    }

    public static function updateCsr(
        PDO $db, int $id, string $status, string $owner, ?string $dueDate
    ): bool {
        if (!in_array($status, self::CSR_STATUSES, true)) {
            return false;
        }
        $stmt = $db->prepare('SELECT COUNT(*) FROM csr_requirements WHERE id = :id');
        $stmt->execute(['id' => $id]);
        if ((int)$stmt->fetchColumn() === 0) {
            return false;
        }
        $db->prepare(
            'UPDATE csr_requirements
             SET compliance_status = :status, owner = :owner, due_date = :due
             WHERE id = :id'
        )->execute([
            'status' => $status,
            'owner' => mb_substr(trim($owner), 0, 100),
            'due' => $dueDate,
            'id' => $id,
        ]);
        return true;
    }
}
