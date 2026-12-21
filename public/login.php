<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';

if (!empty($_SESSION['user'])) {
    header('Location: /');
    exit;
}

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $role = (string)($_POST['role'] ?? '');
    if (in_array($role, ['admin', 'operator', 'quality', 'manager'], true)) {
        $user = Data::findUser($db, $role);
    } else {
        $user = Data::findUser($db, trim((string)($_POST['username'] ?? '')));
        if ($user && !password_verify((string)($_POST['password'] ?? ''), $user['password_hash'])) {
            $user = null;
        }
    }
    if ($user) {
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'username' => $user['username'],
            'display_name' => $user['display_name'],
            'role' => $user['role'],
        ];
        header('Location: /');
        exit;
    }
    $error = t('auth.login.error');
}
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= t('auth.login.title') ?> · <?= t('common.app.name') ?></title>
<link rel="stylesheet" href="/assets/app.css">
<script>document.documentElement.dataset.theme=localStorage.getItem('theme')||'light';</script>
</head>
<body class="login-body">
<main class="login-card card">
  <div class="brand center">
    <span class="logo" aria-hidden="true">S</span>
    <span class="brand-text"><strong><?= t('common.app.name') ?></strong><small><?= t('common.app.tagline') ?></small></span>
  </div>
  <h1><?= t('auth.login.title') ?></h1>
  <p class="muted"><?= t('auth.login.subtitle') ?></p>
  <div class="lang-switch center" role="group" aria-label="<?= t('common.lang.label') ?>">
    <?php foreach (['hu', 'en'] as $code): ?>
    <a class="<?= $lang === $code ? 'active' : '' ?>" href="?lang=<?= $code ?>"><?= strtoupper($code) ?></a>
    <?php endforeach; ?>
  </div>
  <?php if ($error): ?><p class="notice error"><?= $error ?></p><?php endif; ?>
  <form method="post">
    <label><?= t('auth.login.username') ?>
      <input type="text" name="username" autocomplete="username" value="demo" required>
    </label>
    <label><?= t('auth.login.password') ?>
      <input type="password" name="password" autocomplete="current-password" value="demo" required>
    </label>
    <button class="btn primary wide" type="submit"><?= t('auth.login.submit') ?></button>
  </form>
  <p class="muted small"><?= t('auth.login.demo_hint') ?></p>
  <form method="post" class="role-row">
    <?php foreach (['admin', 'operator', 'quality', 'manager'] as $role): ?>
    <button class="btn ghost" type="submit" name="role" value="<?= $role ?>"><?= t('common.role.' . $role) ?></button>
    <?php endforeach; ?>
  </form>
</main>
</body>
</html>
