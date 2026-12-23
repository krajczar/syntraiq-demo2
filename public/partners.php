<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
requireLogin();
Auth::requirePage('partners');

$errors = [];
$notice = null;
$editId = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$types = ['customer', 'supplier', 'both'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $lifecycle = lifecycle_action($db, 'partners', 'partners');
    if ($lifecycle) {
        $notice = $lifecycle['notice'];
        if ($lifecycle['error']) {
            $errors[] = $lifecycle['error'];
        }
    } else {
    Auth::requireWrite('partners');
    $code = trim((string)($_POST['code'] ?? ''));
    $name = trim((string)($_POST['name'] ?? ''));
    $type = in_array($_POST['type'] ?? '', $types, true) ? $_POST['type'] : 'customer';
    $contact = trim((string)($_POST['contact'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $phone = trim((string)($_POST['phone'] ?? ''));
    $city = trim((string)($_POST['city'] ?? ''));
    $terms = max(0, min(365, (int)($_POST['payment_terms'] ?? 30)));
    if ($code === '') {
        $errors[] = t('partners.error.code');
    }
    if ($name === '') {
        $errors[] = t('partners.error.name');
    }
    if (!$errors) {
        try {
            if ($editId > 0) {
                Data::updatePartner($db, $editId, $code, $name, $type, $contact, $email, $phone, $city, $terms);
                $notice = t('partners.saved', ['code' => $code]);
            } else {
                Data::createPartner($db, $code, $name, $type, $contact, $email, $phone, $city, $terms);
                $notice = t('partners.created', ['code' => $code]);
            }
        } catch (PDOException) {
            $errors[] = t('partners.error.duplicate');
        }
    }
    }
}

$q = trim((string)($_GET['q'] ?? ''));
$typeFilter = in_array($_GET['type'] ?? '', $types, true) ? $_GET['type'] : '';
$showInactive = !empty($_GET['show_inactive']);
$partners = Data::partners($db, true);
$filtered = array_values(array_filter($partners, fn($p) =>
    ($showInactive || (int)$p['active'])
    && ($typeFilter === '' || $p['type'] === $typeFilter || $p['type'] === 'both')
    && ($q === '' || stripos($p['code'] . ' ' . $p['name'] . ' ' . $p['city'] . ' ' . $p['contact'], $q) !== false)));
$refs = Auth::role() === 'admin' ? Data::referenceCounts($db, 'partners', array_column($filtered, 'id')) : [];
$edit = null;
foreach ($partners as $p) {
    if ((int)$p['id'] === $editId) {
        $edit = $p;
    }
}

View::header('partners.title', 'partners');
?>
<?php if ($notice): ?>
<p class="notice success" data-toast="<?= e($notice) ?>"><?= e($notice) ?></p>
<?php endif; ?>
<?php foreach ($errors as $error): ?>
<p class="notice error"><?= $error ?></p>
<?php endforeach; ?>

<section class="card">
  <h2><?= $edit ? t('partners.edit.title', ['name' => $edit['name']]) : t('partners.new.title') ?></h2>
  <?php if (Auth::canWrite('partners')): ?>
<form method="post" class="form-grid" novalidate>
    <?= csrf_field() ?>
    <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>
    <label><?= t('partners.field.code') ?>
      <input type="text" name="code" value="<?= e($edit['code'] ?? '') ?>" required>
    </label>
    <label><?= t('partners.field.name') ?>
      <input type="text" name="name" value="<?= e($edit['name'] ?? '') ?>" required>
    </label>
    <label><?= t('partners.field.type') ?>
      <select name="type">
        <?php foreach ($types as $type): ?>
        <option value="<?= e($type) ?>"<?= ($edit['type'] ?? 'customer') === $type ? ' selected' : '' ?>><?= t('common.status.' . $type) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label><?= t('partners.field.contact') ?>
      <input type="text" name="contact" value="<?= e($edit['contact'] ?? '') ?>">
    </label>
    <label><?= t('partners.field.email') ?>
      <input type="email" name="email" value="<?= e($edit['email'] ?? '') ?>">
    </label>
    <label><?= t('partners.field.phone') ?>
      <input type="tel" name="phone" value="<?= e($edit['phone'] ?? '') ?>">
    </label>
    <label><?= t('partners.field.city') ?>
      <input type="text" name="city" value="<?= e($edit['city'] ?? '') ?>">
    </label>
    <label><?= t('partners.field.terms') ?>
      <input type="number" name="payment_terms" min="0" max="365" value="<?= (int)($edit['payment_terms'] ?? 30) ?>">
    </label>
    <div class="form-actions">
      <button class="btn primary" type="submit"><?= $edit ? t('common.action.save') : t('partners.action.create') ?></button>
      <?php if ($edit): ?><a class="btn ghost" href="/partners.php"><?= t('common.action.cancel') ?></a><?php endif; ?>
    </div>
  </form>
<?php endif; ?>
</section>

<form class="toolbar" method="get" role="search">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= t('partners.search.placeholder') ?>" aria-label="<?= t('common.action.search') ?>">
  <select name="type" aria-label="<?= t('partners.field.type') ?>">
    <option value=""><?= t('common.action.all') ?></option>
    <?php foreach ($types as $type): ?>
    <option value="<?= e($type) ?>"<?= $typeFilter === $type ? ' selected' : '' ?>><?= t('common.status.' . $type) ?></option>
    <?php endforeach; ?>
  </select>
  <label class="check"><input type="checkbox" name="show_inactive" value="1"<?= $showInactive ? ' checked' : '' ?>> <?= t('common.lifecycle.show_inactive') ?></label>
  <button class="btn primary" type="submit"><?= t('common.action.search') ?></button>
  <span class="muted"><?= t('partners.count', ['count' => count($filtered)]) ?></span>
</form>

<?php if (!$filtered): ?>
<section class="card empty">
  <h2><?= t('partners.empty.title') ?></h2>
  <p><?= t('partners.empty.text') ?></p>
  <a class="btn primary" href="/partners.php"><?= t('common.action.clear_filters') ?></a>
</section>
<?php else: ?>
<section class="card table-card">
  <table>
    <thead>
      <tr>
        <th><?= t('partners.col.code') ?></th>
        <th><?= t('partners.col.name') ?></th>
        <th><?= t('partners.col.type') ?></th>
        <th><?= t('partners.col.contact') ?></th>
        <th><?= t('partners.col.city') ?></th>
        <th class="num"><?= t('partners.col.terms') ?></th>
        <th><?= t('partners.col.actions') ?></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($filtered as $p): ?>
      <tr<?= (int)$p['active'] ? '' : ' class="inactive"' ?>>
        <td><strong><?= e($p['code']) ?></strong></td>
        <td><?= e($p['name']) ?><?= (int)$p['active'] ? '' : View::inactiveBadge() ?></td>
        <td><?= View::statusBadge($p['type']) ?></td>
        <td><?= e($p['contact'] ?: '—') ?><?php if ($p['email']): ?><br><small class="muted"><?= e($p['email']) ?></small><?php endif; ?></td>
        <td><?= e($p['city'] ?: '—') ?></td>
        <td class="num"><?= t('partners.terms.days', ['count' => (int)$p['payment_terms']]) ?></td>
        <td>
          <?php if (Auth::canWrite('partners') && (int)$p['active']): ?><a class="btn ghost" href="/partners.php?id=<?= (int)$p['id'] ?>"><?= t('common.action.edit') ?></a><?php endif; ?>
          <?php if (Auth::role() === 'admin'): ?><?= View::lifecycleForm('/partners.php', (int)$p['id'], (bool)(int)$p['active'], $refs[(int)$p['id']] ?? 0, $p['code']) ?><?php endif; ?>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php endif; ?>
<?php View::footer(); ?>
