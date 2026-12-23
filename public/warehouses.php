<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
requireLogin();
Auth::requirePage('warehouses');

$errors = [];
$created = null;
$saved = null;
$notice = null;
$editId = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $lifecycle = lifecycle_action($db, 'warehouses', 'warehouses');
    if ($lifecycle) {
        $notice = $lifecycle['notice'];
        if ($lifecycle['error']) {
            $errors[] = $lifecycle['error'];
        }
    } else {
    Auth::requireWrite('warehouses');
    $code = trim((string)($_POST['code'] ?? ''));
    $name = trim((string)($_POST['name'] ?? ''));
    $location = trim((string)($_POST['location'] ?? ''));
    $capacity = max(0, (int)($_POST['capacity_pallets'] ?? 0));
    if ($code === '') {
        $errors[] = t('warehouses.error.code');
    }
    if ($name === '') {
        $errors[] = t('warehouses.error.name');
    }
    if (!$errors) {
        try {
            if ($editId > 0) {
                Data::updateWarehouse($db, $editId, $code, $name, $location, $capacity);
                $saved = $code;
                $editId = 0;
            } else {
                Data::createWarehouse($db, $code, $name, $location, $capacity);
                $created = $code;
            }
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) {
                $errors[] = t('warehouses.error.duplicate');
            } else {
                throw $e;
            }
        }
    }
    }
}

$showInactive = !empty($_GET['show_inactive']);
$allWarehouses = Data::warehouses($db, true);
$warehouses = array_values(array_filter($allWarehouses, fn($w) => $showInactive || (int)$w['active']));
$refs = Auth::role() === 'admin' ? Data::referenceCounts($db, 'warehouses', array_column($warehouses, 'id')) : [];
$edit = null;
foreach ($allWarehouses as $w) {
    if ((int)$w['id'] === $editId) {
        $edit = $w;
    }
}
$maxValue = max(1.0, ...array_map(fn($w) => (float)$w['stock_value'], $warehouses ?: [['stock_value' => 0]]));

View::header('warehouses.title', 'warehouses');
?>
<?php if ($created): ?>
<p class="notice success" data-toast="<?= t('warehouses.created', ['code' => $created]) ?>"><?= t('warehouses.created', ['code' => $created]) ?></p>
<?php endif; ?>
<?php if ($saved): ?>
<p class="notice success" data-toast="<?= t('warehouses.saved', ['code' => $saved]) ?>"><?= t('warehouses.saved', ['code' => $saved]) ?></p>
<?php endif; ?>
<?php if ($notice): ?>
<p class="notice success" data-toast="<?= e($notice) ?>"><?= e($notice) ?></p>
<?php endif; ?>
<?php foreach ($errors as $error): ?>
<p class="notice error"><?= $error ?></p>
<?php endforeach; ?>

<form class="toolbar" method="get">
  <label class="check"><input type="checkbox" name="show_inactive" value="1"<?= $showInactive ? ' checked' : '' ?>> <?= t('common.lifecycle.show_inactive') ?></label>
  <button class="btn primary" type="submit"><?= t('common.action.search') ?></button>
</form>

<section class="kpi-grid">
  <?php foreach ($warehouses as $w): ?>
  <article class="card kpi">
    <span class="kpi-label"><?= e($w['code']) ?> · <?= e($w['location'] ?: '—') ?></span>
    <span class="kpi-value" style="font-size:1.35rem"><?= e($w['name']) ?></span>
    <span class="kpi-sub"><?= t('warehouses.capacity.pallets', ['count' => $fmt->number((int)$w['capacity_pallets'])]) ?>
      · <?= t('warehouses.items.count', ['count' => (int)$w['item_count']]) ?></span>
    <span class="progress"><span style="width:<?= (int)round((float)$w['stock_value'] / $maxValue * 100) ?>%"></span></span>
    <span class="kpi-sub"><?= t('warehouses.col.value') ?>: <strong><?= $fmt->money((float)$w['stock_value']) ?></strong></span>
  </article>
  <?php endforeach; ?>
</section>

<section class="card">
  <h2><?= $edit ? t('warehouses.edit.title', ['name' => $edit['name']]) : t('warehouses.new.title') ?></h2>
  <?php if (Auth::canWrite('warehouses')): ?>
<form method="post" class="form-grid" novalidate>
    <?= csrf_field() ?>
    <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>
    <label><?= t('warehouses.field.code') ?>
      <input type="text" name="code" value="<?= e($edit['code'] ?? '') ?>" maxlength="30" required>
    </label>
    <label><?= t('warehouses.field.name') ?>
      <input type="text" name="name" value="<?= e($edit['name'] ?? '') ?>" maxlength="120" required>
    </label>
    <label><?= t('warehouses.field.location') ?>
      <input type="text" name="location" value="<?= e($edit['location'] ?? '') ?>" maxlength="120">
    </label>
    <label><?= t('warehouses.field.capacity') ?>
      <input type="number" name="capacity_pallets" min="0" value="<?= (int)($edit['capacity_pallets'] ?? 100) ?>">
    </label>
    <div class="form-actions">
      <button class="btn primary" type="submit"><?= $edit ? t('common.action.save') : t('warehouses.action.create') ?></button>
      <?php if ($edit): ?><a class="btn ghost" href="/warehouses.php"><?= t('common.action.cancel') ?></a><?php endif; ?>
    </div>
  </form>
<?php endif; ?>
</section>

<?php if (!$warehouses): ?>
<section class="card empty">
  <h2><?= t('warehouses.empty.title') ?></h2>
  <p><?= t('warehouses.empty.text') ?></p>
</section>
<?php else: ?>
<section class="card table-card">
  <table>
    <thead>
      <tr>
        <th><?= t('warehouses.col.code') ?></th>
        <th><?= t('warehouses.col.name') ?></th>
        <th><?= t('warehouses.col.location') ?></th>
        <th class="num"><?= t('warehouses.col.capacity') ?></th>
        <th class="num"><?= t('warehouses.col.items') ?></th>
        <th class="num"><?= t('warehouses.col.value') ?></th>
        <?php if (Auth::canWrite('warehouses')): ?><th><?= t('warehouses.col.actions') ?></th><?php endif; ?>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($warehouses as $w): ?>
      <tr<?= (int)$w['active'] ? '' : ' class="inactive"' ?>>
        <td><strong><?= e($w['code']) ?></strong></td>
        <td><?= e($w['name']) ?><?= (int)$w['active'] ? '' : View::inactiveBadge() ?></td>
        <td><?= e($w['location'] ?: '—') ?></td>
        <td class="num"><?= t('warehouses.capacity.pallets', ['count' => $fmt->number((int)$w['capacity_pallets'])]) ?></td>
        <td class="num"><?= $fmt->number((int)$w['item_count']) ?></td>
        <td class="num"><?= $fmt->money((float)$w['stock_value']) ?></td>
        <?php if (Auth::canWrite('warehouses')): ?><td>
          <?php if ((int)$w['active']): ?><a class="btn ghost" href="/warehouses.php?id=<?= (int)$w['id'] ?>"><?= t('warehouses.action.edit') ?></a><?php endif; ?>
          <?php if (Auth::role() === 'admin'): ?><?= View::lifecycleForm('/warehouses.php', (int)$w['id'], (bool)(int)$w['active'], $refs[(int)$w['id']] ?? 0, $w['code']) ?><?php endif; ?>
        </td><?php endif; ?>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php endif; ?>
<?php View::footer(); ?>
