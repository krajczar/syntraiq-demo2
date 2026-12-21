<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
requireLogin();
Auth::requirePage('items');

$q = trim((string)($_GET['q'] ?? ''));
$categories = ['raw_material', 'packaging', 'finished', 'component'];
$catFilter = in_array($_GET['category'] ?? '', $categories, true) ? $_GET['category'] : '';
$items = Data::itemsWithStock($db);
$filtered = array_values(array_filter($items, fn($i) =>
    ($catFilter === '' || $i['category'] === $catFilter)
    && ($q === '' || stripos($i['code'] . ' ' . $i['name'], $q) !== false)));
$movements = Data::stockMovements($db);
$totalValue = array_sum(array_map(fn($i) => (float)$i['total_qty'] * (float)$i['unit_price'], $items));
$belowMin = count(array_filter($items, fn($i) => (float)$i['total_qty'] < (float)$i['min_stock']));

View::header('items.title', 'items');
?>
<section class="kpi-grid">
  <article class="card kpi">
    <span class="kpi-label"><?= t('items.kpi.items') ?></span>
    <span class="kpi-value"><?= $fmt->number(count($items)) ?></span>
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

<form class="toolbar" method="get" role="search">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= t('items.search.placeholder') ?>" aria-label="<?= t('common.action.search') ?>">
  <select name="category" aria-label="<?= t('items.col.category') ?>">
    <option value=""><?= t('common.action.all') ?></option>
    <?php foreach ($categories as $cat): ?>
    <option value="<?= e($cat) ?>"<?= $catFilter === $cat ? ' selected' : '' ?>><?= t('items.category.' . $cat) ?></option>
    <?php endforeach; ?>
  </select>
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
      </tr>
    </thead>
    <tbody>
      <?php foreach ($filtered as $i):
        $below = (float)$i['total_qty'] < (float)$i['min_stock'];
        $decimals = $i['unit'] === 'kg' ? 0 : 0;
      ?>
      <tr<?= $below ? ' class="below-min"' : '' ?>>
        <td><strong><?= e($i['code']) ?></strong></td>
        <td><?= e($i['name']) ?>
          <?php if ($i['product_name']): ?><br><small class="muted"><?= t('items.linked_product', ['name' => $i['product_name']]) ?></small><?php endif; ?>
          <?php if ($i['stock_detail']): ?><br><small class="muted"><?= e($i['stock_detail']) ?></small><?php endif; ?>
        </td>
        <td><?= t('items.category.' . $i['category']) ?></td>
        <td class="num"><?= $fmt->number((float)$i['total_qty'], $decimals) ?> <?= t('items.unit.' . $i['unit']) ?></td>
        <td class="num"><?= $fmt->number((float)$i['min_stock'], $decimals) ?> <?= t('items.unit.' . $i['unit']) ?></td>
        <td class="num"><?= $fmt->money((float)$i['total_qty'] * (float)$i['unit_price']) ?></td>
        <td><?php if ($below): ?><span class="badge st-below_min"><?= t('items.below_min') ?></span><?php else: ?><span class="badge st-received"><?= t('items.ok') ?></span><?php endif; ?></td>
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
