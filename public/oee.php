<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
require APP_ROOT . '/src/CleanExtensions.php';
require APP_ROOT . '/src/Oee.php';
$user = requireLogin();
Auth::requirePage('oee');

/**
 * OEE veszteségbontás és élő Cpk (2026-12-24).
 * Származtatott információ a telemetriából, gyártási rögzítésből,
 * állásidő-eseményekből és mérésekből. Állásidő rögzítése:
 * admin/operator/maintenance írási jog, CSRF-védelemmel.
 * A képleteket és korlátokat az src/Oee.php dokumentálja,
 * a felület őszintén jelzi a becsléseket és hiányzó adatokat.
 */
$errors = [];
$notice = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    Auth::requireWrite('oee');
    if (($_POST['action'] ?? '') === 'downtime') {
        $error = Oee::recordDowntime(
            $db,
            (int)($_POST['machine_id'] ?? 0),
            (string)($_POST['category'] ?? ''),
            (int)($_POST['minutes'] ?? 0),
            (string)($_POST['note'] ?? ''),
            (string)($user['display_name'] ?? '')
        );
        if ($error !== null) {
            $errors[] = t($error);
        } else {
            $notice = t('oee.downtime.saved');
        }
    }
}

$period = (string)($_GET['period'] ?? 'day');
if (!isset(Oee::PERIODS[$period])) {
    $period = 'day';
}
$data = Oee::breakdown($db, $period);
$total = $data['total'];
$capability = Oee::capability($db);
$canWrite = Auth::canWrite('oee');

$lossKeys = ['breakdown', 'setup', 'minor_stop', 'speed',
             'scrap_process', 'scrap_startup'];
$pareto = [];
foreach ($lossKeys as $key) {
    $pareto[] = ['key' => $key, 'minutes' => (float)$total['loss_' . $key]];
}
usort($pareto, fn(array $a, array $b): int => $b['minutes'] <=> $a['minutes']);
$lossTotal = array_sum(array_column($pareto, 'minutes'));
$maxLoss = $pareto ? max(array_column($pareto, 'minutes')) : 0.0;

$pct = fn(?float $ratio): string => $ratio === null
    ? '—' : $fmt->percent($ratio * 100);
$num = fn(?float $value, int $decimals = 2): string => $value === null
    ? '—' : $fmt->number($value, $decimals);
$charLabel = fn(string $char): string => in_array(
    $char, ['wall_thickness', 'outer_diameter', 'weight'], true)
    ? t('oee.char.' . $char) : $char;

View::header('oee.title', 'oee');
View::help('oee');
?>
<p class="muted"><?= t('oee.note') ?></p>
<?php if ($notice): ?>
<p class="notice success" data-toast="<?= e($notice) ?>"><?= e($notice) ?></p>
<?php endif; ?>
<?php foreach ($errors as $error): ?>
<p class="notice error"><?= e($error) ?></p>
<?php endforeach; ?>

<form method="get" class="toolbar" action="/oee.php">
  <select name="period" aria-label="<?= t('oee.period.show') ?>">
    <?php foreach (array_keys(Oee::PERIODS) as $key): ?>
    <option value="<?= e($key) ?>"<?= $key === $period ? ' selected' : '' ?>>
      <?= t('oee.period.' . $key) ?></option>
    <?php endforeach; ?>
  </select>
  <button class="btn primary" type="submit"><?= t('oee.period.show') ?></button>
  <span class="muted"><?= t('oee.period.range', [
      'from' => $fmt->dateTime($data['from']),
      'to' => $fmt->dateTime($data['to']),
  ]) ?></span>
</form>

<section class="kpi-grid">
  <article class="card kpi">
    <span class="kpi-label"><?= t('oee.kpi.availability') ?></span>
    <span class="kpi-value"><?= $pct($total['availability']) ?></span>
  </article>
  <article class="card kpi">
    <span class="kpi-label"><?= t('oee.kpi.performance') ?></span>
    <span class="kpi-value"><?= $pct($total['performance']) ?></span>
  </article>
  <article class="card kpi">
    <span class="kpi-label"><?= t('oee.kpi.quality') ?></span>
    <span class="kpi-value"><?= $pct($total['quality']) ?></span>
  </article>
  <article class="card kpi">
    <span class="kpi-label"><?= t('oee.kpi.oee') ?></span>
    <span class="kpi-value"><?= $pct($total['oee']) ?></span>
    <?php if ($total['machines_included'] < $total['machines_total']): ?>
    <span class="kpi-sub"><?= t('oee.total.note', [
        'included' => $total['machines_included'],
        'all' => $total['machines_total'],
    ]) ?></span>
    <?php endif; ?>
  </article>
</section>

<section class="card table-card">
  <h2><?= t('oee.machines.title') ?></h2>
  <table>
    <thead>
      <tr>
        <th><?= t('oee.col.machine') ?></th>
        <th class="num"><?= t('oee.col.availability') ?></th>
        <th class="num"><?= t('oee.col.performance') ?></th>
        <th class="num"><?= t('oee.col.quality') ?></th>
        <th class="num"><?= t('oee.col.oee') ?></th>
        <th><?= t('oee.col.biggest_loss') ?></th>
        <th class="num"><?= t('oee.col.good') ?></th>
        <th class="num"><?= t('oee.col.scrap') ?></th>
        <th class="num"><?= t('oee.col.andon') ?></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($data['machines'] as $row): ?>
      <?php
        $biggest = null;
        foreach ($lossKeys as $key) {
            if ($row['loss_' . $key] === null) {
                continue;
            }
            if ($biggest === null
                || $row['loss_' . $key] > $row['loss_' . $biggest]) {
                $biggest = $key;
            }
        }
      ?>
      <tr>
        <td><strong><?= e($row['machine_name']) ?></strong>
          <?= View::statusBadge($row['status']) ?><br>
          <span class="muted"><?= t('oee.source.' . $row['count_source']) ?></span></td>
        <td class="num"><?= $pct($row['availability']) ?></td>
        <td class="num"><?= $pct($row['performance']) ?></td>
        <td class="num"><?= $pct($row['quality']) ?></td>
        <td class="num"><strong><?= $pct($row['oee']) ?></strong></td>
        <td><?= t('oee.loss.' . $biggest) ?>
          (<?= t('oee.pareto.minutes', ['minutes' => $fmt->number($row['loss_' . $biggest])]) ?>)</td>
        <td class="num"><?= $fmt->number((int)$row['good']) ?></td>
        <td class="num"><?= $fmt->number((int)($row['scrap_process'] + $row['scrap_startup'])) ?></td>
        <td class="num"><?= $fmt->number((int)$row['andon_calls']) ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>

<section class="card">
  <h2><?= t('oee.pareto.title') ?></h2>
  <ul class="pareto">
    <?php $cumulative = 0.0; ?>
    <?php foreach ($pareto as $row): ?>
    <?php $cumulative += $row['minutes']; ?>
    <li>
      <span class="pareto-label"><?= t('oee.loss.' . $row['key']) ?></span>
      <span class="pareto-track"><span class="pareto-fill"
        style="width:<?= $maxLoss > 0 ? (int)round($row['minutes'] / $maxLoss * 100) : 0 ?>%"></span></span>
      <span class="pareto-qty"><?= t('oee.pareto.minutes',
          ['minutes' => $fmt->number($row['minutes'])]) ?></span>
      <span class="muted"><?= t('oee.pareto.share', [
          'percent' => $total['planned_minutes'] > 0
              ? $fmt->number($row['minutes'] / $total['planned_minutes'] * 100, 1) : '0',
      ]) ?> · <?= t('oee.pareto.cumulative', [
          'percent' => $lossTotal > 0
              ? $fmt->number($cumulative / $lossTotal * 100, 1) : '0',
      ]) ?></span>
    </li>
    <?php endforeach; ?>
  </ul>
</section>

<section class="card table-card">
  <h2><?= t('oee.detail.title') ?></h2>
  <table>
    <thead>
      <tr>
        <th><?= t('oee.col.machine') ?></th>
        <th class="num"><?= t('oee.detail.planned') ?></th>
        <?php foreach ($lossKeys as $key): ?>
        <th class="num"><?= t('oee.loss.' . $key) ?></th>
        <?php endforeach; ?>
        <th class="num"><?= t('oee.loss.valuable') ?></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($data['machines'] as $row): ?>
      <tr>
        <td><strong><?= e($row['machine_name']) ?></strong></td>
        <td class="num"><?= $fmt->number($row['planned_minutes']) ?></td>
        <?php foreach ($lossKeys as $key): ?>
        <td class="num"><?= $row['loss_' . $key] === null
            ? '—' : $fmt->number($row['loss_' . $key]) ?></td>
        <?php endforeach; ?>
        <td class="num"><strong><?= $row['valuable_minutes'] === null
            ? '—' : $fmt->number($row['valuable_minutes']) ?></strong></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>

<section class="card">
  <h2><?= t('oee.assumptions.title') ?></h2>
  <ul>
    <li><?= t('oee.assumptions.planned') ?></li>
    <li><?= t('oee.assumptions.ideal') ?></li>
    <li><?= t('oee.assumptions.downtime') ?></li>
    <li><?= t('oee.assumptions.startup') ?></li>
    <?php foreach ($data['machines'] as $row): ?>
    <?php if ($row['capped']): ?>
    <li><?= t('oee.assumptions.capped', ['machine' => $row['machine_name']]) ?></li>
    <?php endif; ?>
    <?php endforeach; ?>
  </ul>
</section>

<?php if ($canWrite): ?>
<section class="card">
  <h2><?= t('oee.downtime.title') ?></h2>
  <form method="post" action="/oee.php?period=<?= e($period) ?>" class="form-grid">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="downtime">
    <label><?= t('oee.downtime.machine') ?>
      <select name="machine_id" required>
        <?php foreach ($data['machines'] as $row): ?>
        <option value="<?= (int)$row['machine_id'] ?>"><?= e($row['machine_name']) ?></option>
        <?php endforeach; ?>
      </select></label>
    <label><?= t('oee.downtime.category') ?>
      <select name="category" required>
        <?php foreach (Oee::DOWNTIME_CATEGORIES as $category): ?>
        <option value="<?= e($category) ?>"><?= t('oee.loss.' . $category) ?></option>
        <?php endforeach; ?>
      </select></label>
    <label><?= t('oee.downtime.minutes') ?>
      <input type="number" name="minutes" min="1" max="10080" step="1" required></label>
    <label><?= t('oee.downtime.note') ?>
      <input type="text" name="note" maxlength="300"></label>
    <div class="form-actions">
      <button class="btn primary" type="submit"><?= t('oee.downtime.save') ?></button>
    </div>
  </form>
</section>
<?php endif; ?>

<section class="card table-card">
  <h2><?= t('oee.downtime.recent') ?></h2>
  <?php $recent = Oee::recentDowntime($db); ?>
  <?php if (!$recent): ?>
  <p class="muted"><?= t('oee.downtime.empty') ?></p>
  <?php else: ?>
  <table>
    <thead>
      <tr>
        <th><?= t('oee.downtime.col.when') ?></th>
        <th><?= t('oee.downtime.machine') ?></th>
        <th><?= t('oee.downtime.category') ?></th>
        <th class="num"><?= t('oee.downtime.minutes') ?></th>
        <th><?= t('oee.downtime.note') ?></th>
        <th><?= t('oee.downtime.col.by') ?></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($recent as $event): ?>
      <tr>
        <td><?= $fmt->dateTime($event['started_at']) ?></td>
        <td><?= e($event['machine_name']) ?></td>
        <td><?= t('oee.loss.' . $event['category']) ?></td>
        <td class="num"><?= $fmt->number((int)$event['minutes']) ?></td>
        <td><?= e($event['note']) ?></td>
        <td><?= e($event['created_by']) ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</section>

<section class="card table-card" id="cpk">
  <h2><?= t('oee.cpk.title') ?></h2>
  <p class="muted"><?= t('oee.cpk.note') ?>
    <a href="/cleanroom-extensions.php"><?= t('oee.cpk.spc_link') ?></a></p>

  <h3><?= t('oee.cpk.measurements.title') ?></h3>
  <?php if (!$capability['measurements']): ?>
  <p class="muted"><?= t('oee.cpk.empty') ?></p>
  <?php else: ?>
  <table>
    <thead>
      <tr>
        <th><?= t('oee.cpk.col.subject') ?></th>
        <th class="num"><?= t('oee.cpk.col.n') ?></th>
        <th class="num"><?= t('oee.cpk.col.mean') ?></th>
        <th class="num"><?= t('oee.cpk.col.spec') ?></th>
        <th class="num">Cp</th>
        <th class="num">Cpk</th>
        <th class="num">Pp</th>
        <th class="num">Ppk</th>
        <th><?= t('oee.cpk.col.band') ?></th>
        <th class="num"><?= t('oee.cpk.col.trend') ?></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($capability['measurements'] as $row): ?>
      <tr>
        <td><strong><?= e($row['product_code']) ?></strong>
          <?= e($row['product_name']) ?> · <?= e($charLabel($row['characteristic'])) ?>
          <?php if ($row['alert']): ?><br><span class="badge st-maintenance">
            <?= t('oee.cpk.alert') ?></span><?php endif; ?>
          <?php if ($row['few_data']): ?><br><span class="muted">
            <?= t('oee.cpk.few_data') ?></span><?php endif; ?></td>
        <td class="num"><?= $fmt->number($row['n']) ?></td>
        <td class="num"><?= $num($row['mean'], 3) ?></td>
        <td class="num"><?= $num($row['nominal'], 2) ?> ± <?= $num($row['tolerance'], 2) ?></td>
        <td class="num"><?= $num($row['cp']) ?></td>
        <td class="num"><strong><?= $num($row['cpk']) ?></strong></td>
        <td class="num"><?= $num($row['pp']) ?></td>
        <td class="num"><?= $num($row['ppk']) ?></td>
        <td><?= $row['band'] ? t('oee.cpk.band.' . $row['band']) : '—' ?></td>
        <td class="num"><?= $row['trend'] === null ? '—'
            : ($row['trend'] >= 0 ? '+' : '') . $fmt->number($row['trend'], 2) ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <h3><?= t('oee.cpk.cycle.title') ?></h3>
  <p class="muted"><?= t('oee.cpk.cycle.note') ?></p>
  <table>
    <thead>
      <tr>
        <th><?= t('oee.cpk.col.machine') ?></th>
        <th class="num"><?= t('oee.cpk.col.n') ?></th>
        <th class="num"><?= t('oee.cpk.col.mean') ?> (s)</th>
        <th class="num"><?= t('oee.cpk.col.spec') ?> (s)</th>
        <th class="num">Cp</th>
        <th class="num">Cpk</th>
        <th class="num">Pp</th>
        <th class="num">Ppk</th>
        <th><?= t('oee.cpk.col.band') ?></th>
        <th class="num"><?= t('oee.cpk.col.trend') ?></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($capability['cycle_times'] as $row): ?>
      <tr>
        <td><strong><?= e($row['machine_name']) ?></strong>
          <?php if ($row['product_name']): ?>
          <span class="muted"><?= e($row['product_name']) ?></span><?php endif; ?>
          <?php if ($row['alert']): ?><br><span class="badge st-maintenance">
            <?= t('oee.cpk.alert') ?></span><?php endif; ?>
          <?php if ($row['few_data']): ?><br><span class="muted">
            <?= t('oee.cpk.few_data') ?></span><?php endif; ?></td>
        <td class="num"><?= $fmt->number($row['n']) ?></td>
        <td class="num"><?= $num($row['mean'], 2) ?></td>
        <td class="num"><?= $num($row['nominal'], 1) ?> ± <?= $num($row['tolerance'], 2) ?></td>
        <td class="num"><?= $num($row['cp']) ?></td>
        <td class="num"><strong><?= $num($row['cpk']) ?></strong></td>
        <td class="num"><?= $num($row['pp']) ?></td>
        <td class="num"><?= $num($row['ppk']) ?></td>
        <td><?= $row['band'] ? t('oee.cpk.band.' . $row['band']) : '—' ?></td>
        <td class="num"><?= $row['trend'] === null ? '—'
            : ($row['trend'] >= 0 ? '+' : '') . $fmt->number($row['trend'], 2) ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>

<?php View::footer(); ?>
