<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
requireLogin();
Auth::requirePage('production');

$errors = [];
$notice = null;
$reasons = ['flash', 'short_shot', 'dimension', 'burn', 'other'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    Auth::requireWrite('production');
    $orderId = (int)($_POST['order_id'] ?? 0);
    $good = max(0, (int)($_POST['good'] ?? 0));
    $scrap = max(0, (int)($_POST['scrap'] ?? 0));
    $reason = in_array($_POST['reason'] ?? '', $reasons, true) ? $_POST['reason'] : 'other';
    if ($orderId <= 0) {
        $errors[] = t('production.error.order');
    }
    if ($good === 0 && $scrap === 0) {
        $errors[] = t('production.error.qty');
    }
    if (!$errors) {
        $code = Data::recordProduction($db, $orderId, $good, $scrap, $reason);
        $notice = t('production.recorded', ['order' => $code, 'good' => $good, 'scrap' => $scrap]);
    }
}

$machines = Data::productionFloor($db);
$orders = array_values(array_filter(Data::orders($db), fn($o) => $o['status'] !== 'done'));
$recent = Data::recentProduction($db);

View::header('production.title', 'production');
View::help('production');
?>
<p class="muted"><?= t('production.subtitle') ?></p>
<p><a class="btn primary" href="/pdf.php?doc=shift"><?= t('pdf.action.shift') ?></a></p>
<?php if ($notice): ?>
<p class="notice success" data-toast="<?= e($notice) ?>"><?= e($notice) ?></p>
<?php endif; ?>
<?php foreach ($errors as $error): ?>
<p class="notice error"><?= $error ?></p>
<?php endforeach; ?>

<section class="kpi-grid">
  <?php foreach ($machines as $m):
    $pct = $m['order_qty'] ? min(100, (int)round($m['order_produced'] / $m['order_qty'] * 100)) : 0;
  ?>
  <article class="card">
    <h2><span class="dot st-<?= e($m['status']) ?>" aria-hidden="true"></span> <?= e($m['name']) ?> <?= View::statusBadge($m['status']) ?></h2>
    <?php if ($m['order_code']): ?>
    <p><span class="muted"><?= t('production.machine.order') ?>:</span> <strong><?= e($m['order_code']) ?></strong><br>
       <span class="muted"><?= t('production.machine.product') ?>:</span> <?= e($m['product_name']) ?><br>
       <span class="muted"><?= t('production.machine.tool') ?>:</span> <?= e($m['tool_code'] ?? '—') ?></p>
    <p class="muted"><?= t('production.machine.progress') ?></p>
    <span class="progress"><span style="width:<?= $pct ?>%"></span></span>
    <small class="muted"><?= $fmt->percent((float)$pct, 0) ?> · <?= $fmt->number((int)$m['order_produced']) ?> / <?= $fmt->number((int)$m['order_qty']) ?> <?= t('common.unit.pcs') ?></small>
    <?php else: ?>
    <p class="muted"><?= t('production.machine.no_order') ?></p>
    <?php endif; ?>
    <p class="muted">
      <?= t('production.machine.cycle') ?>: <?= $fmt->number((float)$m['cycle_time'], 1) ?> <?= t('production.unit.seconds') ?> ·
      <?= t('production.machine.shots') ?>: <?= $fmt->number((int)$m['shots_today']) ?> ·
      <?= t('production.machine.oee') ?>: <?= $fmt->percent((float)$m['oee']) ?>
    </p>
  </article>
  <?php endforeach; ?>
</section>

<section class="grid-2">
  <article class="card">
    <h2><?= t('production.record.title') ?></h2>
    <?php if (Auth::canWrite('production')): ?>
<form method="post" novalidate>
    <?= csrf_field() ?>
      <label><?= t('production.field.order') ?>
        <select name="order_id" required>
          <?php foreach ($orders as $o): ?>
          <option value="<?= (int)$o['id'] ?>"><?= e($o['code']) ?> · <?= e($o['product_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label><?= t('production.field.good') ?>
        <input type="number" name="good" min="0" value="100" required>
      </label>
      <label><?= t('production.field.scrap') ?>
        <input type="number" name="scrap" min="0" value="2" required>
      </label>
      <label><?= t('production.field.reason') ?>
        <select name="reason">
          <?php foreach ($reasons as $r): ?>
          <option value="<?= e($r) ?>"><?= t('common.scrap.reason.' . $r) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <button class="btn primary" type="submit"><?= t('production.action.record') ?></button>
    </form>
<?php endif; ?>
  </article>

  <article class="card table-card">
    <h2><?= t('production.recent.title') ?></h2>
    <?php if (!$recent): ?>
    <p class="muted"><?= t('production.recent.empty') ?></p>
    <?php else: ?>
    <table>
      <thead>
        <tr>
          <th><?= t('production.col.time') ?></th>
          <th><?= t('production.col.order') ?></th>
          <th class="num"><?= t('production.col.good') ?></th>
          <th class="num"><?= t('production.col.scrap') ?></th>
          <th><?= t('production.col.reason') ?></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($recent as $r): ?>
        <tr>
          <td><?= $fmt->dateTime($r['created_at']) ?></td>
          <td><strong><?= e($r['order_code']) ?></strong></td>
          <td class="num"><?= $fmt->number((int)$r['good']) ?></td>
          <td class="num"><?= $fmt->number((int)$r['scrap']) ?></td>
          <td><?= $r['scrap'] > 0 ? t('common.scrap.reason.' . $r['reason']) : '—' ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </article>
</section>
<?php View::footer(); ?>
