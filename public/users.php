<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
requireLogin();
Auth::requirePage('users');

$errors = [];
$notice = null;
$roles = Auth::ROLES;
$languages = I18n::availableLanguages(APP_ROOT . '/lang');
$editId = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$me = $_SESSION['user']['username'] ?? '';
$isSuper = Auth::isSuperadmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $lifecycle = lifecycle_action($db, 'users', 'users');
    if ($lifecycle) {
        $notice = $lifecycle['notice'];
        if ($lifecycle['error']) {
            $errors[] = $lifecycle['error'];
        }
    } else {
    Auth::requireWrite('users');
    $username = trim((string)($_POST['username'] ?? ''));
    $name = trim((string)($_POST['display_name'] ?? ''));
    $role = in_array($_POST['role'] ?? '', $roles, true) ? $_POST['role'] : 'operator';
    $language = in_array($_POST['language'] ?? '', $languages, true) ? $_POST['language'] : 'hu';
    $password = (string)($_POST['password'] ?? '');
    // Szuperadmin (jenci): más nem hozhatja létre, nem nevezheti át rá
    // senkit, és a meglévő szuperadmin fiókot csak ő maga módosíthatja,
    // felhasználónév és szerepkör változtatása nélkül.
    $target = null;
    if ($editId > 0) {
        $stmt = $db->prepare('SELECT username, role FROM users WHERE id = :id');
        $stmt->execute(['id' => $editId]);
        $target = $stmt->fetch() ?: null;
    }
    if ($target && $target['role'] === 'superadmin') {
        if (!$isSuper || $target['username'] !== $me) {
            $errors[] = t('common.lifecycle.protected_superadmin');
        } else {
            $username = $target['username'];
            $role = 'superadmin';
        }
    } elseif (strtolower($username) === 'jenci') {
        $errors[] = t('users.error.reserved_username');
    }
    if ($username === '') {
        $errors[] = t('users.error.username');
    }
    if ($name === '') {
        $errors[] = t('users.error.name');
    }
    if ($editId === 0 && $password === '') {
        $errors[] = t('users.error.password');
    }
    if ($editId > 0 && !$errors) {
        // A demo felhasználó átnevezése és az utolsó admin lefokozása
        // megkerülné az inaktiválási védelmet, ezért ezek is tiltottak.
        $stmt = $db->prepare('SELECT username, role, active FROM users WHERE id = :id');
        $stmt->execute(['id' => $editId]);
        $existing = $stmt->fetch();
        if ($existing && $existing['username'] === 'demo' && $username !== 'demo') {
            $errors[] = t('common.lifecycle.protected_demo');
        } elseif ($existing && $existing['role'] === 'admin' && (int)$existing['active'] && $role !== 'admin'
            && (int)$db->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND active = 1")->fetchColumn() <= 1) {
            $errors[] = t('common.lifecycle.protected_last_admin');
        }
    }
    if (!$errors) {
        try {
            if ($editId > 0) {
                Data::updateUser($db, $editId, $username, $name, $role, $language, $password);
                $notice = t('users.saved', ['username' => $username]);
            } else {
                Data::createUser($db, $username, $name, $role, $language, $password);
                $notice = t('users.created', ['username' => $username]);
            }
        } catch (PDOException) {
            $errors[] = t('users.error.duplicate');
        }
    }
    }
}

$showInactive = !empty($_GET['show_inactive']);
$allUsers = Data::users($db, true);
// A szuperadmin fiók csak saját magának látszik a listában.
$allUsers = array_values(array_filter($allUsers,
    fn($u) => $u['role'] !== 'superadmin' || $u['username'] === $me));
$users = array_values(array_filter($allUsers, fn($u) => $showInactive || (int)$u['active']));
$edit = null;
foreach ($allUsers as $u) {
    if ((int)$u['id'] === $editId) {
        $edit = $u;
    }
}
$orgDefault = Data::setting($db, 'default_language', 'hu');

View::header('users.title', 'users');
?>
<?php if ($notice): ?>
<p class="notice success" data-toast="<?= e($notice) ?>"><?= e($notice) ?></p>
<?php endif; ?>
<?php foreach ($errors as $error): ?>
<p class="notice error"><?= $error ?></p>
<?php endforeach; ?>

<section class="card">
  <h2><?= $edit ? t('users.edit.title', ['name' => $edit['display_name']]) : t('users.new.title') ?></h2>
  <?php if (Auth::canWrite('users')): ?>
<form method="post" class="form-grid" novalidate>
    <?= csrf_field() ?>
    <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>
    <label><?= t('users.field.username') ?>
      <input type="text" name="username" value="<?= e($edit['username'] ?? '') ?>" required<?= ($edit['role'] ?? '') === 'superadmin' ? ' readonly' : '' ?>>
    </label>
    <label><?= t('users.field.name') ?>
      <input type="text" name="display_name" value="<?= e($edit['display_name'] ?? '') ?>" required>
    </label>
    <label><?= t('users.field.role') ?>
      <select name="role">
        <?php if (($edit['role'] ?? '') === 'superadmin'): ?>
        <option value="superadmin" selected><?= t('common.role.superadmin') ?></option>
        <?php endif; ?>
        <?php foreach ($roles as $r): ?>
        <option value="<?= e($r) ?>"<?= ($edit['role'] ?? 'operator') === $r ? ' selected' : '' ?>><?= t('common.role.' . $r) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label><?= t('users.field.language') ?>
      <select name="language">
        <?php foreach ($languages as $l): ?>
        <option value="<?= e($l) ?>"<?= ($edit['language'] ?? $orgDefault) === $l ? ' selected' : '' ?>><?= t('users.language.' . $l) ?></option>
        <?php endforeach; ?>
      </select>
      <small class="muted"><?= t('users.field.language.help') ?></small>
    </label>
    <label><?= t('users.field.password') ?>
      <input type="password" name="password" autocomplete="new-password">
      <small class="muted"><?= t('users.field.password.help') ?></small>
    </label>
    <div class="form-actions">
      <button class="btn primary" type="submit"><?= $edit ? t('common.action.save') : t('users.action.create') ?></button>
      <?php if ($edit): ?><a class="btn ghost" href="/users.php"><?= t('common.action.cancel') ?></a><?php endif; ?>
    </div>
  </form>
<?php endif; ?>
</section>

<form class="toolbar" method="get">
  <label class="check"><input type="checkbox" name="show_inactive" value="1"<?= $showInactive ? ' checked' : '' ?>> <?= t('common.lifecycle.show_inactive') ?></label>
  <button class="btn primary" type="submit"><?= t('common.action.search') ?></button>
  <span class="muted"><?= t('users.count', ['count' => count($users)]) ?></span>
</form>
<section class="card table-card">
  <table>
    <thead>
      <tr>
        <th><?= t('users.col.username') ?></th>
        <th><?= t('users.col.name') ?></th>
        <th><?= t('users.col.role') ?></th>
        <th><?= t('users.col.language') ?></th>
        <th><?= t('users.col.actions') ?></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($users as $u): ?>
      <tr<?= (int)$u['active'] ? '' : ' class="inactive"' ?>>
        <td><strong><?= e($u['username']) ?></strong></td>
        <td><?= e($u['display_name']) ?><?= (int)$u['active'] ? '' : View::inactiveBadge() ?></td>
        <td><?= t('common.role.' . $u['role']) ?></td>
        <td><?= t('users.language.' . $u['language']) ?></td>
        <?php if (Auth::canWrite('users')): ?><td>
          <?php if ((int)$u['active']): ?><a class="btn ghost" href="/users.php?id=<?= (int)$u['id'] ?>"><?= t('users.action.edit') ?></a><?php endif; ?>
          <?php if ($u['role'] !== 'superadmin'): ?><?= View::lifecycleForm('/users.php', (int)$u['id'], (bool)(int)$u['active'], 0, $u['username'], true) ?><?php endif; ?>
        </td><?php endif; ?>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php View::footer(); ?>
