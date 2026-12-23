<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
$user = requireLogin();
Auth::requirePage('andon');

/**
 * Andon élő tábla (2026-12-23): gépenkénti állapot nagy képernyőre,
 * ciklusidő-eltérés a névlegeshez képest, adatfrissesség (last_seen_at),
 * segítséghívások nyugtázással és lezárással, válaszidő-korral.
 * Az oldal 30 másodpercenként frissül (assets/andon.js), űrlapkitöltés
 * közben nem.
 */
$types = ['supervisor', 'material', 'quality', 'maintenance'];
$errors = [];
$notice = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    Auth::requireWrite('andon');
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'create') {
        $machineId = (int)($_POST['machine_id'] ?? 0);
        $type = in_array($_POST['type'] ?? '', $types, true) ? $_POST['type'] : '';
        if ($machineId <= 0 || $type === '') {
            $errors[] = t('andon.error.create');
        } else {
            Data::createAndonCall($db, $machineId, $type, (string)($user['display_name'] ?? ''));
            $notice = t('andon.created');
        }
    } elseif ($action === 'acknowledge' || $action === 'resolve') {
        $id = (int)($_POST['id'] ?? 0);
        $status = $action === 'acknowledge' ? 'acknowledged' : 'resolved';
        if ($id > 0 && Data::updateAndonCall($db, $id, $status)) {
            $notice = t($action === 'acknowledge' ? 'andon.acknowledged' : 'andon.resolved');
        }
    }
}

$machines = Data::machines($db);
$calls = Data::andonCalls($db);
$openByMachine = [];
foreach ($calls as $call) {
    $openByMachine[(int)$call['machine_id']][] = $call;
}
$now = new DateTimeImmutable();

/** Hívás kora percben, eszkalációs küszöbökkel: 15 perc figyelmeztetés, 30 perc kritikus. */
$ageMinutes = fn(array $call): int => max(0, (int)floor(($now->getTimestamp() - strtotime($call['created_at'])) / 60));

View::header('andon.title', 'andon');
View::help('andon');
?>
<?php if ($notice): ?>
<p class="notice success" data-toast="<?= e($notice) ?>"><?= e($notice) ?></p>
<?php endif; ?>
<?php foreach ($errors as $error): ?>
<p class="notice error"><?= $error ?></p>
<?php endforeach; ?>

<section class="kpi-grid">
  <article class="card kpi">
    <span class="kpi-label"><?= t('andon.kpi.open_calls') ?></span>
    <span class="kpi-value"><?= $fmt->number(count($calls)) ?></span>
  </article>
  <article class="card kpi">
    <span class="kpi-label"><?= t('andon.kpi.running') ?></span>
    <span class="kpi-value"><?= count(array_filter($machines, fn($m) => $m['status'] === 'running')) ?> / <?= count($machines) ?></span>
  </article>
  <article class="card kpi">
    <span class="kpi-label"><?= t('andon.kpi.oldest') ?></span>
    <span class="kpi-value"><?= $calls ? t('andon.age_minutes', ['minutes' => $ageMinutes($calls[0])]) : '—' ?></span>
  </article>
  <article class="card kpi">
    <span class="kpi-label"><?= t('andon.kpi.refresh') ?></span>
    <span class="kpi-value"><?= t('andon.refresh_value') ?></span>
    <span class="kpi-sub"><?= t('andon.updated', ['time' => $fmt->dateTime($now->format('Y-m-d H:i:s'))]) ?></span>
  </article>
</section>

<section class="andon-grid">
  <?php foreach ($machines as $m):
    $nominal = (float)($m['nominal_cycle_time'] ?? 0);
    $cycle = (float)$m['cycle_time'];
    $deviation = $nominal > 0 && $cycle > 0 ? ($cycle - $nominal) / $nominal * 100 : null;
    $devClass = $deviation === null ? '' : (abs($deviation) >= 10 ? 'dev-bad' : (abs($deviation) >= 5 ? 'dev-warn' : 'dev-ok'));
    $lastSeen = $m['last_seen_at'] ?? null;
    $staleMinutes = $lastSeen ? (int)floor(($now->getTimestamp() - strtotime($lastSeen)) / 60) : null;
    $machineCalls = $openByMachine[(int)$m['id']] ?? [];
  ?>
  <article class="card andon-card st-border-<?= e($m['status']) ?><?= $machineCalls ? ' has-call' : '' ?>">
    <header>
      <strong class="andon-name"><?= e($m['name']) ?></strong>
      <?= View::statusBadge($m['status']) ?>
    </header>
    <p class="muted"><?= $m['order_code'] ? e($m['order_code']) . ' · ' . e($m['product_name']) : t('andon.no_order') ?></p>
    <dl class="andon-stats">
      <div><dt><?= t('andon.stat.oee') ?></dt><dd><?= $fmt->percent((float)$m['oee']) ?></dd></div>
      <div><dt><?= t('andon.stat.cycle') ?></dt>
        <dd><?= $fmt->number($cycle, 1) ?> <?= t('andon.unit.seconds') ?>
          <?php if ($deviation !== null): ?>
          <span class="badge <?= $devClass ?>"><?= ($deviation >= 0 ? '+' : '') . $fmt->percent($deviation) ?></span>
          <?php endif; ?>
        </dd></div>
      <div><dt><?= t('andon.stat.shots') ?></dt><dd><?= $fmt->number((int)$m['shots_today']) ?></dd></div>
      <div><dt><?= t('andon.stat.freshness') ?></dt>
        <dd><?= $staleMinutes === null ? t('andon.freshness.none') : t('andon.freshness.ago', ['minutes' => $staleMinutes]) ?></dd></div>
    </dl>
    <?php if ($machineCalls): ?>
    <p class="andon-call-flag"><?= t('andon.machine_calls', ['count' => count($machineCalls)]) ?></p>
    <?php endif; ?>
  </article>
  <?php endforeach; ?>
</section>

<section class="grid-2">
  <article class="card">
    <h2><?= t('andon.calls.title') ?></h2>
    <?php if (!$calls): ?>
      <p class="muted"><?= t('andon.calls.empty') ?></p>
    <?php else: ?>
    <ul class="andon-calls">
      <?php foreach ($calls as $call): $age = $ageMinutes($call); ?>
      <li class="<?= $age >= 30 ? 'age-critical' : ($age >= 15 ? 'age-warn' : '') ?>">
        <div>
          <strong><?= e($call['machine_name']) ?></strong>
          <span class="badge st-<?= $call['status'] === 'open' ? 'maintenance' : 'setup' ?>"><?= t('common.status.' . $call['status']) ?></span>
          <span><?= t('andon.type.' . $call['type']) ?></span>
          <small class="muted"><?= t('andon.call.meta', ['by' => $call['created_by'] ?: '—', 'time' => $fmt->dateTime($call['created_at'])]) ?>
            · <?= t('andon.age_minutes', ['minutes' => $age]) ?></small>
        </div>
        <?php if (Auth::canWrite('andon')): ?>
        <form method="post" class="inline-actions">
          <?= csrf_field() ?>
          <input type="hidden" name="id" value="<?= (int)$call['id'] ?>">
          <?php if ($call['status'] === 'open'): ?>
          <button class="btn ghost" type="submit" name="action" value="acknowledge"><?= t('andon.action.acknowledge') ?></button>
          <?php endif; ?>
          <button class="btn primary" type="submit" name="action" value="resolve"><?= t('andon.action.resolve') ?></button>
        </form>
        <?php endif; ?>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </article>

  <article class="card">
    <h2><?= t('andon.new.title') ?></h2>
    <?php if (Auth::canWrite('andon')): ?>
    <form method="post" id="andonForm" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <label><?= t('andon.field.machine') ?>
        <select name="machine_id" required>
          <?php foreach ($machines as $m): ?>
          <option value="<?= (int)$m['id'] ?>"><?= e($m['name']) ?> — <?= t('common.status.' . $m['status']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label><?= t('andon.field.type') ?>
        <select name="type" required>
          <?php foreach ($types as $type): ?>
          <option value="<?= e($type) ?>"><?= t('andon.type.' . $type) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <button class="btn primary" type="submit"><?= t('andon.action.create') ?></button>
    </form>
    <?php else: ?>
    <p class="muted"><?= t('andon.readonly') ?></p>
    <?php endif; ?>
  </article>
</section>
<script src="/assets/andon.js" defer></script>
<?php View::footer(); ?>
