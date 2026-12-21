<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
requireLogin();
Auth::requirePage('dashboard');

$machines = Data::machines($db);
$orders = Data::orders($db);
$alerts = Data::alerts($db);
$oeeHistory = Data::oeeHistory($db);
$scrap = Data::scrapPareto($db);

$running = count(array_filter($machines, fn($m) => $m['status'] === 'running'));
$avgOee = $machines ? array_sum(array_column($machines, 'oee')) / count($machines) : 0;
$inProgress = count(array_filter($orders, fn($o) => $o['status'] === 'in_progress'));
$scrapRate = 2.4;
$maxScrap = $scrap ? max(array_column($scrap, 'qty')) : 1;

View::header('dashboard.title', 'dashboard');
View::help('dashboard');
?>
<section class="kpi-grid">
  <article class="card kpi">
    <span class="kpi-label"><?= t('dashboard.kpi.oee') ?></span>
    <span class="kpi-value"><?= $fmt->percent((float)$avgOee) ?></span>
    <div class="ring" style="--p:<?= (int)round($avgOee) ?>"><span><?= $fmt->percent((float)$avgOee, 0) ?></span></div>
  </article>
  <article class="card kpi">
    <span class="kpi-label"><?= t('dashboard.kpi.running') ?></span>
    <span class="kpi-value"><?= $running ?> / <?= count($machines) ?></span>
    <span class="kpi-sub"><?= t('dashboard.running_of', ['count' => $running]) ?></span>
  </article>
  <article class="card kpi">
    <span class="kpi-label"><?= t('dashboard.kpi.orders') ?></span>
    <span class="kpi-value"><?= $inProgress ?></span>
  </article>
  <article class="card kpi">
    <span class="kpi-label"><?= t('dashboard.kpi.scrap') ?></span>
    <span class="kpi-value"><?= $fmt->percent($scrapRate) ?></span>
  </article>
</section>

<section class="grid-2">
  <article class="card">
    <h2><?= t('dashboard.machines.title') ?></h2>
    <ul class="machine-list">
      <?php foreach ($machines as $m): ?>
      <li>
        <span class="dot st-<?= e($m['status']) ?>" aria-hidden="true"></span>
        <span class="machine-name"><?= e($m['name']) ?></span>
        <?= View::statusBadge($m['status']) ?>
        <span class="muted"><?= $m['order_code'] ? e($m['order_code']) . ' · ' . e($m['product_name']) : t('dashboard.machines.no_order') ?></span>
        <span class="oee"><?= $fmt->percent((float)$m['oee']) ?></span>
      </li>
      <?php endforeach; ?>
    </ul>
  </article>

  <article class="card">
    <h2><?= t('dashboard.alerts.title') ?></h2>
    <?php if (!$alerts): ?>
      <p class="muted"><?= t('dashboard.alerts.empty') ?></p>
    <?php else: ?>
    <ul class="alert-list">
      <?php foreach ($alerts as $a): ?>
      <li>
        <span><?= t($a['message_key'], ['machine' => $a['machine_name'] ?? '—']) ?></span>
        <time class="muted"><?= $fmt->dateTime($a['created_at']) ?></time>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </article>
</section>

<section class="grid-2">
  <article class="card">
    <h2><?= t('dashboard.oee.title') ?></h2>
    <div class="bars" role="img" aria-label="<?= t('dashboard.oee.title') ?>">
      <?php foreach ($oeeHistory as $row): ?>
      <div class="bar-col">
        <span class="bar-value"><?= $fmt->percent((float)$row['oee'], 0) ?></span>
        <div class="bar" style="height:<?= max(4, (int)round((float)$row['oee'])) ?>%"></div>
        <span class="bar-label"><?= $fmt->date($row['day']) ?></span>
      </div>
      <?php endforeach; ?>
    </div>
  </article>

  <article class="card">
    <h2><?= t('dashboard.scrap.title') ?></h2>
    <ul class="pareto">
      <?php foreach ($scrap as $row): ?>
      <li>
        <span class="pareto-label"><?= t($row['reason_key']) ?></span>
        <span class="pareto-track"><span class="pareto-fill" style="width:<?= (int)round($row['qty'] / $maxScrap * 100) ?>%"></span></span>
        <span class="pareto-qty"><?= $fmt->number((int)$row['qty']) ?> <?= t('common.unit.pcs') ?></span>
      </li>
      <?php endforeach; ?>
    </ul>
  </article>
</section>

<p class="muted"><?= t('dashboard.updated', ['time' => $fmt->dateTime(date('Y-m-d H:i:s'))]) ?></p>
<?php View::footer(); ?>
