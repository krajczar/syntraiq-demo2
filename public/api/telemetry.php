<?php
declare(strict_types=1);
/**
 * Gépi telemetria fogadó végpont (100+ gép egyidejű kommunikációjára).
 *
 * Szándékosan NEM használ sessiont és nem tölti be a teljes bootstrapet:
 * a session-zár és a nyelvi rendszer csak lassítaná a gépi forgalmat.
 * Hitelesítés gépenkénti tokennel (Authorization: Bearer <token> vagy
 * X-Machine-Token fejléc); a token SHA-256 hash-e tárolódik a
 * machines.api_token_hash oszlopban, nyers token sosem kerül adatbázisba.
 *
 * Kérés: POST, JSON törzs, egyetlen esemény vagy {"events":[...]} köteg
 * (max 1000 esemény, max 256 KB). Eseménymezők (mind opcionális, kivéve
 * hogy legalább egy értelmes érték legyen):
 *   ts           ISO-8601 időbélyeg (hiányában szerveridő)
 *   cycle_time   ciklusidő másodpercben
 *   shot_counter gépi löket-számláló állása
 *   good         jó darab az időszakban
 *   scrap        selejt az időszakban
 *   status       running|idle|setup|alarm|off
 * Válasz: 202 {"accepted":n,"machine_id":id}
 */
define('APP_ROOT', dirname(__DIR__, 2));
require APP_ROOT . '/src/Data.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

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

$token = '';
$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
if (stripos($auth, 'Bearer ') === 0) {
    $token = trim(substr($auth, 7));
} elseif (!empty($_SERVER['HTTP_X_MACHINE_TOKEN'])) {
    $token = trim((string)$_SERVER['HTTP_X_MACHINE_TOKEN']);
}
if ($token === '' || strlen($token) > 200) {
    fail(401, 'missing_token');
}

$raw = file_get_contents('php://input', false, null, 0, 262145);
if ($raw === false || strlen($raw) > 262144) {
    fail(413, 'payload_too_large');
}
$payload = json_decode($raw, true);
if (!is_array($payload)) {
    fail(400, 'invalid_json');
}
$events = $payload['events'] ?? [$payload];
if (!is_array($events) || $events === [] || count($events) > 1000) {
    fail(400, 'invalid_events');
}

$config = require APP_ROOT . '/config.php';
date_default_timezone_set($config['timezone'] ?? 'Europe/Budapest');
$db = Data::connect($config['db']);

$stmt = $db->prepare('SELECT id, name, active FROM machines WHERE api_token_hash = :h');
$stmt->execute(['h' => hash('sha256', $token)]);
$machine = $stmt->fetch();
if (!$machine) {
    fail(401, 'invalid_token');
}
if (!(int)$machine['active']) {
    // Kivont gép tokenje nem fogad adatot (inaktiváláskor a hash is törlődik).
    fail(401, 'machine_inactive');
}
$machineId = (int)$machine['id'];

$validStatus = ['running', 'idle', 'setup', 'alarm', 'off'];
$rows = [];
$lastStatus = null;
$lastCycle = null;
foreach ($events as $ev) {
    if (!is_array($ev)) {
        fail(400, 'invalid_event');
    }
    $ts = null;
    if (!empty($ev['ts'])) {
        $dt = DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, (string)$ev['ts'])
            ?: (strtotime((string)$ev['ts']) ? new DateTimeImmutable('@' . strtotime((string)$ev['ts'])) : null);
        if ($dt === null) {
            fail(400, 'invalid_ts');
        }
        $ts = $dt->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
    }
    $status = isset($ev['status']) && in_array($ev['status'], $validStatus, true)
        ? (string)$ev['status'] : null;
    $cycle = isset($ev['cycle_time']) && is_numeric($ev['cycle_time'])
        ? max(0.0, min(3600.0, (float)$ev['cycle_time'])) : null;
    $rows[] = [
        $machineId,
        $ts ?? date('Y-m-d H:i:s'),
        $cycle,
        isset($ev['shot_counter']) && is_numeric($ev['shot_counter']) ? (int)$ev['shot_counter'] : null,
        isset($ev['good']) && is_numeric($ev['good']) ? max(0, (int)$ev['good']) : 0,
        isset($ev['scrap']) && is_numeric($ev['scrap']) ? max(0, (int)$ev['scrap']) : 0,
        $status,
    ];
    if ($status !== null) {
        $lastStatus = $status;
    }
    if ($cycle !== null) {
        $lastCycle = $cycle;
    }
}

// Kötegelt beszúrás egyetlen prepared statementtel (1000 sor max).
$placeholders = implode(',', array_fill(0, count($rows), '(?,?,?,?,?,?,?)'));
$params = [];
foreach ($rows as $r) {
    array_push($params, ...$r);
}
$db->beginTransaction();
try {
    $db->prepare(
        "INSERT INTO telemetry (machine_id, ts, cycle_time, shot_counter, good, scrap, status)
         VALUES $placeholders"
    )->execute($params);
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
    error_log('telemetry: ' . $e->getMessage());
    fail(500, 'store_failed');
}

http_response_code(202);
echo json_encode(['accepted' => count($rows), 'machine_id' => $machineId]);
