<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';

if (!empty($_SESSION['user'])) {
    header('Location: /');
    exit;
}

// Nyelvválasztás csak itt, belépéskor. A választó értéke:
// 'default' = a felhasználó alapértelmezett nyelve (users.language),
// <nyelvkód> = kifejezett választás, ez lesz a munkamenet nyelve.
$availableLangs = I18n::availableLanguages(APP_ROOT . '/lang');
$choice = (string)($_POST['language'] ?? $_GET['lang'] ?? 'default');
if ($choice !== 'default' && !in_array($choice, $availableLangs, true)) {
    $choice = 'default';
}

$isDemo = SystemMode::isDemo($db);
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $role = (string)($_POST['role'] ?? '');
    // Szerepkörös egykattintásos belépés csak demo módban; live módban
    // szerveroldalon is tiltott, nem csak a gombok hiányoznak.
    if ($isDemo && in_array($role, ['admin', 'operator', 'quality', 'maintenance', 'manager', 'viewer'], true)) {
        $user = Data::findUser($db, $role);
    } elseif ($role !== '') {
        $user = null;
    } else {
        $user = Data::findUser($db, trim((string)($_POST['username'] ?? '')));
        if ($user && !password_verify((string)($_POST['password'] ?? ''), $user['password_hash'])) {
            $user = null;
        }
    }
    // Inaktív felhasználó nem léphet be (általános hibaüzenettel).
    if ($user && !(int)($user['active'] ?? 1)) {
        $user = null;
    }
    if ($user) {
        session_regenerate_id(true);
        unset($_SESSION['csrf_token']); // CSRF-token rotálása belépéskor
        $userLang = in_array($user['language'] ?? '', $availableLangs, true)
            ? $user['language']
            : I18n::DEFAULT_LANG;
        $_SESSION['user'] = [
            'username' => $user['username'],
            'display_name' => $user['display_name'],
            'role' => $user['role'],
            'language' => $userLang,
        ];
        // Kifejezett választás felülírja a felhasználó alapértelmezett nyelvét.
        $_SESSION['lang'] = $choice !== 'default' ? $choice : $userLang;
        header('Location: ' . (!empty($user['must_change_password']) ? '/change-password.php' : '/'));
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
    <span class="brand-text"><strong><?= t('common.app.name') ?></strong><small><?= t(View::taglineKey()) ?></small></span>
  </div>
  <h1><?= t('auth.login.title') ?></h1>
  <p class="muted"><?= t($isDemo ? 'auth.login.subtitle' : 'auth.login.subtitle_live') ?></p>
  <div class="lang-switch center" role="group" aria-label="<?= t('auth.login.language') ?>">
    <a class="<?= $choice === 'default' ? 'active' : '' ?>" href="?lang=default"><?= t('auth.login.language_default') ?></a>
    <?php foreach ($availableLangs as $code): ?>
    <a class="<?= $choice === $code ? 'active' : '' ?>" href="?lang=<?= e($code) ?>"><?= t('auth.login.language_name.' . $code) ?></a>
    <?php endforeach; ?>
  </div>
  <?php if ($error): ?><p class="notice error"><?= $error ?></p><?php endif; ?>
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="language" value="<?= e($choice) ?>">
    <label><?= t('auth.login.username') ?>
      <input type="text" name="username" autocomplete="username"<?= $isDemo ? ' value="demo"' : '' ?> required>
    </label>
    <label><?= t('auth.login.password') ?>
      <input type="password" name="password" autocomplete="current-password"<?= $isDemo ? ' value="demo"' : '' ?> required>
    </label>
    <button class="btn primary wide" type="submit"><?= t('auth.login.submit') ?></button>
  </form>
  <?php if ($isDemo): ?>
  <p class="muted small"><?= t('auth.login.demo_hint') ?></p>
  <form method="post" class="role-row">
    <?= csrf_field() ?>
    <input type="hidden" name="language" value="<?= e($choice) ?>">
    <?php foreach (['admin', 'operator', 'quality', 'maintenance', 'manager', 'viewer'] as $role): ?>
    <button class="btn ghost" type="submit" name="role" value="<?= e($role) ?>"><?= t('common.role.' . $role) ?></button>
    <?php endforeach; ?>
  </form>
  <?php endif; ?>
</main>
</body>
</html>
