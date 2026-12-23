<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
requireLogin();
Auth::requirePage('purchase');

$partners = array_values(array_filter(Data::partners($db), fn($p) => $p['type'] !== 'customer'));
$items = Data::itemsWithStock($db);
$errors = [];
$created = null;
$notice = null;
$warehouseList = Data::warehouses($db);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    Auth::requireWrite('purchase');
    if (($_POST['action'] ?? '') === 'receive') {
        $orderId = (int)($_POST['order_id'] ?? 0);
        $receiveQty = (float)str_replace(',', '.', (string)($_POST['receive_qty'] ?? '0'));
        $warehouseId = (int)($_POST['warehouse_id'] ?? 0);
        if ($orderId <= 0 || $receiveQty <= 0 || $warehouseId <= 0) {
            $errors[] = t('purchase.error.receive');
        } else {
            $result = Data::receivePurchaseOrder($db, $orderId, $receiveQty, $warehouseId);
            if ($result !== null) {
                $notice = t('purchase.received_notice', ['code' => $result['code'], 'qty' => $result['accepted']]);
            }
        }
    } else {
    $partnerId = (int)($_POST['partner_id'] ?? 0);
    $itemId = (int)($_POST['item_id'] ?? 0);
    $qty = (float)str_replace(',', '.', (string)($_POST['qty'] ?? '0'));
    $price = (float)str_replace(',', '.', (string)($_POST['unit_price'] ?? '0'));
    $due = (string)($_POST['due_date'] ?? '');
    if ($partnerId <= 0) {
        $errors[] = t('purchase.error.supplier');
    }
    if ($itemId <= 0) {
        $errors[] = t('purchase.error.item');
    }
    if ($qty < 1 || $qty > 1000000) {
        $errors[] = t('purchase.error.qty');
    }
    if (!DateTimeImmutable::createFromFormat('Y-m-d', $due)) {
        $errors[] = t('purchase.error.due');
    }
    if (!$errors) {
        if ($price <= 0) {
            foreach ($items as $i) {
                if ((int)$i['id'] === $itemId) {
                    $price = (float)$i['unit_price'];
                }
            }
        }
        $created = Data::createPurchaseOrder($db, $partnerId, $itemId, $qty, $price, $due);
    }
    }
}

$q = trim((string)($_GET['q'] ?? ''));
$statuses = ['draft', 'ordered', 'partially_received', 'received', 'cancelled'];
$statusFilter = in_array($_GET['status'] ?? '', $statuses, true) ? $_GET['status'] : '';
$orders = Data::purchaseOrders($db);
$filtered = array_values(array_filter($orders, fn($o) =>
    ($statusFilter === '' || $o['status'] === $statusFilter)
    && ($q === '' || stripos($o['code'] . ' ' . $o['partner_name'] . ' ' . $o['item_name'], $q) !== false)));
$open = array_filter($orders, fn($o) => in_array($o['status'], ['ordered', 'partially_received'], true));
$openValue = array_sum(array_map(fn($o) => ((float)$o['qty'] - (float)$o['received']) * (float)$o['unit_price'], $open));
$dueSoon = count(array_filter($open, fn($o) => $o['due_date'] <= date('Y-m-d', strtotime('+7 days'))));

View::header('purchase.title', 'purchase');
?>
<?php if ($notice): ?>
<p class="notice success" data-toast="<?= e($notice) ?>"><?= e($notice) ?></p>
<?php endif; ?>
<?php if ($created): ?>
<p class="notice success" data-toast="<?= t('purchase.created', ['code' => $created]) ?>"><?= t('purchase.created', ['code' => $created]) ?></p>
<?php endif; ?>
<?php foreach ($errors as $error): ?>
<p class="notice error"><?= $error ?></p>
<?php endforeach; ?>

<section class="kpi-grid">
  <article class="card kpi">
    <span class="kpi-label"><?= t('purchase.kpi.open') ?></span>
    <span class="kpi-value"><?= $fmt->number(count($open)) ?></span>
  </article>
  <article class="card kpi">
    <span class="kpi-label"><?= t('purchase.kpi.open_value') ?></span>
    <span class="kpi-value"><?= $fmt->money($openValue) ?></span>
  </article>
  <article class="card kpi">
    <span class="kpi-label"><?= t('purchase.kpi.due_soon') ?></span>
    <span class="kpi-value"><?= $fmt->number($dueSoon) ?></span>
  </article>
</section>

<section class="card">
  <h2><?= t('purchase.new.title') ?></h2>
  <?php if (Auth::canWrite('purchase')): ?>
<form method="post" class="form-grid" novalidate>
    <?= csrf_field() ?>
    <label><?= t('purchase.field.supplier') ?>
      <select name="partner_id" required>
        <?php foreach ($partners as $p): ?>
        <option value="<?= (int)$p['id'] ?>"><?= e($p['name']) ?> (<?= e($p['code']) ?>)</option>
        <?php endforeach; ?>
      </select>
    </label>
    <label><?= t('purchase.field.item') ?>
      <select name="item_id" required>
        <?php foreach ($items as $i): ?>
        <option value="<?= (int)$i['id'] ?>"><?= e($i['name']) ?> (<?= e($i['code']) ?>)</option>
        <?php endforeach; ?>
      </select>
    </label>
    <label><?= t('purchase.field.qty') ?>
      <input type="number" name="qty" min="1" step="any" value="1000" required>
    </label>
    <label><?= t('purchase.field.price') ?>
      <input type="number" name="unit_price" min="0" step="0.01" value="0">
    </label>
    <label><?= t('purchase.field.due') ?>
      <input type="date" name="due_date" value="<?= date('Y-m-d', strtotime('+7 days')) ?>" required>
    </label>
    <div class="form-actions">
      <button class="btn primary" type="submit"><?= t('purchase.action.create') ?></button>
    </div>
  </form>
<?php endif; ?>
</section>

<form class="toolbar" method="get" role="search">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= t('purchase.search.placeholder') ?>" aria-label="<?= t('common.action.search') ?>">
  <select name="status" aria-label="<?= t('purchase.col.status') ?>">
    <option value=""><?= t('common.action.all') ?></option>
    <?php foreach ($statuses as $status): ?>
    <option value="<?= e($status) ?>"<?= $statusFilter === $status ? ' selected' : '' ?>><?= t('common.status.' . $status) ?></option>
    <?php endforeach; ?>
  </select>
  <button class="btn primary" type="submit"><?= t('common.action.search') ?></button>
  <span class="muted"><?= t('purchase.count', ['count' => count($filtered)]) ?></span>
</form>

<?php if (!$filtered): ?>
<section class="card empty">
  <h2><?= t('purchase.empty.title') ?></h2>
  <p><?= t('purchase.empty.text') ?></p>
  <a class="btn primary" href="/purchase.php"><?= t('common.action.clear_filters') ?></a>
</section>
<?php else: ?>
<section class="card table-card">
  <table>
    <thead>
      <tr>
        <th><?= t('purchase.col.code') ?></th>
        <th><?= t('purchase.col.supplier') ?></th>
        <th><?= t('purchase.col.item') ?></th>
        <th><?= t('purchase.col.progress') ?></th>
        <th class="num"><?= t('purchase.col.value') ?></th>
        <th><?= t('purchase.col.status') ?></th>
        <th><?= t('purchase.col.due') ?></th>
        <?php if (Auth::canWrite('purchase')): ?><th><?= t('purchase.col.actions') ?></th><?php endif; ?>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($filtered as $o):
        $pct = (float)$o['qty'] > 0 ? min(100, (int)round((float)$o['received'] / (float)$o['qty'] * 100)) : 0;
      ?>
      <tr>
        <td><strong><?= e($o['code']) ?></strong></td>
        <td><?= e($o['partner_name']) ?></td>
        <td><?= e($o['item_name']) ?><br><small class="muted"><?= e($o['item_code']) ?></small></td>
        <td>
          <span class="progress"><span style="width:<?= $pct ?>%"></span></span>
          <small class="muted"><?= t('purchase.received_of', [
              'received' => $fmt->number((float)$o['received']),
              'qty' => $fmt->number((float)$o['qty']),
              'unit' => t('items.unit.' . $o['unit']),
          ]) ?></small>
        </td>
        <td class="num"><?= $fmt->money((float)$o['qty'] * (float)$o['unit_price']) ?></td>
        <td><?= View::statusBadge($o['status']) ?></td>
        <td><?= $fmt->date($o['due_date']) ?></td>
        <?php if (Auth::canWrite('purchase')): ?>
        <td>
          <?php if (in_array($o['status'], ['ordered', 'partially_received'], true)): ?>
          <form method="post" class="inline-form" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="receive">
            <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
            <label class="sr-only" for="receive-qty-<?= (int)$o['id'] ?>"><?= t('purchase.field.receive_qty') ?></label>
            <input type="number" name="receive_qty" id="receive-qty-<?= (int)$o['id'] ?>" step="0.01" min="0.01"
                   value="<?= e((string)max(0, (float)$o['qty'] - (float)$o['received'])) ?>" style="width:7rem">
            <label class="sr-only" for="receive-wh-<?= (int)$o['id'] ?>"><?= t('purchase.field.warehouse') ?></label>
            <select name="warehouse_id" id="receive-wh-<?= (int)$o['id'] ?>">
              <?php foreach ($warehouseList as $w): ?>
              <option value="<?= (int)$w['id'] ?>"><?= e($w['code']) ?></option>
              <?php endforeach; ?>
            </select>
            <button class="btn ghost" type="submit"><?= t('purchase.action.receive') ?></button>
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
