<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
requireLogin();
Auth::requirePage('machines');

$q = trim((string)($_GET['q'] ?? ''));
$status = (string)($_GET['status'] ?? '');
$machines = Data::machines($db);
$filtered = array_values(array_filter($machines, function ($m) use ($q, $status) {
    if ($status !== '' && $m['status'] !== $status) {
        return false;
    }
    if ($q !== '' && stripos($m['name'] . ' ' . ($m['product_name'] ?? ''), $q) === false) {
        return false;
    }
    return true;
}));
$statuses = ['running', 'idle', 'setup', 'maintenance'];

View::header('machines.title', 'machines');
View::help('machines');
?>
<form class="toolbar" method="get" role="search">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= t('machines.search.placeholder') ?>" aria-label="<?= t('common.action.search') ?>">
  <select name="status" aria-label="<?= t('machines.filter.status') ?>">
    <option value=""><?= t('machines.filter.status') ?>: <?= t('common.action.all') ?></option>
    <?php foreach ($statuses as $s): ?>
    <option value="<?= e($s) ?>"<?= $status === $s ? ' selected' : '' ?>><?= t('common.status.' . $s) ?></option>
    <?php endforeach; ?>
  </select>
  <button class="btn primary" type="submit"><?= t('common.action.search') ?></button>
  <span class="muted"><?= t('machines.count', ['count' => count($filtered)]) ?></span>
</form>

<?php if (!$filtered): ?>
<section class="card empty">
  <h2><?= t('machines.empty.title') ?></h2>
  <p><?= t('machines.empty.text') ?></p>
  <a class="btn primary" href="/machines.php"><?= t('common.action.clear_filters') ?></a>
</section>
<?php else: ?>
<section class="card table-card">
  <table>
    <thead>
      <tr>
        <th><?= t('machines.col.name') ?></th>
        <th><?= t('machines.col.status') ?></th>
        <th><?= t('machines.col.product') ?></th>
        <th><?= t('machines.col.order') ?></th>
        <th class="num"><?= t('machines.col.oee') ?></th>
        <th class="num"><?= t('machines.col.cycle') ?></th>
        <th class="num"><?= t('machines.col.shots') ?></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($filtered as $m): ?>
      <tr>
        <td><strong><?= e($m['name']) ?></strong></td>
        <td><?= View::statusBadge($m['status']) ?></td>
        <td><?= e($m['product_name'] ?? '—') ?></td>
        <td><?= e($m['order_code'] ?? '—') ?></td>
        <td class="num"><?= $fmt->percent((float)$m['oee']) ?></td>
        <td class="num"><?= $fmt->number((float)$m['cycle_time'], 1) ?> <?= t('machines.unit.seconds') ?></td>
        <td class="num"><?= $fmt->number((int)$m['shots_today']) ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php endif; ?>
<?php View::footer(); ?>
