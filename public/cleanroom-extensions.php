<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
require APP_ROOT . '/src/CleanExtensions.php';
requireLogin();
Auth::requirePage('cleanroom');

/**
 * Tisztatér-bővítések és SPC (2026-12-23).
 * Olvasás: cleanroom jog. Szenzorfelvétel/token: csak admin.
 * Mikrobiológiai rögzítés: quality írási jog. SPC szekció: quality olvasási jog.
 */

$errors = [];
$notice = null;
$newToken = null; // ['code' => ..., 'token' => ...] egyszeri megjelenítésre
$isAdmin = Auth::isSuperadmin() || Auth::role() === 'admin';
$canQualityRead = Auth::canRead('quality');
$canQualityWrite = Auth::canWrite('quality');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $action = (string)($_POST['action'] ?? '');
    try {
        if ($action === 'sensor_create' || $action === 'sensor_rotate'
            || $action === 'sensor_activate' || $action === 'sensor_deactivate') {
            Auth::requireAdmin('cleanroom');
            if ($action === 'sensor_create') {
                $code = trim((string)($_POST['code'] ?? ''));
                $name = trim((string)($_POST['name'] ?? ''));
                if ($code === '' || $name === '' || mb_strlen($code) > 40 || mb_strlen($name) > 120) {
                    $errors[] = t('cleanext.sensor.error.code_name');
                } else {
                    $created = CleanExtensions::createSensor(
                        $db, (int)($_POST['cleanroom_id'] ?? 0), $code, $name);
                    if ($created === null) {
                        $errors[] = t('cleanext.sensor.error.room');
                    } else {
                        $newToken = $created;
                        $notice = t('cleanext.sensor.created', ['code' => $code]);
                    }
                }
            } elseif ($action === 'sensor_rotate') {
                $rotated = CleanExtensions::rotateSensorToken($db, (int)($_POST['id'] ?? 0));
                if ($rotated === null) {
                    $errors[] = t('cleanext.error.generic');
                } else {
                    $newToken = $rotated;
                    $notice = t('cleanext.sensor.rotated', ['code' => $rotated['code']]);
                }
            } else {
                $active = $action === 'sensor_activate';
                $code = CleanExtensions::setSensorActive($db, (int)($_POST['id'] ?? 0), $active);
                if ($code === null) {
                    $errors[] = t('cleanext.error.generic');
                } else {
                    $notice = t($active ? 'cleanext.sensor.activated' : 'cleanext.sensor.deactivated',
                        ['code' => $code]);
                }
            }
        } elseif ($action === 'micro_point' || $action === 'micro_result') {
            Auth::requireWrite('quality');
            if ($action === 'micro_point') {
                $code = trim((string)($_POST['code'] ?? ''));
                $location = trim((string)($_POST['location'] ?? ''));
                $limitRaw = trim((string)($_POST['limit_cfu'] ?? ''));
                $frequencyRaw = trim((string)($_POST['frequency_days'] ?? ''));
                if ($code === '' || $location === '' || mb_strlen($code) > 40
                    || mb_strlen($location) > 150) {
                    $errors[] = t('cleanext.micro.error.code_location');
                } elseif (!is_numeric($limitRaw) || (int)$limitRaw < 0
                    || !is_numeric($frequencyRaw) || (int)$frequencyRaw < 1
                    || (int)$frequencyRaw > 365) {
                    $errors[] = t('cleanext.micro.error.cfu');
                } else {
                    $saved = CleanExtensions::createSamplingPoint($db,
                        (int)($_POST['cleanroom_id'] ?? 0), $code, $location,
                        (string)($_POST['method'] ?? ''), (int)$limitRaw, (int)$frequencyRaw);
                    if (!$saved) {
                        $errors[] = t('cleanext.sensor.error.room');
                    } else {
                        $notice = t('cleanext.micro.point.saved', ['code' => $code]);
                    }
                }
            } else {
                $cfuRaw = trim((string)($_POST['cfu'] ?? ''));
                $sampledRaw = trim((string)($_POST['sampled_at'] ?? ''));
                $sampledAt = null;
                if ($sampledRaw !== '') {
                    try {
                        $dt = new DateTimeImmutable($sampledRaw);
                        if ($dt <= new DateTimeImmutable('+1 day')) {
                            $sampledAt = $dt->format('Y-m-d H:i:s');
                        }
                    } catch (Throwable) {
                        $sampledAt = null;
                    }
                }
                if (!is_numeric($cfuRaw) || (float)$cfuRaw != (int)(float)$cfuRaw || (int)$cfuRaw < 0) {
                    $errors[] = t('cleanext.micro.error.cfu');
                } elseif ($sampledAt === null) {
                    $errors[] = t('cleanext.micro.error.sampled_at');
                } else {
                    $result = CleanExtensions::createMicroResult($db,
                        (int)($_POST['point_id'] ?? 0), (int)$cfuRaw, $sampledAt,
                        mb_substr(trim((string)($_POST['sampler'] ?? '')), 0, 100)
                            ?: ($_SESSION['user']['display_name'] ?? ''),
                        mb_substr(trim((string)($_POST['organism'] ?? '')), 0, 150),
                        mb_substr(trim((string)($_POST['note'] ?? '')), 0, 300));
                    if ($result === null) {
                        $errors[] = t('cleanext.micro.error.point');
                    } else {
                        $notice = t('cleanext.micro.result.saved',
                            ['result' => t('cleanext.micro.result.' . $result)]);
                        if ($result === 'action') {
                            $errors[] = t('cleanroom.reading.action_warning');
                        }
                    }
                }
            }
        } else {
            $errors[] = t('cleanext.error.generic');
        }
    } catch (PDOException $e) {
        $duplicate = ($e->errorInfo[1] ?? null) === 1062;
        $errors[] = $duplicate
            ? t(str_starts_with($action, 'micro')
                ? 'cleanext.micro.error.duplicate' : 'cleanext.sensor.error.duplicate')
            : t('cleanext.error.generic');
    }
}

/** SVG vonaldiagram határvonalakkal; $zones SPC-zónákhoz (átlag + szigma). */
function ce_chart(array $values, array $lines, string $ariaLabel, int $decimals,
    Format $fmt, array $flagged = [], ?array $zones = null): string
{
    $width = 760;
    $height = 260;
    $padL = 72;
    $padR = 18;
    $padT = 16;
    $padB = 30;
    $plotW = $width - $padL - $padR;
    $plotH = $height - $padT - $padB;
    $all = $values;
    foreach ($lines as $line) {
        $all[] = (float)$line['value'];
    }
    if ($zones !== null) {
        $all[] = $zones['mean'] - 3 * $zones['sigma'];
        $all[] = $zones['mean'] + 3 * $zones['sigma'];
    }
    $min = min($all);
    $max = max($all);
    if ($max - $min < 1e-9) {
        $min -= 1;
        $max += 1;
    }
    $span = $max - $min;
    $min -= $span * 0.06;
    $max += $span * 0.06;
    $y = fn(float $v): float => $padT + ($max - $v) / ($max - $min) * $plotH;
    $n = count($values);
    $x = fn(int $i): float => $n <= 1
        ? $padL + $plotW / 2
        : $padL + $i / ($n - 1) * $plotW;
    $num = fn(float $v): string => number_format($v, 2, '.', '');

    $svg = '<svg viewBox="0 0 ' . $width . ' ' . $height . '" width="100%" role="img"'
        . ' aria-label="' . e($ariaLabel) . '" style="display:block">';
    // Tengely és min/max felirat
    $svg .= '<line x1="' . $padL . '" y1="' . $padT . '" x2="' . $padL . '" y2="'
        . ($height - $padB) . '" style="stroke:var(--border)"/>';
    $svg .= '<line x1="' . $padL . '" y1="' . ($height - $padB) . '" x2="'
        . ($width - $padR) . '" y2="' . ($height - $padB) . '" style="stroke:var(--border)"/>';
    foreach ([$max, $min] as $tick) {
        $svg .= '<text x="' . ($padL - 6) . '" y="' . $num($y($tick) + 4)
            . '" text-anchor="end" font-size="11" style="fill:var(--muted)">'
            . e($fmt->number($tick, $decimals)) . '</text>';
    }
    // SPC-zónák: ±3σ, ±2σ, ±1σ sávok egymásra rakva
    if ($zones !== null && $zones['sigma'] > 0) {
        foreach ([3, 2, 1] as $k) {
            $top = $y($zones['mean'] + $k * $zones['sigma']);
            $bottom = $y($zones['mean'] - $k * $zones['sigma']);
            $svg .= '<rect x="' . $padL . '" y="' . $num($top) . '" width="' . $plotW
                . '" height="' . $num(max(0.0, $bottom - $top))
                . '" style="fill:var(--blue);opacity:.05"/>';
        }
    }
    foreach ($lines as $line) {
        $ly = $y((float)$line['value']);
        $dash = !empty($line['dash']) ? ' stroke-dasharray="6 4"' : '';
        $svg .= '<line x1="' . $padL . '" y1="' . $num($ly) . '" x2="' . ($width - $padR)
            . '" y2="' . $num($ly) . '" style="stroke:' . $line['color'] . '"' . $dash . '/>';
        $svg .= '<text x="' . ($width - $padR - 2) . '" y="' . $num($ly - 4)
            . '" text-anchor="end" font-size="11" style="fill:' . $line['color'] . '">'
            . e($line['label'] . ' ' . $fmt->number((float)$line['value'], $decimals)) . '</text>';
    }
    if ($n >= 2) {
        $points = [];
        foreach ($values as $i => $value) {
            $points[] = $num($x($i)) . ',' . $num($y((float)$value));
        }
        $svg .= '<polyline fill="none" stroke-width="2" style="stroke:var(--blue)" points="'
            . implode(' ', $points) . '"/>';
    }
    foreach ($values as $i => $value) {
        $isFlagged = in_array($i, $flagged, true);
        $svg .= '<circle cx="' . $num($x($i)) . '" cy="' . $num($y((float)$value))
            . '" r="' . ($isFlagged ? '4.5' : '3') . '" style="fill:'
            . ($isFlagged ? 'var(--red)' : 'var(--blue)') . '"><title>'
            . e(($i + 1) . '. ' . $fmt->number((float)$value, $decimals)) . '</title></circle>';
    }
    $svg .= '<text x="' . $padL . '" y="' . ($height - 8)
        . '" font-size="11" style="fill:var(--muted)">1</text>';
    if ($n > 1) {
        $svg .= '<text x="' . ($width - $padR) . '" y="' . ($height - 8)
            . '" text-anchor="end" font-size="11" style="fill:var(--muted)">' . $n . '</text>';
    }
    return $svg . '</svg>';
}

/** Mini CFU-trend egy mintavételi ponthoz, határvonallal. */
function ce_mini_chart(array $values, int $limitCfu, string $ariaLabel): string
{
    $width = 150;
    $height = 46;
    $pad = 5;
    $all = array_merge($values, [$limitCfu]);
    $max = max($all);
    $max = $max > 0 ? $max * 1.15 : 1;
    $n = count($values);
    $x = fn(int $i): float => $n <= 1 ? $width / 2 : $pad + $i / ($n - 1) * ($width - 2 * $pad);
    $y = fn(float $v): float => $height - $pad - $v / $max * ($height - 2 * $pad);
    $num = fn(float $v): string => number_format($v, 2, '.', '');
    $svg = '<svg viewBox="0 0 ' . $width . ' ' . $height . '" width="' . $width
        . '" height="' . $height . '" role="img" aria-label="' . e($ariaLabel)
        . '" style="display:block">';
    $svg .= '<line x1="' . $pad . '" y1="' . $num($y((float)$limitCfu)) . '" x2="'
        . ($width - $pad) . '" y2="' . $num($y((float)$limitCfu))
        . '" stroke-dasharray="4 3" style="stroke:var(--red)"/>';
    if ($n >= 2) {
        $points = [];
        foreach ($values as $i => $value) {
            $points[] = $num($x($i)) . ',' . $num($y((float)$value));
        }
        $svg .= '<polyline fill="none" stroke-width="1.6" style="stroke:var(--blue)" points="'
            . implode(' ', $points) . '"/>';
    }
    foreach ($values as $i => $value) {
        $svg .= '<circle cx="' . $num($x($i)) . '" cy="' . $num($y((float)$value))
            . '" r="2.2" style="fill:' . ((int)$value > $limitCfu ? 'var(--red)' : 'var(--blue)')
            . '"><title>' . e((string)(int)$value) . '</title></circle>';
    }
    return $svg . '</svg>';
}

function ce_result_badge(string $result): string
{
    $class = $result === 'action' ? 'st-maintenance' : ($result === 'alert' ? 'st-setup' : 'st-done');
    return '<span class="badge ' . $class . '">' . t('cleanroom.result.' . $result) . '</span>';
}

function ce_micro_badge(string $result): string
{
    $class = $result === 'action' ? 'st-maintenance' : ($result === 'alert' ? 'st-setup' : 'st-done');
    return '<span class="badge ' . $class . '">' . t('cleanext.micro.result.' . $result) . '</span>';
}

function ce_char_label(string $characteristic): string
{
    return in_array($characteristic, ['wall_thickness', 'outer_diameter', 'weight'], true)
        ? t('quality.char.' . $characteristic)
        : $characteristic;
}

$rooms = Industry::cleanrooms($db);
$sensors = CleanExtensions::sensors($db);
$points = CleanExtensions::samplingPoints($db);
$microResults = CleanExtensions::microResults($db);
$microTrends = CleanExtensions::microTrends($db);

// Trend-választás (GET)
$roomIds = array_map(fn(array $r): int => (int)$r['id'], $rooms);
$trendRoomId = (int)($_GET['room_id'] ?? 0);
if (!in_array($trendRoomId, $roomIds, true)) {
    $trendRoomId = $roomIds[0] ?? 0;
}
$metric = in_array($_GET['metric'] ?? '', CleanExtensions::TREND_METRICS, true)
    ? (string)$_GET['metric'] : 'particles_05';
$trendRoom = null;
foreach ($rooms as $room) {
    if ((int)$room['id'] === $trendRoomId) {
        $trendRoom = $room;
    }
}
$trend = $trendRoomId > 0 ? CleanExtensions::trendReadings($db, $trendRoomId) : [];
$metricDecimals = $metric === 'particles_05' ? 0 : 1;
$metricUnit = match ($metric) {
    'particles_05' => ' ' . t('cleanroom.unit.particles'),
    'temperature' => ' °C',
    'humidity' => '%',
    default => ' Pa',
};
$trendLines = [];
if ($trendRoom !== null) {
    $trendLines = match ($metric) {
        'particles_05' => [
            ['value' => (float)(Industry::ISO_PARTICLE_LIMITS[(int)$trendRoom['iso_class']] ?? 0),
             'label' => t('cleanext.trend.limit'), 'color' => 'var(--red)', 'dash' => true],
            ['value' => (float)(Industry::ISO_PARTICLE_LIMITS[(int)$trendRoom['iso_class']] ?? 0) / 2,
             'label' => t('cleanext.trend.alert_limit'), 'color' => 'var(--amber)', 'dash' => true],
        ],
        'temperature' => [
            ['value' => (float)$trendRoom['temp_max'], 'label' => t('cleanext.trend.max_limit'),
             'color' => 'var(--red)', 'dash' => true],
            ['value' => (float)$trendRoom['temp_min'], 'label' => t('cleanext.trend.min_limit'),
             'color' => 'var(--red)', 'dash' => true],
        ],
        'humidity' => [
            ['value' => (float)$trendRoom['humidity_max'], 'label' => t('cleanext.trend.max_limit'),
             'color' => 'var(--red)', 'dash' => true],
            ['value' => (float)$trendRoom['humidity_min'], 'label' => t('cleanext.trend.min_limit'),
             'color' => 'var(--red)', 'dash' => true],
        ],
        default => [
            ['value' => (float)$trendRoom['pressure_min'], 'label' => t('cleanext.trend.min_limit'),
             'color' => 'var(--red)', 'dash' => true],
        ],
    };
}

// SPC-választás (GET: spc_product + spc_char)
$spcOptions = CleanExtensions::spcOptions($db);
$spcProducts = [];
$spcChars = [];
foreach ($spcOptions as $option) {
    $spcProducts[(int)$option['product_id']] = $option;
    $spcChars[(string)$option['characteristic']] = true;
}
$spcProductId = isset($_GET['spc_product']) ? (int)$_GET['spc_product'] : 0;
$spcChar = isset($_GET['spc_char']) ? (string)$_GET['spc_char'] : '';
if ($spcProductId <= 0 || $spcChar === '') {
    $first = $spcOptions[0] ?? null;
    $spcProductId = $first ? (int)$first['product_id'] : 0;
    $spcChar = $first ? (string)$first['characteristic'] : '';
}
$spcRows = ($canQualityRead && $spcProductId > 0 && $spcChar !== '')
    ? CleanExtensions::spcMeasurements($db, $spcProductId, $spcChar) : [];
$spcValues = array_map(fn(array $r): float => (float)$r['measured'], $spcRows);
$spcNominal = $spcRows ? (float)$spcRows[count($spcRows) - 1]['nominal'] : null;
$spcTolerance = $spcRows ? (float)$spcRows[count($spcRows) - 1]['tolerance'] : null;
$specPairs = [];
foreach ($spcRows as $row) {
    $specPairs[(string)$row['nominal'] . '|' . (string)$row['tolerance']] = true;
}
$spcStats = CleanExtensions::spcStats($spcValues, $spcNominal, $spcTolerance, count($specPairs) > 1);
$spcHits = CleanExtensions::westernElectric(
    $spcValues, (float)($spcStats['mean'] ?? 0), $spcStats['sigma_within']);
$spcFlagged = array_values(array_map(
    fn(array $hit): int => $hit['index'],
    array_filter($spcHits, fn(array $hit): bool => $hit['rule'] === 1)));
$spcProductName = $spcProducts[$spcProductId]['product_name'] ?? '';

$activeSensors = count(array_filter($sensors, fn(array $s): bool => (int)$s['active'] === 1));
$microDueCount = count(array_filter($points,
    fn(array $p): bool => in_array($p['due_status'], ['never', 'overdue', 'due_soon'], true)));
$microAlertCount = count(array_filter($points,
    fn(array $p): bool => in_array($p['last_result'] ?? '', ['alert', 'action'], true)));
$trendAlertCount = count(array_filter($trend,
    fn(array $r): bool => $r['result'] !== 'ok'));

View::header('cleanext.title', 'cleanroom');
?>
<?php if ($notice): ?><p class="notice success" data-toast="<?= e($notice) ?>"><?= e($notice) ?></p><?php endif; ?>
<?php foreach ($errors as $error): ?><p class="notice error"><?= e($error) ?></p><?php endforeach; ?>
<?php if ($newToken !== null): ?>
<section class="card">
  <h2><?= t('cleanext.sensor.token_label') ?> · <?= e($newToken['code']) ?></h2>
  <p class="muted"><?= t('cleanext.sensor.token_once') ?></p>
  <div class="toolbar">
    <input id="new-token" type="text" readonly autocomplete="off" spellcheck="false"
           value="<?= e($newToken['token']) ?>" aria-label="<?= t('cleanext.sensor.token_label') ?>">
  </div>
</section>
<?php endif; ?>
<p class="muted"><?= t('cleanext.intro') ?></p>
<p class="toolbar">
  <a class="btn ghost" href="/cleanroom.php"><?= t('cleanext.link.cleanroom') ?></a>
  <?php if ($canQualityRead): ?><a class="btn ghost" href="/quality.php"><?= t('cleanext.link.quality') ?></a><?php endif; ?>
</p>

<section class="kpi-grid">
  <article class="card kpi"><span class="kpi-label"><?= t('cleanext.kpi.sensors_active') ?></span>
    <span class="kpi-value"><?= $fmt->number($activeSensors) ?> / <?= $fmt->number(count($sensors)) ?></span></article>
  <article class="card kpi"><span class="kpi-label"><?= t('cleanext.kpi.micro_due') ?></span>
    <span class="kpi-value"><?= $fmt->number($microDueCount) ?></span></article>
  <article class="card kpi"><span class="kpi-label"><?= t('cleanext.kpi.micro_alerts') ?></span>
    <span class="kpi-value"><?= $fmt->number($microAlertCount) ?></span></article>
  <article class="card kpi"><span class="kpi-label"><?= t('cleanext.kpi.trend_alerts') ?></span>
    <span class="kpi-value"><?= $fmt->number($trendAlertCount) ?></span></article>
</section>

<section class="card table-card">
  <h2><?= t('cleanext.sensor.title') ?></h2>
  <p class="muted"><?= t('cleanext.sensor.help') ?></p>
  <?php if (!$sensors): ?><p class="muted"><?= t('cleanext.sensor.empty') ?></p><?php endif; ?>
  <?php if ($sensors): ?>
  <table>
    <thead><tr><th><?= t('cleanroom.col.code') ?></th><th><?= t('cleanroom.col.name') ?></th>
    <th><?= t('cleanroom.col.room') ?></th><th><?= t('cleanroom.col.status') ?></th>
    <th><?= t('cleanext.sensor.last_seen') ?></th>
    <?php if ($isAdmin): ?><th><?= t('cleanroom.col.actions') ?></th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($sensors as $sensor): ?>
    <tr<?= (int)$sensor['active'] ? '' : ' class="inactive"' ?>>
      <td><strong><?= e($sensor['code']) ?></strong></td>
      <td><?= e($sensor['name']) ?></td>
      <td><?= e($sensor['room_code']) ?> · <?= e($sensor['room_name']) ?></td>
      <td><span class="badge <?= (int)$sensor['active'] ? 'st-done' : 'st-inactive' ?>">
        <?= t((int)$sensor['active'] ? 'cleanext.sensor.active' : 'cleanext.sensor.inactive') ?></span></td>
      <td><?= $sensor['last_seen_at'] ? $fmt->dateTime($sensor['last_seen_at'])
          : t('cleanext.sensor.never_seen') ?></td>
      <?php if ($isAdmin): ?><td>
        <form method="post" class="inline-form" novalidate><?= csrf_field() ?>
          <input type="hidden" name="id" value="<?= (int)$sensor['id'] ?>">
          <button class="btn ghost" type="submit" name="action" value="sensor_rotate">
            <?= t('cleanext.sensor.rotate') ?></button>
          <button class="btn ghost" type="submit" name="action"
                  value="<?= (int)$sensor['active'] ? 'sensor_deactivate' : 'sensor_activate' ?>">
            <?= t((int)$sensor['active'] ? 'cleanext.sensor.deactivate' : 'cleanext.sensor.activate') ?></button>
        </form>
      </td><?php endif; ?>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
  <?php if ($isAdmin): ?>
  <details><summary><?= t('cleanext.sensor.new') ?></summary>
    <form method="post" class="form-grid" novalidate><?= csrf_field() ?>
      <input type="hidden" name="action" value="sensor_create">
      <label><?= t('cleanroom.col.room') ?><select name="cleanroom_id">
        <?php foreach ($rooms as $room): ?>
        <option value="<?= (int)$room['id'] ?>"><?= e($room['code']) ?> · <?= e($room['name']) ?></option>
        <?php endforeach; ?>
      </select></label>
      <label><?= t('cleanroom.col.code') ?><input type="text" name="code" maxlength="40" required></label>
      <label><?= t('cleanroom.col.name') ?><input type="text" name="name" maxlength="120" required></label>
      <div class="form-actions"><button class="btn primary" type="submit"><?= t('common.action.save') ?></button></div>
    </form>
  </details>
  <?php endif; ?>
</section>

<section class="card">
  <h2><?= t('cleanext.trend.title') ?></h2>
  <p class="muted"><?= t('cleanext.trend.help') ?></p>
  <form method="get" class="toolbar" action="/cleanroom-extensions.php">
    <input type="hidden" name="spc_product" value="<?= $spcProductId ?>">
    <input type="hidden" name="spc_char" value="<?= e($spcChar) ?>">
    <label><?= t('cleanext.trend.room') ?>
      <select name="room_id">
        <?php foreach ($rooms as $room): ?>
        <option value="<?= (int)$room['id'] ?>"<?= (int)$room['id'] === $trendRoomId ? ' selected' : '' ?>>
          <?= e($room['code']) ?> · ISO <?= (int)$room['iso_class'] ?></option>
        <?php endforeach; ?>
      </select></label>
    <label><?= t('cleanext.trend.metric') ?>
      <select name="metric">
        <?php foreach (CleanExtensions::TREND_METRICS as $m): ?>
        <option value="<?= e($m) ?>"<?= $m === $metric ? ' selected' : '' ?>>
          <?= t('cleanext.trend.metric.' . $m) ?></option>
        <?php endforeach; ?>
      </select></label>
    <button class="btn primary" type="submit"><?= t('cleanext.trend.show') ?></button>
  </form>
  <?php if (!$trend): ?>
  <p class="muted"><?= t('cleanext.trend.empty') ?></p>
  <?php else: ?>
  <?php if (count($trend) < 5): ?>
  <p class="notice error"><?= t('cleanext.trend.few', ['count' => count($trend)]) ?></p>
  <?php endif; ?>
  <?= ce_chart(
      array_map(fn(array $r): float => (float)$r[$metric], $trend),
      $trendLines,
      t('cleanext.trend.metric.' . $metric) . $metricUnit,
      $metricDecimals,
      $fmt,
      array_values(array_keys(array_filter($trend,
          fn(array $r): bool => $r['result'] === 'action')))) ?>
  <p class="muted">
    <?= $fmt->dateTime($trend[0]['measured_at']) ?> – <?= $fmt->dateTime($trend[count($trend) - 1]['measured_at']) ?>
    · <?= t('cleanext.trend.metric.' . $metric) ?><?= e($metricUnit) ?>
  </p>
  <?php endif; ?>
</section>

<section class="card table-card">
  <h2><?= t('cleanext.trend.latest.title') ?></h2>
  <table>
    <thead><tr><th><?= t('cleanroom.col.room') ?></th>
    <th class="num"><?= t('cleanroom.col.particles') ?></th>
    <th class="num"><?= t('cleanroom.col.temperature') ?></th>
    <th class="num"><?= t('cleanroom.col.humidity') ?></th>
    <th class="num"><?= t('cleanroom.col.pressure') ?></th>
    <th><?= t('cleanroom.col.result') ?></th><th><?= t('cleanroom.col.measured_at') ?></th></tr></thead>
    <tbody>
    <?php foreach ($rooms as $room): ?>
    <tr><td><?= e($room['code']) ?> · <?= e($room['name']) ?> (ISO <?= (int)$room['iso_class'] ?>)</td>
    <td class="num"><?= $room['last_particles'] === null ? '—' : $fmt->number((int)$room['last_particles']) ?></td>
    <td class="num"><?= $room['last_temp'] === null ? '—' : $fmt->number((float)$room['last_temp'], 1) ?> °C</td>
    <td class="num"><?= $room['last_humidity'] === null ? '—' : $fmt->number((float)$room['last_humidity'], 1) ?>%</td>
    <td class="num"><?= $room['last_pressure'] === null ? '—' : $fmt->number((float)$room['last_pressure'], 1) ?> Pa</td>
    <td><?= $room['last_result'] ? ce_result_badge((string)$room['last_result']) : '—' ?></td>
    <td><?= $fmt->dateTime($room['last_at']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>

<section class="card table-card">
  <h2><?= t('cleanext.micro.title') ?></h2>
  <p class="muted"><?= t('cleanext.micro.help') ?></p>
  <?php if (!$points): ?><p class="muted"><?= t('cleanext.micro.empty_points') ?></p><?php endif; ?>
  <?php if ($points): ?>
  <table>
    <thead><tr><th><?= t('cleanroom.col.code') ?></th><th><?= t('cleanroom.col.room') ?></th>
    <th><?= t('cleanext.col.location') ?></th><th><?= t('cleanroom.col.method') ?></th>
    <th class="num"><?= t('cleanext.col.limit') ?></th><th><?= t('cleanext.col.frequency') ?></th>
    <th class="num"><?= t('cleanext.col.last_cfu') ?></th><th><?= t('cleanroom.col.result') ?></th>
    <th><?= t('cleanext.col.last_sampled') ?></th><th><?= t('cleanext.col.next_due') ?></th>
    <th><?= t('cleanext.col.due') ?></th><th><?= t('cleanext.col.trend') ?></th></tr></thead>
    <tbody>
    <?php foreach ($points as $point):
        $series = $microTrends[(int)$point['id']] ?? [];
        $dueClass = match ($point['due_status']) {
            'overdue', 'never' => 'st-maintenance',
            'due_soon' => 'st-setup',
            default => 'st-done',
        }; ?>
    <tr>
      <td><strong><?= e($point['code']) ?></strong></td>
      <td><?= e($point['room_code']) ?></td>
      <td><?= e($point['location']) ?></td>
      <td><?= t('cleanext.micro.method.' . $point['method']) ?></td>
      <td class="num"><?= $fmt->number((int)$point['limit_cfu']) ?></td>
      <td><?= t('cleanext.micro.frequency_days', ['count' => (int)$point['frequency_days']]) ?></td>
      <td class="num"><?= $point['last_cfu'] === null ? '—' : $fmt->number((int)$point['last_cfu']) ?></td>
      <td><?= $point['last_result'] ? ce_micro_badge((string)$point['last_result']) : '—' ?></td>
      <td><?= $fmt->dateTime($point['last_sampled_at']) ?></td>
      <td><?= $fmt->date($point['next_due']) ?></td>
      <td><span class="badge <?= $dueClass ?>"><?= t('cleanext.micro.due.' . $point['due_status']) ?></span></td>
      <td><?= $series
          ? ce_mini_chart(array_map(fn(array $s): int => $s['cfu'], $series),
              (int)$point['limit_cfu'], t('cleanext.col.trend') . ' ' . $point['code'])
          : '—' ?></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <h2><?= t('cleanext.micro.results.title') ?></h2>
  <?php if (!$microResults): ?><p class="muted"><?= t('cleanext.micro.empty_results') ?></p><?php endif; ?>
  <?php if ($microResults): ?>
  <table>
    <thead><tr><th><?= t('cleanext.col.sampled_at') ?></th><th><?= t('cleanext.col.point') ?></th>
    <th class="num"><?= t('cleanext.col.cfu') ?></th><th><?= t('cleanroom.col.result') ?></th>
    <th><?= t('cleanext.col.sampler') ?></th><th><?= t('cleanext.col.organism') ?></th>
    <th><?= t('cleanext.col.note') ?></th></tr></thead>
    <tbody>
    <?php foreach ($microResults as $result): ?>
    <tr><td><?= $fmt->dateTime($result['sampled_at']) ?></td>
    <td><?= e($result['point_code']) ?> (<?= e($result['room_code']) ?>)</td>
    <td class="num"><?= $fmt->number((int)$result['cfu']) ?> / <?= $fmt->number((int)$result['limit_cfu']) ?></td>
    <td><?= ce_micro_badge((string)$result['result']) ?></td>
    <td><?= e($result['sampler']) ?></td>
    <td><?= e($result['organism'] ?: '—') ?></td>
    <td><?= e($result['note'] ?: '—') ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <?php if ($canQualityWrite): ?>
  <details><summary><?= t('cleanext.micro.result.new') ?></summary>
    <form method="post" class="form-grid" novalidate><?= csrf_field() ?>
      <input type="hidden" name="action" value="micro_result">
      <label><?= t('cleanext.col.point') ?><select name="point_id">
        <?php foreach ($points as $point): ?>
        <option value="<?= (int)$point['id'] ?>"><?= e($point['code']) ?> · <?= e($point['location']) ?>
          (<?= e($point['room_code']) ?>)</option>
        <?php endforeach; ?>
      </select></label>
      <label><?= t('cleanext.col.cfu') ?>
        <input type="number" name="cfu" min="0" step="1" value="0" required></label>
      <label><?= t('cleanext.col.sampled_at') ?>
        <input type="datetime-local" name="sampled_at" value="<?= date('Y-m-d\TH:i') ?>" required></label>
      <label><?= t('cleanext.col.sampler') ?><input type="text" name="sampler" maxlength="100"></label>
      <label><?= t('cleanext.col.organism') ?><input type="text" name="organism" maxlength="150"></label>
      <label><?= t('cleanext.col.note') ?><input type="text" name="note" maxlength="300"></label>
      <div class="form-actions"><button class="btn primary" type="submit"><?= t('common.action.save') ?></button></div>
    </form>
  </details>
  <details><summary><?= t('cleanext.micro.point.new') ?></summary>
    <form method="post" class="form-grid" novalidate><?= csrf_field() ?>
      <input type="hidden" name="action" value="micro_point">
      <label><?= t('cleanroom.col.room') ?><select name="cleanroom_id">
        <?php foreach ($rooms as $room): ?>
        <option value="<?= (int)$room['id'] ?>"><?= e($room['code']) ?> · <?= e($room['name']) ?></option>
        <?php endforeach; ?>
      </select></label>
      <label><?= t('cleanroom.col.code') ?><input type="text" name="code" maxlength="40" required></label>
      <label><?= t('cleanext.col.location') ?><input type="text" name="location" maxlength="150" required></label>
      <label><?= t('cleanroom.col.method') ?><select name="method">
        <?php foreach (CleanExtensions::MICRO_METHODS as $method): ?>
        <option value="<?= e($method) ?>"><?= t('cleanext.micro.method.' . $method) ?></option>
        <?php endforeach; ?>
      </select></label>
      <label><?= t('cleanext.col.limit') ?>
        <input type="number" name="limit_cfu" min="0" step="1" value="25" required></label>
      <label><?= t('cleanext.col.frequency') ?>
        <input type="number" name="frequency_days" min="1" max="365" step="1" value="7" required></label>
      <div class="form-actions"><button class="btn primary" type="submit"><?= t('common.action.save') ?></button></div>
    </form>
  </details>
  <?php endif; ?>
</section>

<?php if ($canQualityRead): ?>
<section class="card">
  <h2><?= t('cleanext.spc.title') ?></h2>
  <p class="muted"><?= t('cleanext.spc.help') ?>
    <a href="/oee.php#cpk"><?= t('common.nav.oee') ?></a></p>
  <form method="get" class="toolbar" action="/cleanroom-extensions.php">
    <input type="hidden" name="room_id" value="<?= $trendRoomId ?>">
    <input type="hidden" name="metric" value="<?= e($metric) ?>">
    <label><?= t('cleanext.spc.product') ?>
      <select name="spc_product">
        <?php foreach ($spcProducts as $productId => $product): ?>
        <option value="<?= $productId ?>"<?= $productId === $spcProductId ? ' selected' : '' ?>>
          <?= e($product['product_code']) ?> · <?= e($product['product_name']) ?></option>
        <?php endforeach; ?>
      </select></label>
    <label><?= t('cleanext.spc.characteristic') ?>
      <select name="spc_char">
        <?php foreach (array_keys($spcChars) as $char): ?>
        <option value="<?= e($char) ?>"<?= $char === $spcChar ? ' selected' : '' ?>>
          <?= e(ce_char_label($char)) ?></option>
        <?php endforeach; ?>
      </select></label>
    <button class="btn primary" type="submit"><?= t('cleanext.spc.show') ?></button>
  </form>

  <?php if (!$spcRows): ?>
  <p class="muted"><?= t('cleanext.spc.empty') ?></p>
  <?php elseif (count($spcRows) < 2): ?>
  <p class="notice error"><?= t('cleanext.spc.too_few', ['count' => count($spcRows)]) ?></p>
  <?php else: ?>
  <?php if (count($spcRows) < 20): ?>
  <p class="notice error"><?= t('cleanext.spc.few', ['count' => count($spcRows)]) ?></p>
  <?php endif; ?>
  <p class="muted">
    <?= t('cleanext.spc.spec', [
        'nominal' => $fmt->number((float)$spcNominal, 3),
        'tolerance' => $fmt->number((float)$spcTolerance, 3),
    ]) ?>
    <?php if ($spcStats['spec_varies']): ?><br><?= t('cleanext.spc.spec_varies') ?><?php endif; ?>
  </p>
  <?php
    $sigma = $spcStats['sigma_within'];
    $mean = (float)$spcStats['mean'];
    $spcLines = [
        ['value' => (float)$spcStats['ucl'], 'label' => 'UCL', 'color' => 'var(--red)', 'dash' => true],
        ['value' => (float)$spcStats['lcl'], 'label' => 'LCL', 'color' => 'var(--red)', 'dash' => true],
        ['value' => $mean, 'label' => 'CL', 'color' => 'var(--green)', 'dash' => false],
    ];
    if ($sigma !== null && $sigma > 0) {
        foreach ([2, 1] as $k) {
            $spcLines[] = ['value' => $mean + $k * $sigma, 'label' => '+' . $k . 'σ',
                           'color' => 'var(--muted)', 'dash' => true];
            $spcLines[] = ['value' => $mean - $k * $sigma, 'label' => '−' . $k . 'σ',
                           'color' => 'var(--muted)', 'dash' => true];
        }
    }
    if ($spcStats['usl'] !== null) {
        $spcLines[] = ['value' => (float)$spcStats['usl'], 'label' => 'USL',
                       'color' => 'var(--amber)', 'dash' => true];
        $spcLines[] = ['value' => (float)$spcStats['lsl'], 'label' => 'LSL',
                       'color' => 'var(--amber)', 'dash' => true];
    }
    echo ce_chart($spcValues, $spcLines,
        t('cleanext.spc.chart_label', ['product' => $spcProductName,
                                       'characteristic' => ce_char_label($spcChar)]),
        3, $fmt, $spcFlagged,
        $sigma !== null && $sigma > 0 ? ['mean' => $mean, 'sigma' => $sigma] : null);
  ?>
  <div class="grid-2">
    <article>
      <table>
        <tbody>
        <?php foreach ([
            ['cleanext.spc.stat.n', $spcStats['n'], 0],
            ['cleanext.spc.stat.mean', $spcStats['mean'], 3],
            ['cleanext.spc.stat.mr_bar', $spcStats['mr_bar'], 4],
            ['cleanext.spc.stat.sigma_within', $spcStats['sigma_within'], 4],
            ['cleanext.spc.stat.sigma_overall', $spcStats['sigma_overall'], 4],
            ['cleanext.spc.stat.ucl', $spcStats['ucl'], 3],
            ['cleanext.spc.stat.lcl', $spcStats['lcl'], 3],
            ['cleanext.spc.stat.usl', $spcStats['usl'], 3],
            ['cleanext.spc.stat.lsl', $spcStats['lsl'], 3],
            ['cleanext.spc.stat.min', $spcStats['min'], 3],
            ['cleanext.spc.stat.max', $spcStats['max'], 3],
        ] as [$labelKey, $value, $decimals]): ?>
        <tr><td><?= t($labelKey) ?></td>
            <td class="num"><?= $value === null ? '—' : $fmt->number((float)$value, $decimals) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </article>
    <article>
      <table>
        <tbody>
        <?php foreach ([
            ['cleanext.spc.stat.cp', $spcStats['cp']],
            ['cleanext.spc.stat.cpk', $spcStats['cpk']],
            ['cleanext.spc.stat.pp', $spcStats['pp']],
            ['cleanext.spc.stat.ppk', $spcStats['ppk']],
        ] as [$labelKey, $value]): ?>
        <tr><td><?= t($labelKey) ?></td>
            <td class="num"><strong><?= $value === null ? '—' : $fmt->number((float)$value, 2) ?></strong></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <p class="muted"><?= t('cleanext.spc.capability_note') ?></p>
      <h2><?= t('cleanext.spc.rules.title') ?></h2>
      <?php if (!$spcHits): ?>
      <p class="muted"><?= t('cleanext.spc.rules.none') ?></p>
      <?php else: ?>
      <ul>
        <?php foreach ($spcHits as $hit): ?>
        <li><?= t('cleanext.spc.rule.hit', [
            'rule' => t('cleanext.spc.rule.' . $hit['rule']),
            'point' => $hit['index'] + 1,
            'side' => t('cleanext.spc.side.' . $hit['side']),
        ]) ?></li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </article>
  </div>
  <?php endif; ?>
</section>
<?php endif; ?>
<?php View::footer(); ?>
