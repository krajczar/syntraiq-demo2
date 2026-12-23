<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
requireLogin();
Auth::requirePage('sales');

$partners = array_values(array_filter(Data::partners($db), fn($p) => $p['type'] !== 'supplier'));
$products = Data::products($db);
$errors = [];
$created = null;
$notice = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    Auth::requireWrite('sales');
    if (($_POST['action'] ?? '') === 'deliver') {
        $orderId = (int)($_POST['order_id'] ?? 0);
        $deliverQty = (int)($_POST['deliver_qty'] ?? 0);
        if ($orderId <= 0 || $deliverQty <= 0) {
            $errors[] = t('sales.error.deliver');
        } else {
            $result = Data::deliverSalesOrder($db, $orderId, $deliverQty);
            if ($result !== null) {
                $notice = t('sales.delivered_notice', ['code' => $result['code'], 'qty' => $result['accepted']]);
            }
        }
    } else {
    $partnerId = (int)($_POST['partner_id'] ?? 0);
    $productId = (int)($_POST['product_id'] ?? 0);
    $qty = (int)($_POST['qty'] ?? 0);
    $price = (float)str_replace(',', '.', (string)($_POST['unit_price'] ?? '0'));
    $due = (string)($_POST['due_date'] ?? '');
    if ($partnerId <= 0) {
        $errors[] = t('sales.error.customer');
    }
    if ($productId <= 0) {
        $errors[] = t('sales.error.product');
    }
    if ($qty < 1 || $qty > 1000000) {
        $errors[] = t('sales.error.qty');
    }
    if (!DateTimeImmutable::createFromFormat('Y-m-d', $due)) {
        $errors[] = t('sales.error.due');
    }
    if (!$errors) {
        $created = Data::createSalesOrder($db, $partnerId, $productId, $qty, $price, $due);
    }
    }
}

$q = trim((string)($_GET['q'] ?? ''));
$statuses = ['draft', 'confirmed', 'in_progress', 'shipped', 'delivered', 'cancelled'];
$statusFilter = in_array($_GET['status'] ?? '', $statuses, true) ? $_GET['status'] : '';
$orders = Data::salesOrders($db);
// A gyártásban lévő értékesítési állapot kulcsa a közös készletben in_progress.
$filtered = array_values(array_filter($orders, fn($o) =>
    ($statusFilter === '' || $o['status'] === $statusFilter
        || ($statusFilter === 'in_progress' && $o['status'] === 'in_production'))
    && ($q === '' || stripos($o['code'] . ' ' . $o['partner_name'] . ' ' . $o['product_name'], $q) !== false)));
$open = array_filter($orders, fn($o) => in_array($o['status'], ['confirmed', 'in_production', 'shipped'], true));
$openValue = array_sum(array_map(fn($o) => ((int)$o['qty'] - (int)$o['delivered']) * (float)$o['unit_price'], $open));
$dueSoon = count(array_filter($open, fn($o) => $o['due_date'] <= date('Y-m-d', strtotime('+7 days'))));

View::header('sales.title', 'sales');
?>
<?php if ($notice): ?>
<p class="notice success" data-toast="<?= e($notice) ?>"><?= e($notice) ?></p>
<?php endif; ?>
<?php if ($created): ?>
<p class="notice success" data-toast="<?= t('sales.created', ['code' => $created]) ?>"><?= t('sales.created', ['code' => $created]) ?></p>
<?php endif; ?>
<?php foreach ($errors as $error): ?>
<p class="notice error"><?= $error ?></p>
<?php endforeach; ?>

<section class="kpi-grid">
  <article class="card kpi">
    <span class="kpi-label"><?= t('sales.kpi.open') ?></span>
    <span class="kpi-value"><?= $fmt->number(count($open)) ?></span>
  </article>
  <article class="card kpi">
    <span class="kpi-label"><?= t('sales.kpi.open_value') ?></span>
    <span class="kpi-value"><?= $fmt->money($openValue) ?></span>
  </article>
  <article class="card kpi">
    <span class="kpi-label"><?= t('sales.kpi.due_soon') ?></span>
    <span class="kpi-value"><?= $fmt->number($dueSoon) ?></span>
  </article>
</section>

<section class="card">
  <h2><?= t('sales.new.title') ?></h2>
  <?php if (Auth::canWrite('sales')): ?>
<form method="post" class="form-grid" novalidate>
    <?= csrf_field() ?>
    <label><?= t('sales.field.customer') ?>
      <select name="partner_id" required>
        <?php foreach ($partners as $p): ?>
        <option value="<?= (int)$p['id'] ?>"><?= e($p['name']) ?> (<?= e($p['code']) ?>)</option>
        <?php endforeach; ?>
      </select>
    </label>
    <label><?= t('sales.field.product') ?>
      <select name="product_id" required>
        <?php foreach ($products as $p): ?>
        <option value="<?= (int)$p['id'] ?>"><?= e($p['name']) ?> (<?= e($p['code']) ?>)</option>
        <?php endforeach; ?>
      </select>
    </label>
    <label><?= t('sales.field.qty') ?>
      <input type="number" name="qty" min="1" max="1000000" value="5000" required>
    </label>
    <label><?= t('sales.field.price') ?>
      <input type="number" name="unit_price" min="0" step="0.01" value="1.00">
    </label>
    <label><?= t('sales.field.due') ?>
      <input type="date" name="due_date" value="<?= date('Y-m-d', strtotime('+14 days')) ?>" required>
    </label>
    <div class="form-actions">
      <button class="btn primary" type="submit"><?= t('sales.action.create') ?></button>
    </div>
  </form>
<?php endif; ?>
</section>

<form class="toolbar" method="get" role="search">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= t('sales.search.placeholder') ?>" aria-label="<?= t('common.action.search') ?>">
  <select name="status" aria-label="<?= t('sales.col.status') ?>">
    <option value=""><?= t('common.action.all') ?></option>
    <?php foreach ($statuses as $status): ?>
    <option value="<?= e($status) ?>"<?= $statusFilter === $status ? ' selected' : '' ?>><?= t('common.status.' . $status) ?></option>
    <?php endforeach; ?>
  </select>
  <button class="btn primary" type="submit"><?= t('common.action.search') ?></button>
  <span class="muted"><?= t('sales.count', ['count' => count($filtered)]) ?></span>
</form>

<?php if (!$filtered): ?>
<section class="card empty">
  <h2><?= t('sales.empty.title') ?></h2>
  <p><?= t('sales.empty.text') ?></p>
  <a class="btn primary" href="/sales.php"><?= t('common.action.clear_filters') ?></a>
</section>
<?php else: ?>
<section class="card table-card">
  <table>
    <thead>
      <tr>
        <th><?= t('sales.col.code') ?></th>
        <th><?= t('sales.col.customer') ?></th>
        <th><?= t('sales.col.product') ?></th>
        <th><?= t('sales.col.production') ?></th>
        <th><?= t('sales.col.progress') ?></th>
        <th class="num"><?= t('sales.col.value') ?></th>
        <th><?= t('sales.col.status') ?></th>
        <th><?= t('sales.col.due') ?></th>
        <?php if (Auth::canWrite('sales')): ?><th><?= t('sales.col.actions') ?></th><?php endif; ?>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($filtered as $o):
        $pct = (int)$o['qty'] > 0 ? min(100, (int)round((int)$o['delivered'] / (int)$o['qty'] * 100)) : 0;
        $badgeStatus = $o['status'] === 'in_production' ? 'in_progress' : $o['status'];
      ?>
      <tr>
        <td><strong><?= e($o['code']) ?></strong></td>
        <td><?= e($o['partner_name']) ?></td>
        <td><?= e($o['product_name']) ?><br><small class="muted"><?= e($o['product_code']) ?></small></td>
        <td>
          <?php if ($o['production_code']): ?>
          <a href="/orders.php"><?= e($o['production_code']) ?></a>
          <br><small class="muted"><?= t('sales.production_progress', [
              'produced' => $fmt->number((int)$o['production_produced']),
              'qty' => $fmt->number((int)$o['production_qty']),
          ]) ?></small>
          <?php else: ?>
          <span class="muted"><?= t('sales.no_production') ?></span>
          <?php endif; ?>
        </td>
        <td>
          <span class="progress"><span style="width:<?= $pct ?>%"></span></span>
          <small class="muted"><?= t('sales.delivered_of', [
              'delivered' => $fmt->number((int)$o['delivered']),
              'qty' => $fmt->number((int)$o['qty']),
          ]) ?></small>
        </td>
        <td class="num"><?= $fmt->money((int)$o['qty'] * (float)$o['unit_price']) ?></td>
        <td><?= View::statusBadge($badgeStatus) ?></td>
        <td><?= $fmt->date($o['due_date']) ?></td>
        <?php if (Auth::canWrite('sales')): ?>
        <td>
          <?php if (in_array($o['status'], ['confirmed', 'in_production', 'shipped'], true)): ?>
          <form method="post" class="inline-form" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="deliver">
            <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
            <label class="sr-only" for="deliver-qty-<?= (int)$o['id'] ?>"><?= t('sales.field.deliver_qty') ?></label>
            <input type="number" name="deliver_qty" id="deliver-qty-<?= (int)$o['id'] ?>" min="1"
                   value="<?= max(0, (int)$o['qty'] - (int)$o['delivered']) ?>" style="width:7rem">
            <button class="btn ghost" type="submit"><?= t('sales.action.deliver') ?></button>
          </form>
          <?php endif; ?>
        </td>
        <?php endif; ?>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php endif; ?>
<?php View::footer(); ?>
