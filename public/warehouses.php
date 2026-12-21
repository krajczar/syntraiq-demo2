<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
requireLogin();
Auth::requirePage('warehouses');

$errors = [];
$created = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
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
            Data::createWarehouse($db, $code, $name, $location, $capacity);
            $created = $code;
        } catch (PDOException) {
            $errors[] = t('warehouses.error.duplicate');
        }
    }
}

$warehouses = Data::warehouses($db);
$maxValue = max(1.0, ...array_map(fn($w) => (float)$w['stock_value'], $warehouses ?: [['stock_value' => 0]]));

View::header('warehouses.title', 'warehouses');
?>
<?php if ($created): ?>
<p class="notice success" data-toast="<?= t('warehouses.created', ['code' => $created]) ?>"><?= t('warehouses.created', ['code' => $created]) ?></p>
<?php endif; ?>
<?php foreach ($errors as $error): ?>
<p class="notice error"><?= $error ?></p>
<?php endforeach; ?>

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
  <h2><?= t('warehouses.new.title') ?></h2>
  <?php if (Auth::canWrite('warehouses')): ?>
<form method="post" class="form-grid" novalidate>
    <?= csrf_field() ?>
    <label><?= t('warehouses.field.code') ?>
      <input type="text" name="code" required>
    </label>
    <label><?= t('warehouses.field.name') ?>
      <input type="text" name="name" required>
    </label>
    <label><?= t('warehouses.field.location') ?>
      <input type="text" name="location">
    </label>
    <label><?= t('warehouses.field.capacity') ?>
      <input type="number" name="capacity_pallets" min="0" value="100">
    </label>
    <div class="form-actions">
      <button class="btn primary" type="submit"><?= t('warehouses.action.create') ?></button>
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
      </tr>
    </thead>
    <tbody>
      <?php foreach ($warehouses as $w): ?>
      <tr>
        <td><strong><?= e($w['code']) ?></strong></td>
        <td><?= e($w['name']) ?></td>
        <td><?= e($w['location'] ?: '—') ?></td>
        <td class="num"><?= t('warehouses.capacity.pallets', ['count' => $fmt->number((int)$w['capacity_pallets'])]) ?></td>
        <td class="num"><?= $fmt->number((int)$w['item_count']) ?></td>
        <td class="num"><?= $fmt->money((float)$w['stock_value']) ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php endif; ?>
<?php View::footer(); ?>
