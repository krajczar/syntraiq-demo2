<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
$user = requireLogin();

$errors = [];
$notice = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $current = (string)($_POST['current_password'] ?? '');
    $new = (string)($_POST['new_password'] ?? '');
    $confirm = (string)($_POST['confirm_password'] ?? '');
    $row = Data::findUser($db, $user['username']);
    if (!$row || !password_verify($current, $row['password_hash'])) {
        $errors[] = t('auth.change_password.error_current');
    } elseif (strlen($new) < 10) {
        $errors[] = t('auth.change_password.error_short');
    } elseif ($new !== $confirm) {
        $errors[] = t('auth.change_password.error_mismatch');
    } elseif (password_verify($new, $row['password_hash'])) {
        $errors[] = t('auth.change_password.error_same');
    } else {
        Data::changeOwnPassword($db, $user['username'], $new);
        $notice = t('auth.change_password.done');
    }
}

View::header('auth.change_password.title', 'settings');
?>
<?php if ($notice): ?>
<p class="notice success" data-toast="<?= e($notice) ?>"><?= e($notice) ?></p>
<p><a class="btn primary" href="/"><?= t('common.forbidden.back') ?></a></p>
<?php else: ?>
<?php foreach ($errors as $error): ?>
<p class="notice error"><?= e($error) ?></p>
<?php endforeach; ?>
<section class="card">
  <h2><?= t('auth.change_password.title') ?></h2>
  <p class="muted"><?= t('auth.change_password.text') ?></p>
  <form method="post" class="form-grid" novalidate>
    <?= csrf_field() ?>
    <label><?= t('auth.change_password.current') ?>
      <input type="password" name="current_password" autocomplete="current-password" required>
    </label>
    <label><?= t('auth.change_password.new') ?>
      <input type="password" name="new_password" autocomplete="new-password" required>
      <small class="muted"><?= t('auth.change_password.help') ?></small>
    </label>
    <label><?= t('auth.change_password.confirm') ?>
      <input type="password" name="confirm_password" autocomplete="new-password" required>
    </label>
    <div class="form-actions">
      <button class="btn primary" type="submit"><?= t('auth.change_password.submit') ?></button>
    </div>
  </form>
</section>
<?php endif; ?>
<?php View::footer(); ?>
