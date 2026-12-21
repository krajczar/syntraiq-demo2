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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    Auth::requireWrite('users');
    $username = trim((string)($_POST['username'] ?? ''));
    $name = trim((string)($_POST['display_name'] ?? ''));
    $role = in_array($_POST['role'] ?? '', $roles, true) ? $_POST['role'] : 'operator';
    $language = in_array($_POST['language'] ?? '', $languages, true) ? $_POST['language'] : 'hu';
    $password = (string)($_POST['password'] ?? '');
    if ($username === '') {
        $errors[] = t('users.error.username');
    }
    if ($name === '') {
        $errors[] = t('users.error.name');
    }
    if ($editId === 0 && $password === '') {
        $errors[] = t('users.error.password');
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

$users = Data::users($db);
$edit = null;
foreach ($users as $u) {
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
      <input type="text" name="username" value="<?= e($edit['username'] ?? '') ?>" required>
    </label>
    <label><?= t('users.field.name') ?>
      <input type="text" name="display_name" value="<?= e($edit['display_name'] ?? '') ?>" required>
    </label>
    <label><?= t('users.field.role') ?>
      <select name="role">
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

<p class="muted"><?= t('users.count', ['count' => count($users)]) ?></p>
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
      <tr>
        <td><strong><?= e($u['username']) ?></strong></td>
        <td><?= e($u['display_name']) ?></td>
        <td><?= t('common.role.' . $u['role']) ?></td>
        <td><?= t('users.language.' . $u['language']) ?></td>
        <?php if (Auth::canWrite('users')): ?><td><a class="btn ghost" href="/users.php?id=<?= (int)$u['id'] ?>"><?= t('users.action.edit') ?></a></td><?php endif; ?>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php View::footer(); ?>
