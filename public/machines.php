<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
requireLogin();
Auth::requirePage('machines');

$statuses = ['running', 'idle', 'setup', 'maintenance'];
$errors = [];
$notice = null;
$editId = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$form = ['name' => '', 'manufacturer' => '', 'model' => '', 'serial_number' => '', 'status' => 'idle'];

// Műveletek (admin, CSRF, POST): gép felvétele/szerkesztése és gépi
// API-token generálása/rotálása (az 1.0 mintájára). A nyers token session
// flash-ben egyszer jelenik meg, csak hash tárolódik.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $lifecycle = lifecycle_action($db, 'machines', 'machines');
    if ($lifecycle) {
        $notice = $lifecycle['notice'];
        if ($lifecycle['error']) {
            $errors[] = $lifecycle['error'];
        }
    }
    Auth::requireWrite('machines');
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'token') {
        $result = Data::rotateMachineToken($db, (int)($_POST['machine_id'] ?? 0));
        if ($result !== null) {
            $_SESSION['_new_token'] = $result;
        }
        header('Location: /machines.php');
        exit;
    }
    if ($action === 'save') {
        $form = [
            'name' => trim((string)($_POST['name'] ?? '')),
            'manufacturer' => trim((string)($_POST['manufacturer'] ?? '')),
            'model' => trim((string)($_POST['model'] ?? '')),
            'serial_number' => trim((string)($_POST['serial_number'] ?? '')),
            'status' => in_array($_POST['status'] ?? '', $statuses, true) ? $_POST['status'] : 'idle',
        ];
        if ($form['name'] === '') {
            $errors[] = t('machines.error.name');
        }
        foreach (['name', 'manufacturer', 'model', 'serial_number'] as $field) {
            if (mb_strlen($form[$field]) > 80) {
                $errors[] = t('machines.error.too_long');
                break;
            }
        }
        if (!$errors) {
            try {
                if ($editId > 0) {
                    $saved = Data::updateMachine($db, $editId, $form['name'], $form['manufacturer'],
                        $form['model'], $form['serial_number'], $form['status']);
                    $notice = $saved !== null ? t('machines.saved', ['name' => $saved]) : null;
                    $editId = 0;
                    $form = ['name' => '', 'manufacturer' => '', 'model' => '', 'serial_number' => '', 'status' => 'idle'];
                } else {
                    $newId = Data::createMachine($db, $form['name'], $form['manufacturer'],
                        $form['model'], $form['serial_number'], $form['status']);
                    $notice = t('machines.created', ['name' => $form['name']]);
                    // Igény esetén azonnal token is készül az új géphez,
                    // hogy az edge eszköz egyből beállítható legyen.
                    if (!empty($_POST['with_token'])) {
                        $result = Data::rotateMachineToken($db, $newId);
                        if ($result !== null) {
                            $_SESSION['_new_token'] = $result;
                            header('Location: /machines.php');
                            exit;
                        }
                    }
                    $form = ['name' => '', 'manufacturer' => '', 'model' => '', 'serial_number' => '', 'status' => 'idle'];
                }
            } catch (PDOException $e) {
                if (($e->errorInfo[1] ?? null) === 1062) {
                    $errors[] = t('machines.error.duplicate');
                } else {
                    throw $e;
                }
            }
        }
    }
}
$newToken = $_SESSION['_new_token'] ?? null;
unset($_SESSION['_new_token']);
$canToken = Auth::canWrite('machines');

$q = trim((string)($_GET['q'] ?? ''));
$status = (string)($_GET['status'] ?? '');
$showInactive = !empty($_GET['show_inactive']);
$machines = Data::machines($db, true);
$filtered = array_values(array_filter($machines, function ($m) use ($q, $status, $showInactive) {
    if (!$showInactive && !(int)$m['active']) {
        return false;
    }
    if ($status !== '' && $m['status'] !== $status) {
        return false;
    }
    $haystack = $m['name'] . ' ' . ($m['manufacturer'] ?? '') . ' ' . ($m['model'] ?? '')
        . ' ' . ($m['serial_number'] ?? '') . ' ' . ($m['product_name'] ?? '');
    if ($q !== '' && stripos($haystack, $q) === false) {
        return false;
    }
    return true;
}));
$refs = $canToken ? Data::referenceCounts($db, 'machines', array_column($filtered, 'id')) : [];
$edit = null;
foreach ($machines as $m) {
    if ((int)$m['id'] === $editId) {
        $edit = $m;
    }
}
if ($edit && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $form = ['name' => $edit['name'], 'manufacturer' => $edit['manufacturer'] ?? '',
             'model' => $edit['model'] ?? '', 'serial_number' => $edit['serial_number'] ?? '',
             'status' => $edit['status']];
}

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
<?php if ($notice): ?>
<p class="notice success" data-toast="<?= e($notice) ?>"><?= e($notice) ?></p>
<?php endif; ?>
<?php foreach ($errors as $error): ?>
<p class="notice error"><?= $error ?></p>
<?php endforeach; ?>

<?php if ($canToken): ?>
<section class="card">
  <h2><?= $edit ? t('machines.edit.title', ['name' => $edit['name']]) : t('machines.new.title') ?></h2>
  <form method="post" class="form-grid" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save">
    <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>
    <label><?= t('machines.field.name') ?>
      <input type="text" name="name" value="<?= e($form['name']) ?>" maxlength="80" required>
    </label>
    <label><?= t('machines.field.manufacturer') ?>
      <input type="text" name="manufacturer" value="<?= e($form['manufacturer']) ?>" maxlength="80">
    </label>
    <label><?= t('machines.field.model') ?>
      <input type="text" name="model" value="<?= e($form['model']) ?>" maxlength="80">
    </label>
    <label><?= t('machines.field.serial') ?>
      <input type="text" name="serial_number" value="<?= e($form['serial_number']) ?>" maxlength="80">
    </label>
    <label><?= t('machines.field.status') ?>
      <select name="status">
        <?php foreach ($statuses as $s): ?>
        <option value="<?= e($s) ?>"<?= $form['status'] === $s ? ' selected' : '' ?>><?= t('common.status.' . $s) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <?php if (!$edit): ?>
    <label class="check">
      <input type="checkbox" name="with_token" value="1" checked>
      <?= t('machines.field.with_token') ?>
    </label>
    <?php endif; ?>
    <div class="form-actions">
      <button class="btn primary" type="submit"><?= $edit ? t('common.action.save') : t('machines.action.create') ?></button>
      <?php if ($edit): ?><a class="btn ghost" href="/machines.php"><?= t('common.action.cancel') ?></a><?php endif; ?>
    </div>
  </form>
</section>
<?php endif; ?>

<form class="toolbar" method="get" role="search">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= t('machines.search.placeholder') ?>" aria-label="<?= t('common.action.search') ?>">
  <select name="status" aria-label="<?= t('machines.filter.status') ?>">
    <option value=""><?= t('machines.filter.status') ?>: <?= t('common.action.all') ?></option>
    <?php foreach ($statuses as $s): ?>
    <option value="<?= e($s) ?>"<?= $status === $s ? ' selected' : '' ?>><?= t('common.status.' . $s) ?></option>
    <?php endforeach; ?>
  </select>
  <label class="check"><input type="checkbox" name="show_inactive" value="1"<?= $showInactive ? ' checked' : '' ?>> <?= t('common.lifecycle.show_inactive') ?></label>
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
      <tr<?= (int)$m['active'] ? '' : ' class="inactive"' ?>>
        <td><strong><?= e($m['name']) ?></strong><?= (int)$m['active'] ? '' : View::inactiveBadge() ?>
          <?php $details = array_filter([$m['manufacturer'] ?? '', $m['model'] ?? '', $m['serial_number'] ?? '']); ?>
          <?php if ($details): ?><br><small class="muted"><?= e(implode(' · ', $details)) ?></small><?php endif; ?>
        </td>
        <td><?= View::statusBadge($m['status']) ?></td>
        <td><?= e($m['product_name'] ?? '—') ?></td>
        <td><?= e($m['order_code'] ?? '—') ?></td>
        <td class="num"><?= $fmt->percent((float)$m['oee']) ?></td>
        <td class="num"><?= $fmt->number((float)$m['cycle_time'], 1) ?> <?= t('machines.unit.seconds') ?></td>
        <td class="num"><?= $fmt->number((int)$m['shots_today']) ?></td>
        <td><?= (int)$m['active'] && !empty($m['api_token_hash']) ? '✅ ' . t('machines.token.has') : '<span class="muted">' . t('machines.token.none') . '</span>' ?></td>
        <?php if ($canToken): ?>
        <td>
          <?php if ((int)$m['active']): ?>
          <form method="post" action="/machines.php" style="margin:0"
            <?php if (!empty($m['api_token_hash'])): ?>onsubmit="return confirm(<?= e(json_encode(t('machines.token.confirm_rotate'), JSON_UNESCAPED_UNICODE)) ?>)"<?php endif; ?>>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="token">
            <input type="hidden" name="machine_id" value="<?= (int)$m['id'] ?>">
            <button class="btn" type="submit">🔑 <?= t(!empty($m['api_token_hash']) ? 'machines.token.rotate' : 'machines.token.generate') ?></button>
          </form>
          <a class="btn ghost" href="/machines.php?id=<?= (int)$m['id'] ?>"><?= t('machines.action.edit') ?></a>
          <?php endif; ?>
          <?= View::lifecycleForm('/machines.php', (int)$m['id'], (bool)(int)$m['active'], $refs[(int)$m['id']] ?? 0, $m['name'], false,
              (int)$m['active'] ? 'common.lifecycle.machine_token_note' : 'common.lifecycle.machine_reactivate_note') ?>
        </td>
        <?php endif; ?>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php endif; ?>
<?php View::footer(); ?>
