<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
requireLogin();
Auth::requirePage('erp');

$kpi = Data::erpKpis($db);
$movements = Data::stockMovements($db, 6);
$maxCategory = max(1.0, ...array_map(fn($c) => (float)$c['value'], $kpi['by_category'] ?: [['value' => 0]]));

View::header('erp.title', 'erp');
?>
<section class="kpi-grid">
  <article class="card kpi">
    <span class="kpi-label"><?= t('erp.kpi.stock_value') ?></span>
    <span class="kpi-value"><?= $fmt->money($kpi['stock_value']) ?></span>
  </article>
  <article class="card kpi">
    <span class="kpi-label"><?= t('erp.kpi.open_purchase') ?></span>
    <span class="kpi-value"><?= $fmt->money($kpi['open_purchase_value']) ?></span>
    <span class="kpi-sub"><?= t('erp.kpi.orders_count', ['count' => $kpi['open_purchase_count']]) ?></span>
  </article>
  <article class="card kpi">
    <span class="kpi-label"><?= t('erp.kpi.open_sales') ?></span>
    <span class="kpi-value"><?= $fmt->money($kpi['open_sales_value']) ?></span>
    <span class="kpi-sub"><?= t('erp.kpi.orders_count', ['count' => $kpi['open_sales_count']]) ?></span>
  </article>
  <article class="card kpi">
    <span class="kpi-label"><?= t('erp.kpi.below_min') ?></span>
    <span class="kpi-value"><?= $fmt->number(count($kpi['below_min'])) ?></span>
    <span class="kpi-sub"><?= t('erp.kpi.items_count', ['count' => count($kpi['below_min'])]) ?></span>
  </article>
</section>

<section class="grid-2">
  <article class="card">
    <h2><?= t('erp.by_category.title') ?></h2>
    <ul class="pareto">
      <?php foreach ($kpi['by_category'] as $cat): ?>
      <li>
        <span class="pareto-label"><?= t('items.category.' . $cat['category']) ?></span>
        <span class="pareto-track"><span class="pareto-fill" style="width:<?= (int)round((float)$cat['value'] / $maxCategory * 100) ?>%"></span></span>
        <span class="pareto-qty"><?= $fmt->money((float)$cat['value']) ?></span>
      </li>
      <?php endforeach; ?>
    </ul>
    <h2 style="margin-top:1.5rem"><?= t('erp.links.title') ?></h2>
    <p class="role-row">
      <a class="btn ghost" href="/partners.php"><?= t('common.nav.partners') ?></a>
      <a class="btn ghost" href="/items.php"><?= t('common.nav.items') ?></a>
      <a class="btn ghost" href="/warehouses.php"><?= t('common.nav.warehouses') ?></a>
      <a class="btn ghost" href="/purchase.php"><?= t('common.nav.purchase') ?></a>
      <a class="btn ghost" href="/sales.php"><?= t('common.nav.sales') ?></a>
    </p>
  </article>

  <article class="card table-card">
    <h2><?= t('erp.below_min.title') ?></h2>
    <?php if (!$kpi['below_min']): ?>
    <p class="muted"><?= t('erp.below_min.empty') ?></p>
    <?php else: ?>
    <table>
      <thead>
        <tr>
          <th><?= t('erp.below_min.col.item') ?></th>
          <th class="num"><?= t('erp.below_min.col.stock') ?></th>
          <th class="num"><?= t('erp.below_min.col.min') ?></th>
          <th class="num"><?= t('erp.below_min.col.missing') ?></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($kpi['below_min'] as $i): ?>
        <tr class="below-min">
          <td><strong><?= e($i['code']) ?></strong> <?= e($i['name']) ?></td>
          <td class="num"><?= $fmt->number((float)$i['total_qty']) ?> <?= t('items.unit.' . $i['unit']) ?></td>
          <td class="num"><?= $fmt->number((float)$i['min_stock']) ?> <?= t('items.unit.' . $i['unit']) ?></td>
          <td class="num"><?= $fmt->number((float)$i['min_stock'] - (float)$i['total_qty']) ?> <?= t('items.unit.' . $i['unit']) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </article>
</section>

<section class="card table-card">
  <h2><?= t('erp.recent.title') ?></h2>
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
