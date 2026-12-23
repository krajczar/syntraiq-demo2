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
        } elseif ($action === 'clearance') {
            Industry::createLineClearance($db,
                (int)($_POST['cleanroom_id'] ?? 0) ?: null,
                (int)($_POST['machine_id'] ?? 0) ?: null,
                trim((string)($_POST['from_product'] ?? '')),
                trim((string)($_POST['to_product'] ?? '')),
                [
                    'prev_removed' => !empty($_POST['prev_removed']),
                    'docs_updated' => !empty($_POST['docs_updated']),
                    'labels_removed' => !empty($_POST['labels_removed']),
                    'material_cleared' => !empty($_POST['material_cleared']),
                    'cleaning_done' => !empty($_POST['cleaning_done']),
                ],
                trim((string)($_POST['performed_by'] ?? '')) ?: ($_SESSION['user']['display_name'] ?? ''));
            $notice = t('cleanroom.clearance.saved');
        } elseif ($action === 'clearance_approve' || $action === 'clearance_reject') {
            $error = Industry::approveLineClearance($db, (int)($_POST['id'] ?? 0),
                trim((string)($_POST['verified_by'] ?? '')) ?: ($_SESSION['user']['display_name'] ?? ''),
                $action === 'clearance_approve');
            if ($error !== null) {
                $errors[] = t('cleanroom.clearance.error.' . $error);
            } else {
                $notice = t($action === 'clearance_approve'
                    ? 'cleanroom.clearance.approved' : 'cleanroom.clearance.rejected');
            }
        } elseif ($action === 'cleaning') {
            Industry::createCleaningLog($db,
                (int)($_POST['cleanroom_id'] ?? 0) ?: null,
                trim((string)($_POST['method'] ?? '')),
                trim((string)($_POST['agent'] ?? '')),
                trim((string)($_POST['performed_by'] ?? '')) ?: ($_SESSION['user']['display_name'] ?? ''),
                trim((string)($_POST['verified_by'] ?? '')),
                (string)($_POST['next_due_date'] ?? '') ?: null);
            $notice = t('cleanroom.cleaning.saved');
        } elseif ($action === 'validation') {
            $subject = trim((string)($_POST['subject'] ?? ''));
            if ($subject === '') {
                $errors[] = t('cleanroom.error.code_name');
            } else {
                $error = Industry::createValidation($db, $subject,
                    (int)($_POST['cleanroom_id'] ?? 0) ?: null,
                    (int)($_POST['machine_id'] ?? 0) ?: null,
                    in_array($_POST['phase'] ?? '', Industry::VALIDATION_PHASES, true) ? $_POST['phase'] : 'DQ',
                    in_array($_POST['status'] ?? '', ['planned', 'in_progress', 'approved', 'failed'], true)
                        ? $_POST['status'] : 'planned',
                    trim((string)($_POST['protocol_no'] ?? '')),
                    (string)($_POST['requal_due_date'] ?? '') ?: null,
                    trim((string)($_POST['owner'] ?? '')) ?: ($_SESSION['user']['display_name'] ?? ''));
                if ($error !== null) { $errors[] = t('cleanroom.validation.error.' . $error); }
                else { $notice = t('cleanroom.validation.saved'); }
            }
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
$clearances = Industry::lineClearances($db);
$cleaningLogs = Industry::cleaningLogs($db);
$machines = Data::machines($db);
$pendingClearances = count(array_filter($clearances, fn($c) => $c['status'] === 'pending'));
$cleaningDue = count(array_filter($cleaningLogs,
    fn($c) => $c['next_due_date'] && $c['next_due_date'] <= date('Y-m-d', strtotime('+1 day'))));
$validations = Industry::validations($db);
$validationDue = count(array_filter($validations,
    fn($v) => Industry::validationStatus($v) !== 'valid'));
$canWrite = Auth::canWrite('cleanroom');

View::header('cleanroom.title', 'cleanroom');
?>
<?php if ($notice): ?><p class="notice success" data-toast="<?= e($notice) ?>"><?= e($notice) ?></p><?php endif; ?>
<?php foreach ($errors as $error): ?><p class="notice error"><?= e($error) ?></p><?php endforeach; ?>
<p class="muted"><?= t('cleanroom.intro') ?></p>
<p><a class="btn primary" href="/cleanroom-extensions.php"><?= t('cleanext.title') ?></a></p>

<section class="kpi-grid">
  <article class="card kpi"><span class="kpi-label"><?= t('cleanroom.kpi.rooms') ?></span>
    <span class="kpi-value"><?= $fmt->number(count($rooms)) ?></span></article>
  <article class="card kpi"><span class="kpi-label"><?= t('cleanroom.kpi.inside') ?></span>
    <span class="kpi-value"><?= $fmt->number($inside) ?></span></article>
  <article class="card kpi"><span class="kpi-label"><?= t('cleanroom.kpi.alerts') ?></span>
    <span class="kpi-value"><?= $fmt->number($alerts) ?></span></article>
  <article class="card kpi"><span class="kpi-label"><?= t('cleanroom.kpi.clearance_pending') ?></span>
    <span class="kpi-value"><?= $fmt->number($pendingClearances) ?></span></article>
  <article class="card kpi"><span class="kpi-label"><?= t('cleanroom.kpi.cleaning_due') ?></span>
    <span class="kpi-value"><?= $fmt->number($cleaningDue) ?></span></article>
  <article class="card kpi"><span class="kpi-label"><?= t('cleanroom.validation.kpi.due') ?></span>
    <span class="kpi-value"><?= $fmt->number($validationDue) ?></span></article>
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


<section class="card table-card">
  <h2><?= t('cleanroom.clearance.title') ?></h2>
  <p class="muted"><?= t('cleanroom.clearance.help') ?></p>
  <table>
    <thead><tr><th><?= t('cleanroom.col.room') ?></th><th><?= t('cleanroom.col.machine') ?></th>
    <th><?= t('cleanroom.col.from_product') ?></th><th><?= t('cleanroom.col.to_product') ?></th>
    <th><?= t('cleanroom.col.checklist') ?></th><th><?= t('cleanroom.col.performed_by') ?></th>
    <th><?= t('cleanroom.col.verified_by') ?></th><th><?= t('cleanroom.col.status') ?></th>
    <?php if ($canWrite): ?><th><?= t('cleanroom.col.actions') ?></th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($clearances as $lc):
        $checks = [(int)$lc['prev_removed'], (int)$lc['docs_updated'], (int)$lc['labels_removed'],
                   (int)$lc['material_cleared'], (int)$lc['cleaning_done']];
        $done = array_sum($checks); ?>
    <tr><td><?= e($lc['room_code'] ?? '—') ?></td><td><?= e($lc['machine_name'] ?? '—') ?></td>
    <td><?= e($lc['from_product']) ?></td><td><?= e($lc['to_product']) ?></td>
    <td><?= $done ?>/5</td><td><?= e($lc['performed_by']) ?></td>
    <td><?= e($lc['verified_by'] ?: '—') ?></td>
    <td><span class="badge <?= $lc['status'] === 'approved' ? 'st-done'
        : ($lc['status'] === 'rejected' ? 'st-maintenance' : 'st-setup') ?>">
        <?= t('cleanroom.clearance.status.' . $lc['status']) ?></span></td>
    <?php if ($canWrite): ?><td>
      <?php if ($lc['status'] === 'pending'): ?>
      <form method="post" class="inline-form" novalidate><?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int)$lc['id'] ?>">
        <input type="text" name="verified_by" style="width:9rem"
               placeholder="<?= t('cleanroom.col.verified_by') ?>"
               aria-label="<?= t('cleanroom.col.verified_by') ?>">
        <button class="btn ghost" type="submit" name="action" value="clearance_approve"><?= t('cleanroom.clearance.approve') ?></button>
        <button class="btn ghost" type="submit" name="action" value="clearance_reject"><?= t('cleanroom.clearance.reject') ?></button>
      </form>
      <?php endif; ?>
    </td><?php endif; ?></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>

<section class="card table-card">
  <h2><?= t('cleanroom.cleaning.title') ?></h2>
  <p class="muted"><?= t('cleanroom.cleaning.help') ?></p>
  <table>
    <thead><tr><th><?= t('cleanroom.col.room') ?></th><th><?= t('cleanroom.col.method') ?></th>
    <th><?= t('cleanroom.col.agent') ?></th><th><?= t('cleanroom.col.performed_by') ?></th>
    <th><?= t('cleanroom.col.verified_by') ?></th><th><?= t('cleanroom.col.cleaned_at') ?></th>
    <th><?= t('cleanroom.col.next_due') ?></th></tr></thead>
    <tbody>
    <?php foreach ($cleaningLogs as $log):
        $overdue = $log['next_due_date'] && $log['next_due_date'] <= date('Y-m-d'); ?>
    <tr><td><?= e($log['room_code'] ?? '—') ?></td><td><?= e($log['method']) ?></td>
    <td><?= e($log['agent']) ?></td><td><?= e($log['performed_by']) ?></td>
    <td><?= e($log['verified_by'] ?: '—') ?></td>
    <td><?= $fmt->dateTime($log['cleaned_at']) ?></td>
    <td><?= $overdue ? '<span class="badge st-maintenance">' : '' ?><?= $fmt->date($log['next_due_date']) ?><?= $overdue ? '</span>' : '' ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>

<section class="card table-card">
  <h2><?= t('cleanroom.validation.title') ?></h2>
  <p class="muted"><?= t('cleanroom.validation.help') ?></p>
  <table>
    <thead><tr><th><?= t('cleanroom.col.code') ?></th><th><?= t('cleanroom.validation.col.subject') ?></th>
    <th><?= t('cleanroom.validation.col.phase') ?></th><th><?= t('cleanroom.validation.col.protocol') ?></th>
    <th><?= t('cleanroom.col.room') ?></th><th><?= t('cleanroom.validation.col.owner') ?></th>
    <th><?= t('cleanroom.validation.col.requal_due') ?></th><th><?= t('cleanroom.col.status') ?></th></tr></thead>
    <tbody>
    <?php foreach ($validations as $val): $vstatus = Industry::validationStatus($val); ?>
    <tr><td><strong><?= e($val['code']) ?></strong></td><td><?= e($val['subject']) ?></td>
    <td><strong><?= e($val['phase']) ?></strong></td><td><?= e($val['protocol_no']) ?></td>
    <td><?= e($val['room_code'] ?? $val['machine_name'] ?? '—') ?></td><td><?= e($val['owner']) ?></td>
    <td><?= $fmt->date($val['requal_due_date']) ?>
      <?php if ($vstatus !== 'valid'): ?><span class="badge <?= $vstatus === 'expired' ? 'st-maintenance' : 'st-setup' ?>">
        <?= t('automotive.validity.' . $vstatus) ?></span><?php endif; ?></td>
    <td><?= t('cleanroom.validation.status.' . $val['status']) ?></td></tr>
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
  <details><summary><?= t('cleanroom.clearance.new') ?></summary>
    <form method="post" class="form-grid" novalidate><?= csrf_field() ?>
      <input type="hidden" name="action" value="clearance">
      <label><?= t('cleanroom.col.room') ?><select name="cleanroom_id">
        <?php foreach ($rooms as $room): ?>
        <option value="<?= (int)$room['id'] ?>"><?= e($room['code']) ?> · ISO <?= (int)$room['iso_class'] ?></option>
        <?php endforeach; ?>
      </select></label>
      <label><?= t('cleanroom.col.machine') ?><select name="machine_id">
        <option value="0">—</option>
        <?php foreach ($machines as $machine): ?><option value="<?= (int)$machine['id'] ?>"><?= e($machine['name']) ?></option><?php endforeach; ?>
      </select></label>
      <label><?= t('cleanroom.col.from_product') ?><input type="text" name="from_product"></label>
      <label><?= t('cleanroom.col.to_product') ?><input type="text" name="to_product"></label>
      <label><?= t('cleanroom.col.performed_by') ?><input type="text" name="performed_by"></label>
      <?php foreach (['prev_removed', 'docs_updated', 'labels_removed', 'material_cleared', 'cleaning_done'] as $check): ?>
      <label class="check"><input type="checkbox" name="<?= e($check) ?>" value="1">
        <?= t('cleanroom.clearance.check.' . $check) ?></label>
      <?php endforeach; ?>
      <div class="form-actions"><button class="btn primary" type="submit"><?= t('common.action.save') ?></button></div>
    </form>
  </details>
  <details><summary><?= t('cleanroom.cleaning.new') ?></summary>
    <form method="post" class="form-grid" novalidate><?= csrf_field() ?>
      <input type="hidden" name="action" value="cleaning">
      <label><?= t('cleanroom.col.room') ?><select name="cleanroom_id">
        <?php foreach ($rooms as $room): ?>
        <option value="<?= (int)$room['id'] ?>"><?= e($room['code']) ?> · ISO <?= (int)$room['iso_class'] ?></option>
        <?php endforeach; ?>
      </select></label>
      <label><?= t('cleanroom.col.method') ?><input type="text" name="method"></label>
      <label><?= t('cleanroom.col.agent') ?><input type="text" name="agent"></label>
      <label><?= t('cleanroom.col.performed_by') ?><input type="text" name="performed_by"></label>
      <label><?= t('cleanroom.col.verified_by') ?><input type="text" name="verified_by"></label>
      <label><?= t('cleanroom.col.next_due') ?><input type="date" name="next_due_date"></label>
      <div class="form-actions"><button class="btn primary" type="submit"><?= t('common.action.save') ?></button></div>
    </form>
  </details>
  <details><summary><?= t('cleanroom.validation.new') ?></summary>
    <form method="post" class="form-grid" novalidate><?= csrf_field() ?>
      <input type="hidden" name="action" value="validation">
      <label><?= t('cleanroom.validation.col.subject') ?><input type="text" name="subject" required></label>
      <label><?= t('cleanroom.col.room') ?><select name="cleanroom_id">
        <option value="0">—</option>
        <?php foreach ($rooms as $room): ?><option value="<?= (int)$room['id'] ?>"><?= e($room['code']) ?></option><?php endforeach; ?>
      </select></label>
      <label><?= t('cleanroom.col.machine') ?><select name="machine_id">
        <option value="0">—</option>
        <?php foreach ($machines as $machine): ?><option value="<?= (int)$machine['id'] ?>"><?= e($machine['name']) ?></option><?php endforeach; ?>
      </select></label>
      <label><?= t('cleanroom.validation.col.phase') ?><select name="phase">
        <?php foreach (Industry::VALIDATION_PHASES as $phase): ?>
        <option value="<?= e($phase) ?>"><?= e($phase) ?></option><?php endforeach; ?>
      </select></label>
      <label><?= t('cleanroom.col.status') ?><select name="status">
        <?php foreach (['planned', 'in_progress', 'approved', 'failed'] as $st): ?>
        <option value="<?= e($st) ?>"><?= t('cleanroom.validation.status.' . $st) ?></option><?php endforeach; ?>
      </select></label>
      <label><?= t('cleanroom.validation.col.protocol') ?><input type="text" name="protocol_no"></label>
      <label><?= t('cleanroom.validation.col.requal_due') ?><input type="date" name="requal_due_date"></label>
      <label><?= t('cleanroom.validation.col.owner') ?><input type="text" name="owner"></label>
      <div class="form-actions"><button class="btn primary" type="submit"><?= t('common.action.save') ?></button></div>
    </form>
  </details>
</section>
<?php endif; ?>
<?php View::footer(); ?>
