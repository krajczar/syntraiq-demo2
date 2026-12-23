<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
requireLogin();
Auth::requirePage('products');

$errors = [];
$notice = null;
$editId = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $lifecycle = lifecycle_action($db, 'products', 'products');
    if ($lifecycle) {
        $notice = $lifecycle['notice'];
        if ($lifecycle['error']) {
            $errors[] = $lifecycle['error'];
        }
    } else {
    Auth::requireWrite('products');
    $code = trim((string)($_POST['code'] ?? ''));
    $name = trim((string)($_POST['name'] ?? ''));
    $material = trim((string)($_POST['material'] ?? ''));
    $cycle = (float)str_replace(',', '.', (string)($_POST['cycle_time'] ?? '0'));
    $cavities = (int)($_POST['cavities'] ?? 0);
    $weight = (float)str_replace(',', '.', (string)($_POST['weight_g'] ?? '0'));
    if ($code === '') {
        $errors[] = t('products.error.code');
    }
    if ($name === '') {
        $errors[] = t('products.error.name');
    }
    if ($cycle <= 0) {
        $errors[] = t('products.error.cycle');
    }
    if ($cavities < 1 || $cavities > 64) {
        $errors[] = t('products.error.cavities');
    }
    if (!$errors) {
        if ($editId > 0) {
            Data::updateProduct($db, $editId, $code, $name, $material, $cycle, $cavities, $weight);
            $notice = t('products.saved', ['code' => $code]);
        } else {
            Data::createProduct($db, $code, $name, $material, $cycle, $cavities, $weight);
            $notice = t('products.created', ['code' => $code]);
        }
    }
    }
}

$q = trim((string)($_GET['q'] ?? ''));
$showInactive = !empty($_GET['show_inactive']);
$products = Data::productsDetailed($db, true);
$filtered = array_values(array_filter($products, fn($p) =>
    ($showInactive || (int)$p['active'])
    && ($q === '' || stripos($p['code'] . ' ' . $p['name'] . ' ' . $p['material'], $q) !== false)));
$refs = Auth::role() === 'admin' ? Data::referenceCounts($db, 'products', array_column($filtered, 'id')) : [];
$edit = null;
foreach ($products as $p) {
    if ((int)$p['id'] === $editId) {
        $edit = $p;
    }
}

View::header('products.title', 'products');
?>
<?php if ($notice): ?>
<p class="notice success" data-toast="<?= e($notice) ?>"><?= e($notice) ?></p>
<?php endif; ?>
<?php foreach ($errors as $error): ?>
<p class="notice error"><?= $error ?></p>
<?php endforeach; ?>

<section class="card">
  <h2><?= $edit ? t('products.edit.title', ['name' => $edit['name']]) : t('products.new.title') ?></h2>
  <?php if (Auth::canWrite('products')): ?>
<form method="post" class="form-grid" novalidate>
    <?= csrf_field() ?>
    <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>
    <label><?= t('products.field.code') ?>
      <input type="text" name="code" value="<?= e($edit['code'] ?? '') ?>" required>
    </label>
    <label><?= t('products.field.name') ?>
      <input type="text" name="name" value="<?= e($edit['name'] ?? '') ?>" required>
    </label>
    <label><?= t('products.field.material') ?>
      <input type="text" name="material" value="<?= e($edit['material'] ?? '') ?>">
    </label>
    <label><?= t('products.field.cycle') ?>
      <input type="number" name="cycle_time" step="0.1" min="0.1" value="<?= e($edit['cycle_time'] ?? '24.0') ?>" required>
    </label>
    <label><?= t('products.field.cavities') ?>
      <input type="number" name="cavities" min="1" max="64" value="<?= (int)($edit['cavities'] ?? 1) ?>" required>
    </label>
    <label><?= t('products.field.weight') ?>
      <input type="number" name="weight_g" step="0.1" min="0" value="<?= e($edit['weight_g'] ?? '0') ?>">
    </label>
    <div class="form-actions">
      <button class="btn primary" type="submit"><?= $edit ? t('common.action.save') : t('products.action.create') ?></button>
      <?php if ($edit): ?><a class="btn ghost" href="/products.php"><?= t('common.action.cancel') ?></a><?php endif; ?>
    </div>
  </form>
<?php endif; ?>
</section>

<form class="toolbar" method="get" role="search">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= t('products.search.placeholder') ?>" aria-label="<?= t('common.action.search') ?>">
  <label class="check"><input type="checkbox" name="show_inactive" value="1"<?= $showInactive ? ' checked' : '' ?>> <?= t('common.lifecycle.show_inactive') ?></label>
  <button class="btn primary" type="submit"><?= t('common.action.search') ?></button>
  <span class="muted"><?= t('products.count', ['count' => count($filtered)]) ?></span>
</form>

<?php if (!$filtered): ?>
<section class="card empty">
  <h2><?= t('products.empty.title') ?></h2>
  <p><?= t('products.empty.text') ?></p>
  <a class="btn primary" href="/products.php"><?= t('common.action.clear_filters') ?></a>
</section>
<?php else: ?>
<section class="card table-card">
  <table>
    <thead>
      <tr>
        <th><?= t('products.col.code') ?></th>
        <th><?= t('products.col.name') ?></th>
        <th><?= t('products.col.material') ?></th>
        <th class="num"><?= t('products.col.cycle') ?></th>
        <th class="num"><?= t('products.col.cavities') ?></th>
        <th class="num"><?= t('products.col.weight') ?></th>
        <th><?= t('products.col.tool') ?></th>
        <th><?= t('products.col.actions') ?></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($filtered as $p):
        $perHour = (float)$p['cycle_time'] > 0 ? (int)round(3600 / (float)$p['cycle_time'] * (int)$p['cavities']) : 0;
      ?>
      <tr<?= (int)$p['active'] ? '' : ' class="inactive"' ?>>
        <td><strong><?= e($p['code']) ?></strong></td>
        <td><?= e($p['name']) ?><?= (int)$p['active'] ? '' : View::inactiveBadge() ?><br><small class="muted"><?= t('products.output', ['count' => $fmt->number($perHour)]) ?></small></td>
        <td><?= e($p['material'] ?: '—') ?></td>
        <td class="num"><?= $fmt->number((float)$p['cycle_time'], 1) ?> <?= t('products.unit.seconds') ?></td>
        <td class="num"><?= $fmt->number((int)$p['cavities']) ?></td>
        <td class="num"><?= $fmt->number((float)$p['weight_g'], 1) ?> <?= t('products.unit.grams') ?></td>
        <td><?= e($p['tool_code'] ?? '—') ?></td>
        <td>
          <?php if (Auth::canWrite('products') && (int)$p['active']): ?><a class="btn ghost" href="/products.php?id=<?= (int)$p['id'] ?>"><?= t('products.action.edit') ?></a><?php endif; ?>
          <?php if (Auth::role() === 'admin'): ?><?= View::lifecycleForm('/products.php', (int)$p['id'], (bool)(int)$p['active'], $refs[(int)$p['id']] ?? 0, $p['code']) ?><?php endif; ?>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php endif; ?>
<?php View::footer(); ?>
