<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
requireLogin();
Auth::requirePage('tools');

$errors = [];
$saved = null;
$notice = null;
$editId = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $lifecycle = lifecycle_action($db, 'tools', 'tools');
    if ($lifecycle) {
        $notice = $lifecycle['notice'];
        if ($lifecycle['error']) {
            $errors[] = $lifecycle['error'];
        }
    } else {
    Auth::requireWrite('tools');
    $code = trim((string)($_POST['code'] ?? ''));
    $name = trim((string)($_POST['name'] ?? ''));
    $productId = (int)($_POST['product_id'] ?? 0) ?: null;
    $machineId = (int)($_POST['machine_id'] ?? 0) ?: null;
    $cavities = (int)($_POST['cavities'] ?? 0);
    $status = in_array($_POST['status'] ?? '', ['available', 'in_machine', 'maintenance', 'retired'], true)
        ? $_POST['status'] : 'available';
    $due = (int)($_POST['maintenance_due_shots'] ?? 0);
    if ($editId === 0 && $code === '') {
        $errors[] = t('tools.error.code');
    }
    if ($name === '') {
        $errors[] = t('tools.error.name');
    }
    if ($cavities < 1 || $cavities > 64) {
        $errors[] = t('tools.error.cavities');
    }
    if ($due < 1) {
        $errors[] = t('tools.error.maintenance');
    }
    if (!$errors) {
        if ($editId > 0) {
            $saved = Data::updateTool($db, $editId, $name, $cavities, $status, $due);
        } else {
            try {
                Data::createTool($db, $code, $name, $productId, $machineId, $cavities, $status, $due);
                $saved = $code;
            } catch (PDOException $e) {
                if (($e->errorInfo[1] ?? null) === 1062) {
                    $errors[] = t('tools.error.duplicate');
                } else {
                    throw $e;
                }
            }
        }
    }
    }
}
$products = Data::products($db);
$machineList = Data::machines($db);

$q = trim((string)($_GET['q'] ?? ''));
$statusFilter = (string)($_GET['status'] ?? '');
$showInactive = !empty($_GET['show_inactive']);
$tools = Data::tools($db, true);
$filtered = array_values(array_filter($tools, function ($tool) use ($q, $statusFilter, $showInactive) {
    if (!$showInactive && !(int)$tool['active']) {
        return false;
    }
    if ($statusFilter !== '' && $tool['status'] !== $statusFilter) {
        return false;
    }
    if ($q !== '' && stripos($tool['code'] . ' ' . $tool['name'] . ' ' . ($tool['product_name'] ?? ''), $q) === false) {
        return false;
    }
    return true;
}));
$edit = null;
foreach ($tools as $tool) {
    if ((int)$tool['id'] === $editId) {
        $edit = $tool;
    }
}
$statuses = ['available', 'in_machine', 'maintenance', 'retired'];
$refs = Auth::role() === 'admin' ? Data::referenceCounts($db, 'tools', array_column($filtered, 'id')) : [];

View::header('tools.title', 'tools');
?>
<?php if ($saved): ?>
<p class="notice success" data-toast="<?= t('tools.saved', ['code' => $saved]) ?>"><?= t('tools.saved', ['code' => $saved]) ?></p>
<?php endif; ?>
<?php if ($notice): ?>
<p class="notice success" data-toast="<?= e($notice) ?>"><?= e($notice) ?></p>
<?php endif; ?>
<?php foreach ($errors as $error): ?>
<p class="notice error"><?= $error ?></p>
<?php endforeach; ?>

<?php if (Auth::canWrite('tools')): ?>
<section class="card">
  <h2><?= $edit ? t('tools.edit.title', ['name' => $edit['name']]) : t('tools.new.title') ?></h2>
<form method="post" class="form-grid" novalidate>
    <?= csrf_field() ?>
    <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>
    <?php if (!$edit): ?>
    <label><?= t('tools.field.code') ?>
      <input type="text" name="code" value="" maxlength="30" required>
    </label>
    <?php endif; ?>
    <label><?= t('tools.field.name') ?>
      <input type="text" name="name" value="<?= e($edit['name'] ?? '') ?>" required>
    </label>
    <?php if (!$edit): ?>
    <label><?= t('tools.field.product') ?>
      <select name="product_id">
        <option value=""><?= t('tools.field.none') ?></option>
        <?php foreach ($products as $prod): ?>
        <option value="<?= (int)$prod['id'] ?>"><?= e($prod['name']) ?> (<?= e($prod['code']) ?>)</option>
        <?php endforeach; ?>
      </select>
    </label>
    <label><?= t('tools.field.machine') ?>
      <select name="machine_id">
        <option value=""><?= t('tools.field.none') ?></option>
        <?php foreach ($machineList as $mach): ?>
        <option value="<?= (int)$mach['id'] ?>"><?= e($mach['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <?php endif; ?>
    <label><?= t('tools.field.cavities') ?>
      <input type="number" name="cavities" min="1" max="64" value="<?= (int)($edit['cavities'] ?? 1) ?>" required>
    </label>
    <label><?= t('tools.field.status') ?>
      <select name="status">
        <?php foreach ($statuses as $s): ?>
        <option value="<?= e($s) ?>"<?= ($edit['status'] ?? 'available') === $s ? ' selected' : '' ?>><?= t('common.status.' . $s) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label><?= t('tools.field.maintenance_due') ?>
      <input type="number" name="maintenance_due_shots" min="1" value="<?= (int)($edit['maintenance_due_shots'] ?? 100000) ?>" required>
    </label>
    <?php if ($edit): ?><p class="muted"><?= t('tools.field.last_maintenance') ?>: <?= $fmt->date($edit['last_maintenance']) ?></p><?php endif; ?>
    <div class="form-actions">
      <button class="btn primary" type="submit"><?= $edit ? t('common.action.save') : t('tools.action.create') ?></button>
      <?php if ($edit): ?><a class="btn ghost" href="/tools.php"><?= t('common.action.cancel') ?></a><?php endif; ?>
    </div>
  </form>
</section>
<?php endif; ?>

<form class="toolbar" method="get" role="search">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= t('tools.search.placeholder') ?>" aria-label="<?= t('common.action.search') ?>">
  <select name="status" aria-label="<?= t('tools.filter.status') ?>">
    <option value=""><?= t('tools.filter.status') ?>: <?= t('common.action.all') ?></option>
    <?php foreach ($statuses as $s): ?>
    <option value="<?= e($s) ?>"<?= $statusFilter === $s ? ' selected' : '' ?>><?= t('common.status.' . $s) ?></option>
    <?php endforeach; ?>
  </select>
  <label class="check"><input type="checkbox" name="show_inactive" value="1"<?= $showInactive ? ' checked' : '' ?>> <?= t('common.lifecycle.show_inactive') ?></label>
  <button class="btn primary" type="submit"><?= t('common.action.search') ?></button>
  <span class="muted"><?= t('tools.count', ['count' => count($filtered)]) ?></span>
</form>

<?php if (!$filtered): ?>
<section class="card empty">
  <h2><?= t('tools.empty.title') ?></h2>
  <p><?= t('tools.empty.text') ?></p>
  <a class="btn primary" href="/tools.php"><?= t('common.action.clear_filters') ?></a>
</section>
<?php else: ?>
<section class="card table-card">
  <table>
    <thead>
      <tr>
        <th><?= t('tools.col.code') ?></th>
        <th><?= t('tools.col.name') ?></th>
        <th><?= t('tools.col.product') ?></th>
        <th class="num"><?= t('tools.col.cavities') ?></th>
        <th><?= t('tools.col.status') ?></th>
        <th><?= t('tools.col.machine') ?></th>
        <th class="num"><?= t('tools.col.shots') ?></th>
        <th><?= t('tools.col.maintenance') ?></th>
        <th><?= t('tools.col.actions') ?></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($filtered as $tool):
        $remaining = (int)$tool['maintenance_due_shots'] - (int)$tool['shots_total'];
        $dueKey = $remaining < 0 ? 'tools.due.overdue' : ($remaining < 20000 ? 'tools.due.soon' : 'tools.due.ok');
        $dueClass = $remaining < 0 ? 'st-maintenance' : ($remaining < 20000 ? 'st-setup' : 'st-done');
        // Élettartam-előrejelzés: kihasználtság és becsült hátralévő napok
        // a gép mai löketszáma alapján (csak gépben lévő szerszámnál).
        $lifePct = (int)$tool['maintenance_due_shots'] > 0
            ? min(100, (int)round((int)$tool['shots_total'] / (int)$tool['maintenance_due_shots'] * 100)) : 0;
        $shotsToday = (int)($tool['machine_shots_today'] ?? 0);
        $daysLeft = $remaining > 0 && $shotsToday > 0 ? $remaining / $shotsToday : null;
        $forecastDate = $daysLeft !== null
            ? (new DateTimeImmutable())->modify('+' . (int)ceil($daysLeft) . ' days') : null;
      ?>
      <tr<?= (int)$tool['active'] ? '' : ' class="inactive"' ?>>
        <td><strong><?= e($tool['code']) ?></strong></td>
        <td><?= e($tool['name']) ?><?= (int)$tool['active'] ? '' : View::inactiveBadge() ?></td>
        <td><?= e($tool['product_name'] ?? '—') ?></td>
        <td class="num"><?= $fmt->number((int)$tool['cavities']) ?></td>
        <td><?= View::statusBadge($tool['status']) ?></td>
        <td><?= e($tool['machine_name'] ?? '—') ?></td>
        <td class="num"><?= $fmt->number((int)$tool['shots_total']) ?></td>
        <td>
          <span class="badge <?= $dueClass ?>"><?= t($dueKey) ?></span>
          <small class="muted"><?= t('tools.shots_remaining', ['count' => $fmt->number($remaining)]) ?></small>
          <span class="life-track" role="img" aria-label="<?= t('tools.life.used', ['percent' => $lifePct]) ?>"><span class="life-fill<?= $lifePct >= 100 ? ' life-over' : ($lifePct >= 85 ? ' life-warn' : '') ?>" style="width:<?= $lifePct ?>%"></span></span>
          <small class="muted"><?= t('tools.life.used', ['percent' => $lifePct]) ?><?php if ($forecastDate): ?> · <?= t('tools.life.forecast', ['days' => $fmt->number($daysLeft, 1), 'date' => $fmt->date($forecastDate->format('Y-m-d'))]) ?><?php endif; ?></small>
        </td>
        <td>
          <?php if (Auth::canWrite('tools') && (int)$tool['active']): ?><a class="btn ghost" href="/tools.php?id=<?= (int)$tool['id'] ?>"><?= t('tools.action.edit') ?></a><?php endif; ?>
          <?php if (Auth::role() === 'admin'): ?><?= View::lifecycleForm('/tools.php', (int)$tool['id'], (bool)(int)$tool['active'], $refs[(int)$tool['id']] ?? 0, $tool['code']) ?><?php endif; ?>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php endif; ?>
<?php View::footer(); ?>
