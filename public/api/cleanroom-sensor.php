<?php
declare(strict_types=1);
/**
 * Tisztateres szenzor fogadó végpont.
 *
 * Szándékosan NEM használ sessiont és nem tölti be a teljes
 * bootstrapet (a telemetria végpont mintájára). Hitelesítés
 * szenzoronkénti tokennel (Authorization: Bearer <token> vagy
 * X-Sensor-Token fejléc); a token SHA-256 hash-e tárolódik a
 * cleanroom_sensors.token_hash oszlopban, nyers token sosem kerül
 * adatbázisba. Inaktív szenzor és rossz token egyaránt 401.
 *
 * Kérés: POST, JSON törzs (max 16 KB):
 *   particles_05   részecske >=0,5 µm, db/m3 (kötelező, egész)
 *   temperature    hőmérséklet °C (kötelező, -40..80)
 *   humidity       relatív páratartalom % (kötelező, 0..100)
 *   pressure_diff  nyomáskülönbség Pa (kötelező, -200..200)
 *   measured_at    ISO-8601 időbélyeg (opcionális, hiányában szerveridő)
 * A mérés a cleanroom_readings táblába kerül, az Industry
 * értékelésével (ok / alert / action).
 * Válasz: 201 {"accepted":true,"reading_id":id,"sensor_code":...,
 *              "cleanroom_id":id,"result":"ok|alert|action","measured_at":...}
 */
define('APP_ROOT', dirname(__DIR__, 2));
require APP_ROOT . '/src/Data.php';
require APP_ROOT . '/src/Industry.php';
require APP_ROOT . '/src/CleanExtensions.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function clean_sensor_fail(int $code, string $error, ?string $field = null): void
{
    http_response_code($code);
    $body = ['error' => $error];
    if ($field !== null) {
        $body['field'] = $field;
    }
    echo json_encode($body);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    clean_sensor_fail(405, 'method_not_allowed');
}

$token = '';
$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
if (stripos($auth, 'Bearer ') === 0) {
    $token = trim(substr($auth, 7));
} elseif (!empty($_SERVER['HTTP_X_SENSOR_TOKEN'])) {
    $token = trim((string)$_SERVER['HTTP_X_SENSOR_TOKEN']);
}
if ($token === '' || strlen($token) > 200) {
    clean_sensor_fail(401, 'missing_token');
}

$raw = file_get_contents('php://input', false, null, 0, 16385);
if ($raw === false || strlen($raw) > 16384) {
    clean_sensor_fail(413, 'payload_too_large');
}
$payload = json_decode($raw, true);
if (!is_array($payload)) {
    clean_sensor_fail(400, 'invalid_json');
}

$config = require APP_ROOT . '/config.php';
date_default_timezone_set($config['timezone'] ?? 'Europe/Budapest');

try {
    $db = Data::connect($config['db']);
    $sensor = CleanExtensions::sensorByToken($db, $token);
    if ($sensor === null) {
        clean_sensor_fail(401, 'invalid_token');
    }
    if (!(int)$sensor['active']) {
        clean_sensor_fail(401, 'sensor_inactive');
    }

    $validated = CleanExtensions::validateSensorPayload($payload);
    if ($validated['values'] === null) {
        clean_sensor_fail(400, 'invalid_field', $validated['error']);
    }
    $values = $validated['values'];

    $recorded = CleanExtensions::recordSensorReading(
        $db,
        $sensor,
        $values['particles_05'],
        $values['temperature'],
        $values['humidity'],
        $values['pressure_diff'],
        $values['measured_at']
    );
    if ($recorded === null) {
        clean_sensor_fail(500, 'store_failed');
    }
} catch (Throwable $e) {
    error_log('cleanroom-sensor: ' . $e->getMessage());
    clean_sensor_fail(500, 'store_failed');
}

http_response_code(201);
echo json_encode([
    'accepted' => true,
    'reading_id' => $recorded['id'],
    'sensor_code' => (string)$sensor['code'],
    'cleanroom_id' => (int)$sensor['cleanroom_id'],
    'result' => $recorded['result'],
    'measured_at' => $values['measured_at'] ?? date('Y-m-d H:i:s'),
]);
