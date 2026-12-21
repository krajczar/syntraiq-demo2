<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
requireLogin();
Auth::requirePage('quality');

$errors = [];
$notice = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    Auth::requireWrite('quality');
    $title = trim((string)($_POST['title'] ?? ''));
    $productId = (int)($_POST['product_id'] ?? 0) ?: null;
    $severity = in_array($_POST['severity'] ?? '', ['low', 'medium', 'high'], true) ? $_POST['severity'] : 'medium';
    $owner = trim((string)($_POST['owner'] ?? ''));
    $due = (string)($_POST['due_date'] ?? '');
    if ($title === '') {
        $errors[] = t('quality.capa.error.title');
    }
    if (!$errors) {
        $code = Data::createCapa($db, $title, $productId, $severity, $owner, $due ?: null);
        $notice = t('quality.capa.created', ['code' => $code]);
    }
}

$measurements = Data::measurements($db);
$capa = Data::capaTickets($db);
$scrap = Data::scrapPareto($db);
$products = Data::products($db);
$totalScrap = array_sum(array_column($scrap, 'qty'));
$maxScrap = $scrap ? max(array_column($scrap, 'qty')) : 1;
$pass = count(array_filter($measurements, fn($m) => $m['result'] === 'pass'));
$passRate = $measurements ? $pass / count($measurements) * 100 : 100;
$openCapa = count(array_filter($capa, fn($c) => $c['status'] !== 'closed'));

// SPC: falvastagság mérések
$spc = array_values(array_filter($measurements, fn($m) => $m['characteristic'] === 'wall_thickness'));
$values = array_map(fn($m) => (float)$m['measured'], $spc);
$avg = $values ? array_sum($values) / count($values) : 0;
$min = $values ? min($values) : 0;
$max = $values ? max($values) : 0;
$nominal = $spc ? (float)$spc[0]['nominal'] : 0;
$tolerance = $spc ? (float)$spc[0]['tolerance'] : 0;
$sd = 0;
if (count($values) > 1) {
    $sd = sqrt(array_sum(array_map(fn($v) => ($v - $avg) ** 2, $values)) / (count($values) - 1));
}
$cp = $sd > 0 ? (2 * $tolerance) / (6 * $sd) : 0;

View::header('quality.title', 'quality');
?>
<?php if ($notice): ?>
<p class="notice success" data-toast="<?= e($notice) ?>"><?= e($notice) ?></p>
<?php endif; ?>
<?php foreach ($errors as $error): ?>
<p class="notice error"><?= $error ?></p>
<?php endforeach; ?>

<p><a class="btn primary" href="/pdf.php?doc=certificate"><?= t('pdf.action.certificate') ?></a></p>

<section class="kpi-grid">
  <article class="card kpi">
    <span class="kpi-label"><?= t('quality.kpi.measurements') ?></span>
    <span class="kpi-value"><?= $fmt->number(count($measurements)) ?></span>
  </article>
  <article class="card kpi">
    <span class="kpi-label"><?= t('quality.kpi.pass_rate') ?></span>
    <span class="kpi-value"><?= $fmt->percent($passRate) ?></span>
  </article>
  <article class="card kpi">
    <span class="kpi-label"><?= t('quality.kpi.open_capa') ?></span>
    <span class="kpi-value"><?= $fmt->number($openCapa) ?></span>
  </article>
  <article class="card kpi">
    <span class="kpi-label"><?= t('quality.kpi.scrap') ?></span>
    <span class="kpi-value"><?= $fmt->number((int)$totalScrap) ?> <?= t('common.unit.pcs') ?></span>
  </article>
</section>

<section class="grid-2">
  <article class="card">
    <h2><?= t('quality.spc.title', ['characteristic' => t('quality.char.wall_thickness')]) ?></h2>
    <div class="bars" role="img" aria-label="<?= t('quality.spc.title', ['characteristic' => t('quality.char.wall_thickness')]) ?>">
      <?php foreach ($spc as $m):
        $lo = $nominal - $tolerance * 1.6;
        $hi = $nominal + $tolerance * 1.6;
        $h = $hi > $lo ? max(4, min(100, (int)round(((float)$m['measured'] - $lo) / ($hi - $lo) * 100))) : 50;
      ?>
      <div class="bar-col">
        <span class="bar-value"><?= $fmt->number((float)$m['measured'], 2) ?></span>
        <div class="bar<?= $m['result'] === 'fail' ? ' bar-fail' : '' ?>" style="height:<?= $h ?>%"></div>
      </div>
      <?php endforeach; ?>
    </div>
    <p class="muted">
      <?= t('quality.spc.nominal') ?>: <?= $fmt->number($nominal, 2) ?> ± <?= $fmt->number($tolerance, 2) ?> ·
      <?= t('quality.spc.average') ?>: <?= $fmt->number($avg, 3) ?> ·
      <?= t('quality.spc.min') ?>: <?= $fmt->number($min, 2) ?> ·
      <?= t('quality.spc.max') ?>: <?= $fmt->number($max, 2) ?> ·
      <?= t('quality.spc.cp') ?>: <?= $fmt->number($cp, 2) ?>
    </p>
  </article>

  <article class="card">
    <h2><?= t('quality.scrap.title') ?></h2>
    <ul class="pareto">
      <?php foreach ($scrap as $row): ?>
      <li>
        <span class="pareto-label"><?= t($row['reason_key']) ?></span>
        <span class="pareto-track"><span class="pareto-fill" style="width:<?= (int)round($row['qty'] / $maxScrap * 100) ?>%"></span></span>
        <span class="pareto-qty"><?= $fmt->number((int)$row['qty']) ?> <?= t('common.unit.pcs') ?>
          <small class="muted">(<?= t('quality.scrap.share') ?>: <?= $fmt->percent($totalScrap ? $row['qty'] / $totalScrap * 100 : 0, 0) ?>)</small>
        </span>
      </li>
      <?php endforeach; ?>
    </ul>
  </article>
</section>

<section class="card table-card">
  <h2><?= t('quality.measurements.title') ?></h2>
  <table>
    <thead>
      <tr>
        <th><?= t('quality.col.time') ?></th>
        <th><?= t('quality.col.product') ?></th>
        <th><?= t('quality.col.characteristic') ?></th>
        <th class="num"><?= t('quality.col.nominal') ?></th>
        <th class="num"><?= t('quality.col.measured') ?></th>
        <th><?= t('quality.col.result') ?></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach (array_slice($measurements, 0, 12) as $m): ?>
      <tr>
        <td><?= $fmt->dateTime($m['measured_at']) ?></td>
        <td><?= e($m['product_name']) ?></td>
        <td><?= t('quality.char.' . $m['characteristic']) ?></td>
        <td class="num"><?= $fmt->number((float)$m['nominal'], 2) ?> ± <?= $fmt->number((float)$m['tolerance'], 2) ?></td>
        <td class="num"><?= $fmt->number((float)$m['measured'], 2) ?></td>
        <td><span class="badge <?= $m['result'] === 'pass' ? 'st-done' : 'st-maintenance' ?>"><?= t('quality.result.' . $m['result']) ?></span></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>

<section class="grid-2">
  <article class="card">
    <h2><?= t('quality.capa.new') ?></h2>
    <?php if (Auth::canWrite('quality')): ?>
<form method="post" novalidate>
    <?= csrf_field() ?>
      <label><?= t('quality.capa.field.title') ?>
        <input type="text" name="title" required>
      </label>
      <label><?= t('quality.capa.field.product') ?>
        <select name="product_id">
          <?php foreach ($products as $p): ?>
          <option value="<?= (int)$p['id'] ?>"><?= e($p['name']) ?> (<?= e($p['code']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </label>
      <label><?= t('quality.capa.field.severity') ?>
        <select name="severity">
          <option value="low"><?= t('quality.severity.low') ?></option>
          <option value="medium" selected><?= t('quality.severity.medium') ?></option>
          <option value="high"><?= t('quality.severity.high') ?></option>
        </select>
      </label>
      <label><?= t('quality.capa.field.owner') ?>
        <input type="text" name="owner">
      </label>
      <label><?= t('quality.capa.field.due') ?>
        <input type="date" name="due_date" value="<?= date('Y-m-d', strtotime('+14 days')) ?>">
      </label>
      <button class="btn primary" type="submit"><?= t('quality.capa.action.create') ?></button>
    </form>
<?php endif; ?>
  </article>

  <article class="card table-card">
    <h2><?= t('quality.capa.title') ?></h2>
    <table>
      <thead>
        <tr>
          <th><?= t('quality.capa.col.code') ?></th>
          <th><?= t('quality.capa.col.title') ?></th>
          <th><?= t('quality.capa.col.severity') ?></th>
          <th><?= t('quality.capa.col.owner') ?></th>
          <th><?= t('quality.capa.col.due') ?></th>
          <th><?= t('quality.capa.col.status') ?></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($capa as $c): ?>
        <tr>
          <td><strong><?= e($c['code']) ?></strong></td>
          <td><?= e($c['title']) ?><br><small class="muted"><?= e($c['product_name'] ?? '—') ?></small></td>
          <td><?= t('quality.severity.' . $c['severity']) ?></td>
          <td><?= e($c['owner'] ?: '—') ?></td>
          <td><?= $fmt->date($c['due_date']) ?></td>
          <td><?= View::statusBadge($c['status']) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </article>
</section>
<?php View::footer(); ?>
