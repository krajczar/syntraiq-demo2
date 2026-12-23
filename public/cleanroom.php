<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
requireLogin();
Auth::requirePage('cleanroom');

$errors = [];
$notice = null;
$num = fn(string $key): float => (float)str_replace(',', '.', (string)($_POST[$key] ?? '0'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    Auth::requireWrite('cleanroom');
    $action = (string)($_POST['action'] ?? '');
    try {
        if ($action === 'room') {
            $code = trim((string)($_POST['code'] ?? ''));
            $name = trim((string)($_POST['name'] ?? ''));
            if ($code === '' || $name === '') {
                $errors[] = t('cleanroom.error.code_name');
            } else {
                Industry::createCleanroom($db, $code, $name,
                    max(5, min(9, (int)($_POST['iso_class'] ?? 7))),
                    $num('temp_min'), $num('temp_max'), $num('humidity_min'),
                    $num('humidity_max'), $num('pressure_min'));
                $notice = t('cleanroom.saved', ['code' => $code]);
            }
        } elseif ($action === 'reading') {
            $result = Industry::createReading($db, (int)($_POST['cleanroom_id'] ?? 0),
                max(0, (int)($_POST['particles_05'] ?? 0)), $num('temperature'),
                $num('humidity'), $num('pressure_diff'),
                $_SESSION['user']['display_name'] ?? '');
            $notice = $result === null
                ? null
                : t('cleanroom.reading.saved', ['result' => t('cleanroom.result.' . $result)]);
            if ($result === 'action') {
                $errors[] = t('cleanroom.reading.action_warning');
            }
        } elseif ($action === 'entry') {
            $person = trim((string)($_POST['person'] ?? ''));
            if ($person === '') {
                $errors[] = t('cleanroom.error.person');
            } elseif (empty($_POST['gowning_ok'])) {
                // Öltözködési rend nélkül nincs belépés (ISO 14644 gyakorlat).
                $errors[] = t('cleanroom.entry.gowning_required');
            } else {
                Industry::createEntry($db, (int)($_POST['cleanroom_id'] ?? 0), $person,
                    trim((string)($_POST['purpose'] ?? '')), true);
                $notice = t('cleanroom.entry.saved', ['person' => $person]);
            }
        } elseif ($action === 'exit') {
            Industry::closeEntry($db, (int)($_POST['id'] ?? 0));
            $notice = t('cleanroom.entry.exited');
        }
    } catch (PDOException) {
        $errors[] = t('cleanroom.error.duplicate');
    }
}

$rooms = Industry::cleanrooms($db);
$readings = Industry::readings($db);
$entries = Industry::entries($db);
$inside = count(array_filter($entries, fn($e) => empty($e['exited_at'])));
$alerts = count(array_filter($readings, fn($r) => $r['result'] !== 'ok'));
$canWrite = Auth::canWrite('cleanroom');

View::header('cleanroom.title', 'cleanroom');
?>
<?php if ($notice): ?><p class="notice success" data-toast="<?= e($notice) ?>"><?= e($notice) ?></p><?php endif; ?>
<?php foreach ($errors as $error): ?><p class="notice error"><?= e($error) ?></p><?php endforeach; ?>
<p class="muted"><?= t('cleanroom.intro') ?></p>

<section class="kpi-grid">
  <article class="card kpi"><span class="kpi-label"><?= t('cleanroom.kpi.rooms') ?></span>
    <span class="kpi-value"><?= $fmt->number(count($rooms)) ?></span></article>
  <article class="card kpi"><span class="kpi-label"><?= t('cleanroom.kpi.inside') ?></span>
    <span class="kpi-value"><?= $fmt->number($inside) ?></span></article>
  <article class="card kpi"><span class="kpi-label"><?= t('cleanroom.kpi.alerts') ?></span>
    <span class="kpi-value"><?= $fmt->number($alerts) ?></span></article>
</section>

<section class="grid-2">
<?php foreach ($rooms as $room):
    $limit = Industry::ISO_PARTICLE_LIMITS[(int)$room['iso_class']] ?? 0;
    $result = $room['last_result'] ?? 'ok'; ?>
  <article class="card">
    <h2><?= e($room['code']) ?> · <?= e($room['name']) ?></h2>
    <p>
      <span class="badge st-in_progress">ISO <?= (int)$room['iso_class'] ?></span>
      <span class="badge <?= $result === 'action' ? 'st-maintenance'
          : ($result === 'alert' ? 'st-setup' : 'st-done') ?>"><?= t('cleanroom.result.' . $result) ?></span>
    </p>
    <p class="muted">
      <?= t('cleanroom.col.particles') ?>:
      <strong><?= $room['last_particles'] === null ? '—' : $fmt->number((int)$room['last_particles']) ?></strong>
      / <?= $fmt->number($limit) ?> <?= t('cleanroom.unit.particles') ?><br>
      <?= t('cleanroom.col.temperature') ?>:
      <?= $room['last_temp'] === null ? '—' : $fmt->number((float)$room['last_temp'], 1) ?> °C
      (<?= $fmt->number((float)$room['temp_min'], 0) ?>–<?= $fmt->number((float)$room['temp_max'], 0) ?>)<br>
      <?= t('cleanroom.col.humidity') ?>:
      <?= $room['last_humidity'] === null ? '—' : $fmt->number((float)$room['last_humidity'], 0) ?>%
      (<?= $fmt->number((float)$room['humidity_min'], 0) ?>–<?= $fmt->number((float)$room['humidity_max'], 0) ?>)<br>
      <?= t('cleanroom.col.pressure') ?>:
      <?= $room['last_pressure'] === null ? '—' : $fmt->number((float)$room['last_pressure'], 1) ?> Pa
      (≥ <?= $fmt->number((float)$room['pressure_min'], 1) ?>)<br>
      <?= t('cleanroom.col.measured_at') ?>: <?= $fmt->dateTime($room['last_at']) ?>
    </p>
  </article>
<?php endforeach; ?>
</section>

<section class="card table-card">
  <h2><?= t('cleanroom.readings.title') ?></h2>
  <table>
    <thead><tr><th><?= t('cleanroom.col.measured_at') ?></th><th><?= t('cleanroom.col.room') ?></th>
    <th class="num"><?= t('cleanroom.col.particles') ?></th><th class="num"><?= t('cleanroom.col.temperature') ?></th>
    <th class="num"><?= t('cleanroom.col.humidity') ?></th><th class="num"><?= t('cleanroom.col.pressure') ?></th>
    <th><?= t('cleanroom.col.result') ?></th><th><?= t('cleanroom.col.measured_by') ?></th></tr></thead>
    <tbody>
    <?php foreach ($readings as $reading): ?>
    <tr><td><?= $fmt->dateTime($reading['measured_at']) ?></td>
    <td><?= e($reading['room_code']) ?> (ISO <?= (int)$reading['iso_class'] ?>)</td>
    <td class="num"><?= $fmt->number((int)$reading['particles_05']) ?></td>
    <td class="num"><?= $fmt->number((float)$reading['temperature'], 1) ?> °C</td>
    <td class="num"><?= $fmt->number((float)$reading['humidity'], 0) ?>%</td>
    <td class="num"><?= $fmt->number((float)$reading['pressure_diff'], 1) ?> Pa</td>
    <td><span class="badge <?= $reading['result'] === 'action' ? 'st-maintenance'
        : ($reading['result'] === 'alert' ? 'st-setup' : 'st-done') ?>">
        <?= t('cleanroom.result.' . $reading['result']) ?></span></td>
    <td><?= e($reading['measured_by']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>

<section class="card table-card">
  <h2><?= t('cleanroom.entries.title') ?></h2>
  <table>
    <thead><tr><th><?= t('cleanroom.col.person') ?></th><th><?= t('cleanroom.col.room') ?></th>
    <th><?= t('cleanroom.col.purpose') ?></th><th><?= t('cleanroom.col.gowning') ?></th>
    <th><?= t('cleanroom.col.entered') ?></th><th><?= t('cleanroom.col.exited') ?></th>
    <?php if ($canWrite): ?><th><?= t('cleanroom.col.actions') ?></th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($entries as $entry): ?>
    <tr><td><?= e($entry['person']) ?></td><td><?= e($entry['room_code']) ?></td>
    <td><?= e($entry['purpose']) ?></td>
    <td><?= (int)$entry['gowning_ok'] ? t('cleanroom.gowning.ok') : t('cleanroom.gowning.missing') ?></td>
    <td><?= $fmt->dateTime($entry['entered_at']) ?></td>
    <td><?= $entry['exited_at'] ? $fmt->dateTime($entry['exited_at']) : t('cleanroom.entry.inside') ?></td>
    <?php if ($canWrite): ?><td>
      <?php if (empty($entry['exited_at'])): ?>
      <form method="post" class="inline-form" novalidate><?= csrf_field() ?>
        <input type="hidden" name="action" value="exit">
        <input type="hidden" name="id" value="<?= (int)$entry['id'] ?>">
        <button class="btn ghost" type="submit"><?= t('cleanroom.entry.exit') ?></button>
      </form>
      <?php endif; ?>
    </td><?php endif; ?></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>

<?php if ($canWrite): ?>
<section class="card">
  <h2><?= t('cleanroom.new.title') ?></h2>
  <details open><summary><?= t('cleanroom.reading.new') ?></summary>
    <form method="post" class="form-grid" novalidate><?= csrf_field() ?>
      <input type="hidden" name="action" value="reading">
      <label><?= t('cleanroom.col.room') ?><select name="cleanroom_id">
        <?php foreach ($rooms as $room): ?>
        <option value="<?= (int)$room['id'] ?>"><?= e($room['code']) ?> · ISO <?= (int)$room['iso_class'] ?></option>
        <?php endforeach; ?>
      </select></label>
      <label><?= t('cleanroom.col.particles') ?> (<?= t('cleanroom.unit.particles') ?>)
        <input type="number" name="particles_05" min="0" value="0" required></label>
      <label><?= t('cleanroom.col.temperature') ?> °C
        <input type="number" name="temperature" step="0.1" value="22" required></label>
      <label><?= t('cleanroom.col.humidity') ?> %
        <input type="number" name="humidity" step="0.1" min="0" max="100" value="45" required></label>
      <label><?= t('cleanroom.col.pressure') ?> Pa
        <input type="number" name="pressure_diff" step="0.1" value="10" required></label>
      <div class="form-actions"><button class="btn primary" type="submit"><?= t('common.action.save') ?></button></div>
    </form>
  </details>
  <details><summary><?= t('cleanroom.entry.new') ?></summary>
    <form method="post" class="form-grid" novalidate><?= csrf_field() ?>
      <input type="hidden" name="action" value="entry">
      <label><?= t('cleanroom.col.room') ?><select name="cleanroom_id">
        <?php foreach ($rooms as $room): ?>
        <option value="<?= (int)$room['id'] ?>"><?= e($room['code']) ?> · ISO <?= (int)$room['iso_class'] ?></option>
        <?php endforeach; ?>
      </select></label>
      <label><?= t('cleanroom.col.person') ?><input type="text" name="person" required></label>
      <label><?= t('cleanroom.col.purpose') ?><input type="text" name="purpose"></label>
      <label class="check"><input type="checkbox" name="gowning_ok" value="1"> <?= t('cleanroom.entry.gowning_check') ?></label>
      <div class="form-actions"><button class="btn primary" type="submit"><?= t('common.action.save') ?></button></div>
    </form>
  </details>
  <details><summary><?= t('cleanroom.room.new') ?></summary>
    <form method="post" class="form-grid" novalidate><?= csrf_field() ?>
      <input type="hidden" name="action" value="room">
      <label><?= t('cleanroom.col.code') ?><input type="text" name="code" required></label>
      <label><?= t('cleanroom.col.name') ?><input type="text" name="name" required></label>
      <label><?= t('cleanroom.col.iso_class') ?><select name="iso_class">
        <?php for ($iso = 5; $iso <= 9; $iso++): ?>
        <option value="<?= $iso ?>"<?= $iso === 7 ? ' selected' : '' ?>>ISO <?= $iso ?></option>
        <?php endfor; ?>
      </select></label>
      <label><?= t('cleanroom.field.temp_min') ?><input type="number" name="temp_min" step="0.1" value="20"></label>
      <label><?= t('cleanroom.field.temp_max') ?><input type="number" name="temp_max" step="0.1" value="24"></label>
      <label><?= t('cleanroom.field.humidity_min') ?><input type="number" name="humidity_min" step="0.1" value="30"></label>
      <label><?= t('cleanroom.field.humidity_max') ?><input type="number" name="humidity_max" step="0.1" value="60"></label>
      <label><?= t('cleanroom.field.pressure_min') ?><input type="number" name="pressure_min" step="0.1" value="5"></label>
      <div class="form-actions"><button class="btn primary" type="submit"><?= t('common.action.save') ?></button></div>
    </form>
  </details>
</section>
<?php endif; ?>
<?php View::footer(); ?>
