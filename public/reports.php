<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
requireLogin();
Auth::requirePage('reports');

$machineOee = Data::machineOee($db);
$history = Data::oeeHistory($db);
$downtime = Data::downtimeReasons($db);
$maxDowntime = $downtime ? max(array_column($downtime, 'minutes')) : 1;

if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . t('reports.export.filename') . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // BOM Excelhez
    fputcsv($out, [
        t('reports.col.machine'),
        t('reports.col.availability') . ' (%)',
        t('reports.col.performance') . ' (%)',
        t('reports.col.quality') . ' (%)',
        t('reports.col.oee') . ' (%)',
        t('reports.col.shots'),
    ], ';');
    foreach ($machineOee as $row) {
        fputcsv($out, [
            $row['name'],
            $fmt->number((float)$row['availability'], 1),
            $fmt->number((float)$row['performance'], 1),
            $fmt->number((float)$row['quality'], 1),
            $fmt->number((float)$row['oee'], 1),
            (int)$row['shots_today'],
        ], ';');
    }
    fclose($out);
    exit;
}

View::header('reports.title', 'reports');
?>
<p class="muted"><?= t('reports.note') ?></p>
<p><a class="btn primary" href="/oee.php"><?= t('common.nav.oee') ?></a></p>

<section class="card table-card">
  <h2><?= t('reports.oee.title') ?></h2>
  <table>
    <thead>
      <tr>
        <th><?= t('reports.col.machine') ?></th>
        <th class="num"><?= t('reports.col.availability') ?></th>
        <th class="num"><?= t('reports.col.performance') ?></th>
        <th class="num"><?= t('reports.col.quality') ?></th>
        <th class="num"><?= t('reports.col.oee') ?></th>
        <th class="num"><?= t('reports.col.shots') ?></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($machineOee as $row): ?>
      <tr>
        <td><strong><?= e($row['name']) ?></strong> <?= View::statusBadge($row['status']) ?></td>
        <td class="num"><?= $fmt->percent((float)$row['availability']) ?></td>
        <td class="num"><?= $fmt->percent((float)$row['performance']) ?></td>
        <td class="num"><?= $fmt->percent((float)$row['quality']) ?></td>
        <td class="num"><strong><?= $fmt->percent((float)$row['oee']) ?></strong></td>
        <td class="num"><?= $fmt->number((int)$row['shots_today']) ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <p><a class="btn primary" href="/reports.php?export=csv"><?= t('reports.export.action') ?></a>
  <a class="btn" href="/pdf.php?doc=oee"><?= t('pdf.action.oee') ?></a>
  <a class="btn" href="/pdf.php?doc=shift"><?= t('pdf.action.shift') ?></a></p>
</section>

<section class="grid-2">
  <article class="card">
    <h2><?= t('reports.trend.title') ?></h2>
    <div class="bars" role="img" aria-label="<?= t('reports.trend.title') ?>">
      <?php foreach ($history as $row): ?>
      <div class="bar-col">
        <span class="bar-value"><?= $fmt->percent((float)$row['oee'], 0) ?></span>
        <div class="bar" style="height:<?= max(4, (int)round((float)$row['oee'])) ?>%"></div>
        <span class="bar-label"><?= $fmt->date($row['day']) ?></span>
      </div>
      <?php endforeach; ?>
    </div>
  </article>

  <article class="card">
    <h2><?= t('reports.downtime.title') ?></h2>
    <ul class="pareto">
      <?php foreach ($downtime as $row): ?>
      <li>
        <span class="pareto-label"><?= t($row['reason_key']) ?></span>
        <span class="pareto-track"><span class="pareto-fill" style="width:<?= (int)round($row['minutes'] / $maxDowntime * 100) ?>%"></span></span>
        <span class="pareto-qty"><?= $fmt->number((int)$row['minutes']) ?> <?= t('reports.downtime.minutes') ?></span>
      </li>
      <?php endforeach; ?>
    </ul>
  </article>
</section>
<?php View::footer(); ?>
