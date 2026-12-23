<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
requireLogin();
Auth::requirePage('items');

$categories = ['raw_material', 'packaging', 'finished', 'component'];
$units = ['kg', 'pcs', 'box'];
$errors = [];
$notice = null;
$editId = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $lifecycle = lifecycle_action($db, 'items', 'items');
    if ($lifecycle) {
        $notice = $lifecycle['notice'];
        if ($lifecycle['error']) {
            $errors[] = $lifecycle['error'];
        }
    } else {
    Auth::requireWrite('items');
    $action = (string)($_POST['action'] ?? 'save');
    if ($action === 'movement') {
        $itemId = (int)($_POST['item_id'] ?? 0);
        $warehouseId = (int)($_POST['warehouse_id'] ?? 0);
        $type = in_array($_POST['movement_type'] ?? '', ['receipt', 'issue', 'adjustment'], true)
            ? $_POST['movement_type'] : 'receipt';
        $qty = (float)str_replace(',', '.', (string)($_POST['qty'] ?? '0'));
        $ref = trim((string)($_POST['ref'] ?? ''));
        if ($itemId <= 0 || $warehouseId <= 0) {
            $errors[] = t('items.error.movement_target');
        }
        if ($qty == 0.0 || ($type !== 'adjustment' && $qty < 0)) {
            $errors[] = t('items.error.movement_qty');
        }
        if (!$errors) {
            $signed = $type === 'issue' ? -$qty : $qty;
            Data::recordStockMovement($db, $itemId, $warehouseId, $signed, $type, $ref);
            $notice = t('items.movement.saved');
        }
    } else {
        $code = trim((string)($_POST['code'] ?? ''));
        $name = trim((string)($_POST['name'] ?? ''));
        $category = in_array($_POST['category'] ?? '', $categories, true) ? $_POST['category'] : 'raw_material';
        $unit = in_array($_POST['unit'] ?? '', $units, true) ? $_POST['unit'] : 'kg';
        $productId = (int)($_POST['product_id'] ?? 0) ?: null;
        $minStock = max(0.0, (float)str_replace(',', '.', (string)($_POST['min_stock'] ?? '0')));
        $unitPrice = max(0.0, (float)str_replace(',', '.', (string)($_POST['unit_price'] ?? '0')));
        if ($code === '') {
            $errors[] = t('items.error.code');
        }
        if ($name === '') {
            $errors[] = t('items.error.name');
        }
        if (!$errors) {
            try {
                if ($editId > 0) {
                    Data::updateItem($db, $editId, $code, $name, $category, $unit, $productId, $minStock, $unitPrice);
                    $notice = t('items.saved', ['code' => $code]);
                    $editId = 0;
                } else {
                    Data::createItem($db, $code, $name, $category, $unit, $productId, $minStock, $unitPrice);
                    $notice = t('items.created', ['code' => $code]);
                }
            } catch (PDOException $e) {
                if (($e->errorInfo[1] ?? null) === 1062) {
                    $errors[] = t('items.error.duplicate');
                } else {
                    throw $e;
                }
            }
        }
    }
    }
}

$q = trim((string)($_GET['q'] ?? ''));
$catFilter = in_array($_GET['category'] ?? '', $categories, true) ? $_GET['category'] : '';
$showInactive = !empty($_GET['show_inactive']);
$items = Data::itemsWithStock($db, true);
$activeItems = array_values(array_filter($items, fn($i) => (int)$i['active']));
$filtered = array_values(array_filter($items, fn($i) =>
    ($showInactive || (int)$i['active'])
    && ($catFilter === '' || $i['category'] === $catFilter)
    && ($q === '' || stripos($i['code'] . ' ' . $i['name'], $q) !== false)));
$refs = Auth::role() === 'admin' ? Data::referenceCounts($db, 'items', array_column($filtered, 'id')) : [];
$movements = Data::stockMovements($db);
$totalValue = array_sum(array_map(fn($i) => (float)$i['total_qty'] * (float)$i['unit_price'], $activeItems));
$belowMin = count(array_filter($activeItems, fn($i) => (float)$i['total_qty'] < (float)$i['min_stock']));
$products = Data::products($db);
$warehouseList = Data::warehouses($db);
$edit = null;
foreach ($items as $i) {
    if ((int)$i['id'] === $editId) {
        $edit = $i;
    }
}
$canWrite = Auth::canWrite('items');

View::header('items.title', 'items');
?>
<section class="kpi-grid">
  <article class="card kpi">
    <span class="kpi-label"><?= t('items.kpi.items') ?></span>
    <span class="kpi-value"><?= $fmt->number(count($activeItems)) ?></span>
  </article>
  <article class="card kpi">
    <span class="kpi-label"><?= t('items.kpi.value') ?></span>
    <span class="kpi-value"><?= $fmt->money($totalValue) ?></span>
  </article>
  <article class="card kpi">
    <span class="kpi-label"><?= t('items.kpi.below_min') ?></span>
    <span class="kpi-value"><?= $fmt->number($belowMin) ?></span>
    <span class="kpi-sub"><?= t('items.kpi.below_min.sub') ?></span>
  </article>
</section>

<?php if ($notice): ?>
<p class="notice success" data-toast="<?= e($notice) ?>"><?= e($notice) ?></p>
<?php endif; ?>
<?php foreach ($errors as $error): ?>
<p class="notice error"><?= $error ?></p>
<?php endforeach; ?>

<?php if ($canWrite): ?>
<section class="card">
  <h2><?= $edit ? t('items.edit.title', ['name' => $edit['name']]) : t('items.new.title') ?></h2>
  <form method="post" class="form-grid" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save">
    <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>
    <label><?= t('items.field.code') ?>
      <input type="text" name="code" value="<?= e($edit['code'] ?? '') ?>" maxlength="30" required>
    </label>
    <label><?= t('items.field.name') ?>
      <input type="text" name="name" value="<?= e($edit['name'] ?? '') ?>" maxlength="150" required>
    </label>
    <label><?= t('items.field.category') ?>
      <select name="category">
        <?php foreach ($categories as $cat): ?>
        <option value="<?= e($cat) ?>"<?= ($edit['category'] ?? 'raw_material') === $cat ? ' selected' : '' ?>><?= t('items.category.' . $cat) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label><?= t('items.field.unit') ?>
      <select name="unit">
        <?php foreach ($units as $u): ?>
        <option value="<?= e($u) ?>"<?= ($edit['unit'] ?? 'kg') === $u ? ' selected' : '' ?>><?= t('items.unit.' . $u) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label><?= t('items.field.product') ?>
      <select name="product_id">
        <option value=""><?= t('items.field.none') ?></option>
        <?php foreach ($products as $prod): ?>
        <option value="<?= (int)$prod['id'] ?>"<?= (int)($edit['product_id'] ?? 0) === (int)$prod['id'] ? ' selected' : '' ?>><?= e($prod['name']) ?> (<?= e($prod['code']) ?>)</option>
        <?php endforeach; ?>
      </select>
    </label>
    <label><?= t('items.field.min_stock') ?>
      <input type="number" name="min_stock" step="0.01" min="0" value="<?= e($edit['min_stock'] ?? '0') ?>">
    </label>
    <label><?= t('items.field.unit_price') ?>
      <input type="number" name="unit_price" step="0.01" min="0" value="<?= e($edit['unit_price'] ?? '0') ?>">
    </label>
    <div class="form-actions">
      <button class="btn primary" type="submit"><?= $edit ? t('common.action.save') : t('items.action.create') ?></button>
      <?php if ($edit): ?><a class="btn ghost" href="/items.php"><?= t('common.action.cancel') ?></a><?php endif; ?>
    </div>
  </form>
</section>

<section class="card">
  <h2><?= t('items.movement.new.title') ?></h2>
  <form method="post" class="form-grid" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="movement">
    <label><?= t('items.field.item') ?>
      <select name="item_id" required>
        <?php foreach ($activeItems as $i): ?>
        <option value="<?= (int)$i['id'] ?>"><?= e($i['code']) ?> · <?= e($i['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label><?= t('items.field.warehouse') ?>
      <select name="warehouse_id" required>
        <?php foreach ($warehouseList as $w): ?>
        <option value="<?= (int)$w['id'] ?>"><?= e($w['code']) ?> · <?= e($w['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label><?= t('items.field.movement_type') ?>
      <select name="movement_type">
        <option value="receipt"><?= t('items.movement.receipt') ?></option>
        <option value="issue"><?= t('items.movement.issue') ?></option>
        <option value="adjustment"><?= t('items.movement.adjustment') ?></option>
      </select>
    </label>
    <label><?= t('items.field.qty') ?>
      <input type="number" name="qty" step="0.01" value="0" required>
    </label>
    <label><?= t('items.field.ref') ?>
      <input type="text" name="ref" value="" maxlength="60">
    </label>
    <div class="form-actions">
      <button class="btn primary" type="submit"><?= t('items.movement.action.record') ?></button>
    </div>
  </form>
  <p class="muted"><?= t('items.movement.hint') ?></p>
</section>
<?php endif; ?>

<form class="toolbar" method="get" role="search">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= t('items.search.placeholder') ?>" aria-label="<?= t('common.action.search') ?>">
  <select name="category" aria-label="<?= t('items.col.category') ?>">
    <option value=""><?= t('common.action.all') ?></option>
    <?php foreach ($categories as $cat): ?>
    <option value="<?= e($cat) ?>"<?= $catFilter === $cat ? ' selected' : '' ?>><?= t('items.category.' . $cat) ?></option>
    <?php endforeach; ?>
  </select>
  <label class="check"><input type="checkbox" name="show_inactive" value="1"<?= $showInactive ? ' checked' : '' ?>> <?= t('common.lifecycle.show_inactive') ?></label>
  <button class="btn primary" type="submit"><?= t('common.action.search') ?></button>
  <span class="muted"><?= t('items.count', ['count' => count($filtered)]) ?></span>
</form>

<?php if (!$filtered): ?>
<section class="card empty">
  <h2><?= t('items.empty.title') ?></h2>
  <p><?= t('items.empty.text') ?></p>
  <a class="btn primary" href="/items.php"><?= t('common.action.clear_filters') ?></a>
</section>
<?php else: ?>
<section class="card table-card">
  <table>
    <thead>
      <tr>
        <th><?= t('items.col.code') ?></th>
        <th><?= t('items.col.name') ?></th>
        <th><?= t('items.col.category') ?></th>
        <th class="num"><?= t('items.col.stock') ?></th>
        <th class="num"><?= t('items.col.min_stock') ?></th>
        <th class="num"><?= t('items.col.value') ?></th>
        <th><?= t('items.col.status') ?></th>
        <?php if ($canWrite): ?><th><?= t('items.col.actions') ?></th><?php endif; ?>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($filtered as $i):
        $below = (float)$i['total_qty'] < (float)$i['min_stock'];
        $decimals = $i['unit'] === 'kg' ? 0 : 0;
      ?>
      <tr class="<?= trim(($below && (int)$i['active'] ? 'below-min ' : '') . ((int)$i['active'] ? '' : 'inactive')) ?>">
        <td><strong><?= e($i['code']) ?></strong></td>
        <td><?= e($i['name']) ?><?= (int)$i['active'] ? '' : View::inactiveBadge() ?>
          <?php if ($i['product_name']): ?><br><small class="muted"><?= t('items.linked_product', ['name' => $i['product_name']]) ?></small><?php endif; ?>
          <?php if ($i['stock_detail']): ?><br><small class="muted"><?= e($i['stock_detail']) ?></small><?php endif; ?>
        </td>
        <td><?= t('items.category.' . $i['category']) ?></td>
        <td class="num"><?= $fmt->number((float)$i['total_qty'], $decimals) ?> <?= t('items.unit.' . $i['unit']) ?></td>
        <td class="num"><?= $fmt->number((float)$i['min_stock'], $decimals) ?> <?= t('items.unit.' . $i['unit']) ?></td>
        <td class="num"><?= $fmt->money((float)$i['total_qty'] * (float)$i['unit_price']) ?></td>
        <td><?php if ($below): ?><span class="badge st-below_min"><?= t('items.below_min') ?></span><?php else: ?><span class="badge st-received"><?= t('items.ok') ?></span><?php endif; ?></td>
        <?php if ($canWrite): ?><td>
          <?php if ((int)$i['active']): ?><a class="btn ghost" href="/items.php?id=<?= (int)$i['id'] ?>"><?= t('items.action.edit') ?></a><?php endif; ?>
          <?php if (Auth::role() === 'admin'): ?><?= View::lifecycleForm('/items.php', (int)$i['id'], (bool)(int)$i['active'], $refs[(int)$i['id']] ?? 0, $i['code']) ?><?php endif; ?>
        </td><?php endif; ?>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php endif; ?>

<section class="card table-card">
  <h2><?= t('items.movements.title') ?></h2>
  <table>
    <thead>
      <tr>
        <th><?= t('items.movements.col.date') ?></th>
        <th><?= t('items.movements.col.item') ?></th>
        <th><?= t('items.movements.col.warehouse') ?></th>
        <th class="num"><?= t('items.movements.col.qty') ?></th>
        <th><?= t('items.movements.col.type') ?></th>
        <th><?= t('items.movements.col.ref') ?></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($movements as $mv): ?>
      <tr>
        <td><?= $fmt->dateTime($mv['created_at']) ?></td>
        <td><strong><?= e($mv['item_code']) ?></strong> <?= e($mv['item_name']) ?></td>
        <td><?= e($mv['warehouse_code']) ?></td>
        <td class="num"><?= ((float)$mv['qty'] > 0 ? '+' : '') . $fmt->number((float)$mv['qty']) ?> <?= t('items.unit.' . $mv['unit']) ?></td>
        <td><?= t('items.movement.' . $mv['type']) ?></td>
        <td><?= e($mv['ref'] ?: '—') ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php View::footer(); ?>
