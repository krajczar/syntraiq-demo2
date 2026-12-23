<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
requireLogin();
Auth::requirePage('orders');

$products = Data::products($db);
$machineList = Data::machines($db);
$orderStatuses = ['planned', 'in_progress', 'done', 'cancelled'];
$errors = [];
$created = null;
$notice = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    Auth::requireWrite('orders');
    if (($_POST['action'] ?? '') === 'assign') {
        $orderId = (int)($_POST['order_id'] ?? 0);
        $machineId = (int)($_POST['machine_id'] ?? 0) ?: null;
        $status = in_array($_POST['status'] ?? '', $orderStatuses, true) ? $_POST['status'] : 'planned';
        $code = $orderId > 0 ? Data::updateOrderAssignment($db, $orderId, $machineId, $status) : null;
        if ($code !== null) {
            $notice = t('orders.assigned', ['code' => $code]);
        }
    } else {
    $productId = (int)($_POST['product_id'] ?? 0);
    $qty = (int)($_POST['qty'] ?? 0);
    $due = (string)($_POST['due_date'] ?? '');
    $priority = in_array($_POST['priority'] ?? '', ['low', 'normal', 'high'], true) ? $_POST['priority'] : 'normal';
    if ($productId <= 0) {
        $errors[] = t('orders.error.product');
    }
    if ($qty < 1 || $qty > 1000000) {
        $errors[] = t('orders.error.qty');
    }
    if (!DateTimeImmutable::createFromFormat('Y-m-d', $due)) {
        $errors[] = t('orders.error.due');
    }
    if (!$errors) {
        $created = Data::createOrder($db, $productId, $qty, $due, $priority);
    }
    }
}
$orders = Data::orders($db);

View::header('orders.title', 'orders');
View::help('orders');
?>
<?php if ($notice): ?>
<p class="notice success" data-toast="<?= e($notice) ?>"><?= e($notice) ?></p>
<?php endif; ?>
<?php if ($created): ?>
<p class="notice success" data-toast="<?= t('orders.created', ['code' => $created]) ?>"><?= t('orders.created', ['code' => $created]) ?></p>
<?php endif; ?>
<?php foreach ($errors as $error): ?>
<p class="notice error"><?= $error ?></p>
<?php endforeach; ?>

<section class="grid-orders">
  <article class="card">
    <h2><?= t('orders.new.title') ?></h2>
    <?php if (Auth::canWrite('orders')): ?>
<form method="post" id="orderForm" novalidate>
    <?= csrf_field() ?>
      <label><?= t('orders.field.product') ?>
        <select name="product_id" id="productSelect" required>
          <?php foreach ($products as $p): ?>
          <option value="<?= (int)$p['id'] ?>"><?= e($p['name']) ?> (<?= e($p['code']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </label>
      <label><?= t('orders.field.qty') ?>
        <input type="number" name="qty" id="qtyInput" min="1" max="1000000" value="1000" required>
      </label>
      <label><?= t('orders.field.due') ?>
        <input type="date" name="due_date" id="dueInput" value="<?= date('Y-m-d', strtotime('+7 days')) ?>" required>
      </label>
      <label><?= t('orders.field.priority') ?>
        <select name="priority" id="prioritySelect">
          <option value="low"><?= t('common.priority.low') ?></option>
          <option value="normal" selected><?= t('common.priority.normal') ?></option>
          <option value="high"><?= t('common.priority.high') ?></option>
        </select>
      </label>
      <p class="summary muted" id="orderSummary"
         data-template="<?= e(t('orders.summary', ['qty' => '{qty}', 'due' => '{due}'])) ?>"></p>
      <button class="btn primary" type="submit"><?= t('orders.action.create') ?></button>
    </form>
<?php endif; ?>
  </article>

  <article class="card table-card">
    <table>
      <thead>
        <tr>
          <th><?= t('orders.col.code') ?></th>
          <th><?= t('orders.col.product') ?></th>
          <th class="num"><?= t('orders.col.qty') ?></th>
          <th><?= t('orders.col.progress') ?></th>
          <th><?= t('orders.col.machine') ?></th>
          <th><?= t('orders.col.status') ?></th>
          <th><?= t('orders.col.due') ?></th>
          <th><?= t('orders.col.forecast') ?></th>
          <?php if (Auth::canWrite('orders')): ?><th><?= t('orders.col.actions') ?></th><?php endif; ?>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($orders as $o):
          $pct = $o['qty'] > 0 ? min(100, (int)round($o['produced'] / $o['qty'] * 100)) : 0;
          // Befejezési előrejelzés: hátralévő darab / (fészekszám × 3600 / ciklusidő).
          // Futó gépnél a gép tényleges ciklusideje, egyébként a termék névleges
          // ciklusideje a kiindulás; folyamatos termelést feltételez.
          $remainingQty = max(0, (int)$o['qty'] - (int)$o['produced']);
          $cycle = ($o['machine_status'] ?? '') === 'running' && (float)($o['machine_cycle_time'] ?? 0) > 0
              ? (float)$o['machine_cycle_time'] : (float)($o['nominal_cycle_time'] ?? 0);
          $cavities = max(1, (int)($o['product_cavities'] ?? 1));
          $ratePerHour = $cycle > 0 ? $cavities * 3600 / $cycle : 0;
          $hoursLeft = $ratePerHour > 0 ? $remainingQty / $ratePerHour : null;
          $eta = $hoursLeft !== null ? (new DateTimeImmutable())->modify('+' . (int)ceil($hoursLeft * 60) . ' minutes') : null;
          $dueEnd = (new DateTimeImmutable($o['due_date']))->setTime(23, 59, 59);
          if ($o['status'] === 'done' || $remainingQty === 0) {
              $risk = 'done';
          } elseif ($eta === null) {
              $risk = 'unknown';
          } elseif ($eta > $dueEnd) {
              $risk = 'late';
          } elseif ($eta > $dueEnd->modify('-24 hours')) {
              $risk = 'at_risk';
          } else {
              $risk = 'on_track';
          }
        ?>
        <tr>
          <td><strong><?= e($o['code']) ?></strong></td>
          <td><?= e($o['product_name']) ?></td>
          <td class="num"><?= $fmt->number((int)$o['qty']) ?></td>
          <td>
            <span class="progress"><span style="width:<?= $pct ?>%"></span></span>
            <small class="muted"><?= $fmt->percent((float)$pct, 0) ?> · <?= t('orders.remaining', ['count' => max(0, (int)$o['qty'] - (int)$o['produced'])]) ?></small>
          </td>
          <td><?= e($o['machine_name'] ?? '—') ?></td>
          <td><?= View::statusBadge($o['status']) ?></td>
          <td><?= $fmt->date($o['due_date']) ?></td>
          <td>
            <span class="badge risk-<?= $risk ?>"><?= t('orders.forecast.' . $risk) ?></span>
            <?php if ($eta !== null && $risk !== 'done'): ?>
            <small class="muted"><?= t('orders.forecast.eta', ['time' => $fmt->dateTime($eta->format('Y-m-d H:i:s')), 'hours' => $fmt->number($hoursLeft, 1)]) ?></small>
            <?php endif; ?>
          </td>
          <?php if (Auth::canWrite('orders')): ?>
          <td>
            <form method="post" class="inline-form" novalidate>
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="assign">
              <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
              <label class="sr-only" for="machine-<?= (int)$o['id'] ?>"><?= t('orders.field.machine') ?></label>
              <select name="machine_id" id="machine-<?= (int)$o['id'] ?>">
                <option value=""><?= t('orders.field.no_machine') ?></option>
                <?php foreach ($machineList as $mach): ?>
                <option value="<?= (int)$mach['id'] ?>"<?= (int)($o['machine_id'] ?? 0) === (int)$mach['id'] ? ' selected' : '' ?>><?= e($mach['name']) ?></option>
                <?php endforeach; ?>
              </select>
              <label class="sr-only" for="status-<?= (int)$o['id'] ?>"><?= t('orders.col.status') ?></label>
              <select name="status" id="status-<?= (int)$o['id'] ?>">
                <?php foreach ($orderStatuses as $st): ?>
                <option value="<?= e($st) ?>"<?= $o['status'] === $st ? ' selected' : '' ?>><?= t('common.status.' . $st) ?></option>
                <?php endforeach; ?>
              </select>
              <button class="btn ghost" type="submit"><?= t('common.action.save') ?></button>
            </form>
          </td>
          <?php endif; ?>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </article>
</section>
<?php View::footer(); ?>
