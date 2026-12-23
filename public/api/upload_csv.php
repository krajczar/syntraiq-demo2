<?php
declare(strict_types=1);
/**
 * CSV-kompatibilis gépi telemetria végpont a meglévő edge eszközökhöz.
 *
 * Az edge sender változtatás nélkül használhatja: csak az ENDPOINT
 * (https://demo2.syntraiq.eu/api/upload_csv.php) és a token cserélendő.
 * Hitelesítés az 1.0-val azonos módon: X-API-KEY fejléc, gépenkénti
 * token, amelynek SHA-256 hash-e a machines.api_token_hash oszlopban
 * van (ugyanaz a tokenrendszer, mint a JSON /api/telemetry.php-nál;
 * új token: php tools/machine-token.php "GÉPNÉV").
 * Elfogadja az Authorization: Bearer és X-Machine-Token fejlécet is.
 *
 * Törzs: nyers CSV (az ENGEL export formátuma, fejlécsoros vagy
 * definíciós blokkos alak), multipart "file" mezőben is, és
 * Content-Encoding: gzip tömörítéssel is (delta sender). A sender
 * X-Edge-* heartbeat fejlécei elfogadottak; a Demo 2.0-ban nincs
 * edge_health tábla, az életjelet a machines.last_seen_at mutatja.
 *
 * A CSV sorokból telemetry események lesznek: ts, cycle_time ([ZUs]),
 * shot_counter ([SZx]); a kumulált selejtből ([ASZ]) kötegen belüli
 * delta, a jó darab a löket-deltából számolódik (fészekszám nélkül,
 * 1 löket = 1 darab). Ismételt sorok (keepalive, újraküldés) nem
 * duplikálódnak: a már látott löket/időbélyeg csak last_seen_at-ot
 * frissít.
 *
 * Eltérések az 1.0-tól, szándékosan:
 *  - Ismeretlen token: 401, nem jön létre pending_registration gép.
 *  - Nincs raw queue/worker: a sorok azonnal a telemetry táblába
 *    kerülnek, ezért a válasz 200 {"status":"accepted",...}.
 *  - Méretkorlát az 1.0 ingesttel azonos (5 MB), de egy kérésből
 *    legfeljebb az utolsó 1000 adatsor íródik be (a JSON végpont
 *    eseménykorlátja); a kihagyott régebbi sorok száma a válaszban
 *    "skipped" néven szerepel. Így egy hosszabb kiesés utáni nagy
 *    delta-köteg sem akad el véglegesen az edge-en.
 */
define('APP_ROOT', dirname(__DIR__, 2));
require APP_ROOT . '/src/Data.php';
require APP_ROOT . '/src/CsvTelemetryParser.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

const MAX_PAYLOAD_BYTES = 5 * 1024 * 1024;
const MAX_EVENTS = 1000;

function fail(int $code, string $error): void
{
    http_response_code($code);
    echo json_encode(['error' => $error]);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    fail(405, 'method_not_allowed');
}

$token = trim((string)($_SERVER['HTTP_X_API_KEY'] ?? ''));
if ($token === '') {
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (stripos($auth, 'Bearer ') === 0) {
        $token = trim(substr($auth, 7));
    } elseif (!empty($_SERVER['HTTP_X_MACHINE_TOKEN'])) {
        $token = trim((string)$_SERVER['HTTP_X_MACHINE_TOKEN']);
    }
}
if ($token === '' || strlen($token) > 200) {
    fail(401, 'missing_token');
}

$config = require APP_ROOT . '/config.php';
date_default_timezone_set($config['timezone'] ?? 'Europe/Budapest');
$db = Data::connect($config['db']);

$stmt = $db->prepare('SELECT id, name, active FROM machines WHERE api_token_hash = :h');
$stmt->execute(['h' => hash('sha256', $token)]);
$machine = $stmt->fetch();
if (!$machine) {
    // Az 1.0 ilyenkor pending_registration gépet hoz létre; a demóban
    // nem, hogy ismeretlen tokennel ne lehessen gépeket létrehozni.
    fail(401, 'invalid_token');
}
if (!(int)$machine['active']) {
    // Kivont gép tokenje nem fogad adatot (inaktiváláskor a hash is törlődik).
    fail(401, 'machine_inactive');
}
$machineId = (int)$machine['id'];

// --- Törzs: multipart file vagy nyers body, méretkorláttal ---
if (!empty($_FILES['file']['tmp_name']) && is_uploaded_file($_FILES['file']['tmp_name'])) {
    if ((int)($_FILES['file']['size'] ?? 0) > MAX_PAYLOAD_BYTES) {
        fail(413, 'payload_too_large');
    }
    $payload = (string)file_get_contents($_FILES['file']['tmp_name']);
} else {
    $payload = file_get_contents('php://input', false, null, 0, MAX_PAYLOAD_BYTES + 1);
    if ($payload === false) {
        fail(400, 'empty_body');
    }
}
if (strlen($payload) > MAX_PAYLOAD_BYTES) {
    fail(413, 'payload_too_large');
}

// --- gzip törzs (delta sender): fejléc vagy magic byte alapján,
//     a kibontott méret is korlátozott (gzip-bomba ellen) ---
$encoding = strtolower((string)($_SERVER['HTTP_CONTENT_ENCODING'] ?? ''));
if (str_contains($encoding, 'gzip') || substr($payload, 0, 2) === "\x1f\x8b") {
    $decoded = '';
    $ctx = inflate_init(ZLIB_ENCODING_GZIP);
    if ($ctx === false) {
        fail(400, 'invalid_gzip');
    }
    foreach (str_split($payload, 65536) as $chunk) {
        $part = inflate_add($ctx, $chunk);
        if ($part === false) {
            fail(400, 'invalid_gzip');
        }
        $decoded .= $part;
        if (strlen($decoded) > MAX_PAYLOAD_BYTES) {
            fail(413, 'payload_too_large');
        }
    }
    $payload = $decoded;
}
if (trim($payload) === '') {
    fail(400, 'empty_body');
}

try {
    $parsed = CsvTelemetryParser::parse($payload);
} catch (InvalidArgumentException $e) {
    fail(400, $e->getMessage());
}
$rows = $parsed['rows'];
$skipped = $parsed['skipped'];
if (count($rows) > MAX_EVENTS) {
    $skipped += count($rows) - MAX_EVENTS;
    $rows = array_slice($rows, -MAX_EVENTS);
}

// --- Előző állapot: duplikáció-szűrés és delta-bázis ---
$prevStmt = $db->prepare(
    'SELECT ts, shot_counter FROM telemetry WHERE machine_id = :id
     ORDER BY ts DESC, id DESC LIMIT 1'
);
$prevStmt->execute(['id' => $machineId]);
$prev = $prevStmt->fetch() ?: null;
$prevTs = $prev['ts'] ?? null;
$prevShot = ($prev !== null && $prev['shot_counter'] !== null)
    ? (int)$prev['shot_counter'] : null;

$events = [];
$duplicates = 0;
$prevScrapCumulative = null;
$lastStatus = null;
$lastCycle = null;
foreach ($rows as $row) {
    $ts = $row['ts'] ?? date('Y-m-d H:i:s');
    // Keepalive / újraküldött sor: már látott löket, nem újabb időbélyeggel.
    if ($prevShot !== null && $row['shot_counter'] !== null
        && $row['shot_counter'] <= $prevShot
        && $prevTs !== null && $ts <= $prevTs) {
        $duplicates++;
        continue;
    }

    $shotDelta = 0;
    if ($row['shot_counter'] !== null && $prevShot !== null
        && $row['shot_counter'] > $prevShot) {
        $shotDelta = $row['shot_counter'] - $prevShot;
        if ($shotDelta > 100000) {
            $shotDelta = 0; // nem plauzibilis ugrás: bázis-újraállítás
        }
    }
    if ($row['shot_counter'] !== null) {
        $prevShot = $row['shot_counter'];
    }

    if ($row['scrap'] !== null) {
        $scrap = $row['scrap'];
    } elseif ($row['scrap_cumulative'] !== null && $prevScrapCumulative !== null
        && $row['scrap_cumulative'] > $prevScrapCumulative) {
        $scrap = $row['scrap_cumulative'] - $prevScrapCumulative;
    } else {
        // Első sor a kötegben: nincs kumulált bázis, delta nem számolható.
        $scrap = 0;
    }
    if ($row['scrap_cumulative'] !== null) {
        $prevScrapCumulative = $row['scrap_cumulative'];
    }

    $good = $row['good'] ?? max(0, $shotDelta - $scrap);
    // Ciklussor állapot nélkül is futást jelez.
    $status = $row['status']
        ?? (($row['shot_counter'] !== null || $row['cycle_time'] !== null) ? 'running' : null);

    $events[] = [
        $machineId, $ts, $row['cycle_time'], $row['shot_counter'],
        $good, $scrap, $status,
    ];
    if ($status !== null) {
        $lastStatus = $status;
    }
    if ($row['cycle_time'] !== null) {
        $lastCycle = $row['cycle_time'];
    }
}

$db->beginTransaction();
try {
    if ($events !== []) {
        $placeholders = implode(',', array_fill(0, count($events), '(?,?,?,?,?,?,?)'));
        $params = [];
        foreach ($events as $event) {
            array_push($params, ...$event);
        }
        $db->prepare(
            "INSERT INTO telemetry (machine_id, ts, cycle_time, shot_counter, good, scrap, status)
             VALUES $placeholders"
        )->execute($params);
    }
    // last_seen_at minden érvényes küldésnél frissül (heartbeat is),
    // állapot/ciklusidő csak valódi új adatsornál.
    $db->prepare(
        'UPDATE machines SET last_seen_at = NOW()'
        . ($lastStatus !== null ? ', status = :status' : '')
        . ($lastCycle !== null ? ', cycle_time = :cycle' : '')
        . ' WHERE id = :id'
    )->execute(array_filter(
        ['status' => $lastStatus, 'cycle' => $lastCycle, 'id' => $machineId],
        static fn($v) => $v !== null
    ));
    $db->commit();
} catch (Throwable $e) {
    $db->rollBack();
    error_log('upload_csv: ' . $e->getMessage());
    fail(500, 'store_failed');
}

http_response_code(200);
echo json_encode([
    'status' => 'accepted',
    'accepted' => count($events),
    'duplicates' => $duplicates,
    'skipped' => $skipped,
    'machine_id' => $machineId,
]);
