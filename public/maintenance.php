<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
requireLogin();
Auth::requirePage('maintenance');

$errors = [];
$notice = null;
$types = ['preventive', 'corrective', 'inspection'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    Auth::requireWrite('maintenance');
    if (isset($_POST['task_id'], $_POST['new_status'])) {
        $newStatus = in_array($_POST['new_status'], ['in_progress', 'done'], true) ? $_POST['new_status'] : null;
        if ($newStatus) {
            $code = Data::updateMaintenanceStatus($db, (int)$_POST['task_id'], $newStatus);
            $notice = t('maintenance.updated', ['code' => $code]);
        }
    } else {
        $title = trim((string)($_POST['title'] ?? ''));
        $machineId = (int)($_POST['machine_id'] ?? 0) ?: null;
        $type = in_array($_POST['type'] ?? '', $types, true) ? $_POST['type'] : 'preventive';
        $due = (string)($_POST['due_date'] ?? '');
        $assignee = trim((string)($_POST['assignee'] ?? ''));
        if ($title === '') {
            $errors[] = t('maintenance.error.title');
        }
        if (!$errors) {
            $code = Data::createMaintenanceTask($db, $title, $machineId, $type, $due ?: null, $assignee);
            $notice = t('maintenance.created', ['code' => $code]);
        }
    }
}

$tasks = Data::maintenanceTasks($db);
$today = date('Y-m-d');
foreach ($tasks as &$task) {
    $task['display_status'] = ($task['status'] !== 'done' && $task['due_date'] && $task['due_date'] < $today)
        ? 'overdue' : $task['status'];
}
unset($task);

$statusFilter = (string)($_GET['status'] ?? '');
$filtered = array_values(array_filter($tasks, fn($t) =>
    $statusFilter === '' || $t['display_status'] === $statusFilter));
$machines = Data::machines($db);
$dueSoon = count(array_filter($tasks, fn($t) =>
    $t['status'] !== 'done' && $t['due_date'] && $t['due_date'] >= $today
    && $t['due_date'] <= date('Y-m-d', strtotime('+7 days'))));
$overdue = count(array_filter($tasks, fn($t) => $t['display_status'] === 'overdue'));
$inProgress = count(array_filter($tasks, fn($t) => $t['status'] === 'in_progress'));
$done = count(array_filter($tasks, fn($t) => $t['status'] === 'done'));

View::header('maintenance.title', 'maintenance');
?>
<?php if ($notice): ?>
<p class="notice success" data-toast="<?= e($notice) ?>"><?= e($notice) ?></p>
<?php endif; ?>
<?php foreach ($errors as $error): ?>
<p class="notice error"><?= $error ?></p>
<?php endforeach; ?>

<section class="kpi-grid">
  <article class="card kpi"><span class="kpi-label"><?= t('maintenance.kpi.due') ?></span><span class="kpi-value"><?= $fmt->number($dueSoon) ?></span></article>
  <article class="card kpi"><span class="kpi-label"><?= t('maintenance.kpi.overdue') ?></span><span class="kpi-value"><?= $fmt->number($overdue) ?></span></article>
  <article class="card kpi"><span class="kpi-label"><?= t('maintenance.kpi.in_progress') ?></span><span class="kpi-value"><?= $fmt->number($inProgress) ?></span></article>
  <article class="card kpi"><span class="kpi-label"><?= t('maintenance.kpi.done') ?></span><span class="kpi-value"><?= $fmt->number($done) ?></span></article>
</section>

<section class="card">
  <h2><?= t('maintenance.new.title') ?></h2>
  <?php if (Auth::canWrite('maintenance')): ?>
<form method="post" class="form-grid" novalidate>
    <?= csrf_field() ?>
    <label><?= t('maintenance.field.title') ?>
      <input type="text" name="title" required>
    </label>
    <label><?= t('maintenance.field.machine') ?>
      <select name="machine_id">
        <?php foreach ($machines as $m): ?>
        <option value="<?= (int)$m['id'] ?>"><?= e($m['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label><?= t('maintenance.field.type') ?>
      <select name="type">
        <?php foreach ($types as $type): ?>
        <option value="<?= e($type) ?>"><?= t('maintenance.type.' . $type) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label><?= t('maintenance.field.due') ?>
      <input type="date" name="due_date" value="<?= date('Y-m-d', strtotime('+7 days')) ?>">
    </label>
    <label><?= t('maintenance.field.assignee') ?>
      <input type="text" name="assignee">
    </label>
    <div class="form-actions">
      <button class="btn primary" type="submit"><?= t('maintenance.action.create') ?></button>
    </div>
  </form>
<?php endif; ?>
</section>

<form class="toolbar" method="get">
  <select name="status" aria-label="<?= t('maintenance.filter.status') ?>">
    <option value=""><?= t('maintenance.filter.status') ?>: <?= t('common.action.all') ?></option>
    <?php foreach (['planned', 'in_progress', 'overdue', 'done'] as $s): ?>
    <option value="<?= e($s) ?>"<?= $statusFilter === $s ? ' selected' : '' ?>><?= t('common.status.' . $s) ?></option>
    <?php endforeach; ?>
  </select>
  <button class="btn primary" type="submit"><?= t('common.action.search') ?></button>
  <span class="muted"><?= t('maintenance.count', ['count' => count($filtered)]) ?></span>
</form>

<?php if (!$filtered): ?>
<section class="card empty">
  <h2><?= t('maintenance.empty.title') ?></h2>
  <p><?= t('maintenance.empty.text') ?></p>
  <a class="btn primary" href="/maintenance.php"><?= t('common.action.clear_filters') ?></a>
</section>
<?php else: ?>
<section class="card table-card">
  <table>
    <thead>
      <tr>
        <th><?= t('maintenance.col.code') ?></th>
        <th><?= t('maintenance.col.task') ?></th>
        <th><?= t('maintenance.col.target') ?></th>
        <th><?= t('maintenance.col.type') ?></th>
        <th><?= t('maintenance.col.due') ?></th>
        <th><?= t('maintenance.col.assignee') ?></th>
        <th><?= t('maintenance.col.status') ?></th>
        <th><?= t('maintenance.col.actions') ?></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($filtered as $task): ?>
      <tr>
        <td><strong><?= e($task['code']) ?></strong></td>
        <td><?= e($task['title']) ?></td>
        <td><?= e($task['machine_name'] ?? $task['tool_code'] ?? '—') ?></td>
        <td><?= t('maintenance.type.' . $task['type']) ?></td>
        <td><?= $fmt->date($task['due_date']) ?></td>
        <td><?= e($task['assignee'] ?: '—') ?></td>
        <td><?= View::statusBadge($task['display_status']) ?></td>
        <td>
          <?php if ($task['status'] === 'planned'): ?>
          <?php if (Auth::canWrite('maintenance')): ?>
<form method="post" class="inline-form">
    <?= csrf_field() ?>
            <input type="hidden" name="task_id" value="<?= (int)$task['id'] ?>">
            <button class="btn ghost" type="submit" name="new_status" value="in_progress"><?= t('maintenance.action.start') ?></button>
          </form>
<?php endif; ?>
          <?php elseif ($task['status'] === 'in_progress'): ?>
          <?php if (Auth::canWrite('maintenance')): ?>
<form method="post" class="inline-form">
    <?= csrf_field() ?>
            <input type="hidden" name="task_id" value="<?= (int)$task['id'] ?>">
            <button class="btn ghost" type="submit" name="new_status" value="done"><?= t('maintenance.action.done') ?></button>
          </form>
<?php endif; ?>
          <?php endif; ?>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php endif; ?>
<?php View::footer(); ?>
