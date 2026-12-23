<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
requireLogin();
Auth::requirePage('machines');

// Gépi API-token generálása/rotálása (admin, CSRF, POST; az 1.0 mintájára).
// A nyers token session flash-ben egyszer jelenik meg, csak hash tárolódik.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    Auth::requireWrite('machines');
    if (($_POST['action'] ?? '') === 'token') {
        $result = Data::rotateMachineToken($db, (int)($_POST['machine_id'] ?? 0));
        if ($result !== null) {
            $_SESSION['_new_token'] = $result;
        }
    }
    header('Location: /machines.php');
    exit;
}
$newToken = $_SESSION['_new_token'] ?? null;
unset($_SESSION['_new_token']);
$canToken = Auth::canWrite('machines');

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
<?php if ($newToken): ?>
<section class="card">
  <h2><?= t('machines.token.new_title', ['machine' => $newToken['name']]) ?></h2>
  <p><?= t('machines.token.new_text') ?></p>
  <div class="toolbar">
    <input type="text" id="new-token" readonly value="<?= e($newToken['token']) ?>"
           aria-label="<?= t('machines.col.token') ?>" onclick="this.select()">
    <button class="btn primary" type="button" id="copy-token"
            data-copied="<?= t('machines.token.copied') ?>"><?= t('machines.token.copy') ?></button>
  </div>
</section>
<script>
document.getElementById('copy-token').addEventListener('click', function () {
  var input = document.getElementById('new-token');
  var btn = this;
  function done() { btn.textContent = btn.dataset.copied; }
  if (navigator.clipboard && navigator.clipboard.writeText) {
    navigator.clipboard.writeText(input.value).then(done, function () { input.select(); });
  } else {
    input.select();
    document.execCommand('copy');
    done();
  }
});
</script>
<?php endif; ?>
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
        <th><?= t('machines.col.token') ?></th>
        <?php if ($canToken): ?><th><?= t('machines.col.action') ?></th><?php endif; ?>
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
        <td><?= !empty($m['api_token_hash']) ? '✅ ' . t('machines.token.has') : '<span class="muted">' . t('machines.token.none') . '</span>' ?></td>
        <?php if ($canToken): ?>
        <td>
          <form method="post" action="/machines.php" style="margin:0"
            <?php if (!empty($m['api_token_hash'])): ?>onsubmit="return confirm(<?= e(json_encode(t('machines.token.confirm_rotate'), JSON_UNESCAPED_UNICODE)) ?>)"<?php endif; ?>>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="token">
            <input type="hidden" name="machine_id" value="<?= (int)$m['id'] ?>">
            <button class="btn" type="submit">🔑 <?= t(!empty($m['api_token_hash']) ? 'machines.token.rotate' : 'machines.token.generate') ?></button>
          </form>
        </td>
        <?php endif; ?>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php endif; ?>
<?php View::footer(); ?>
