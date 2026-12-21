<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
requireLogin();
Auth::requirePage('settings');

$errors = [];
$notice = null;
$languages = I18n::availableLanguages(APP_ROOT . '/lang');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    Auth::requireWrite('settings');
    $company = trim((string)($_POST['company_name'] ?? ''));
    $defaultLanguage = in_array($_POST['default_language'] ?? '', $languages, true)
        ? $_POST['default_language'] : 'hu';
    if ($company === '') {
        $errors[] = t('settings.error.company');
    }
    if (!$errors) {
        Data::saveSetting($db, 'company_name', $company);
        Data::saveSetting($db, 'default_language', $defaultLanguage);
        $notice = t('settings.saved');
    }
}

$company = Data::setting($db, 'company_name', 'Syntraiq MES DEMO');
$defaultLanguage = Data::setting($db, 'default_language', 'hu');
$timezone = $config['timezone'] ?? 'Europe/Budapest';

View::header('settings.title', 'settings');
?>
<?php if ($notice): ?>
<p class="notice success" data-toast="<?= e($notice) ?>"><?= e($notice) ?></p>
<?php endif; ?>
<?php foreach ($errors as $error): ?>
<p class="notice error"><?= $error ?></p>
<?php endforeach; ?>

<section class="card">
  <h2><?= t('settings.org.title') ?></h2>
  <?php if (Auth::canWrite('settings')): ?>
<form method="post" class="form-grid" novalidate>
    <?= csrf_field() ?>
    <label><?= t('settings.field.company') ?>
      <input type="text" name="company_name" value="<?= e($company) ?>" required>
    </label>
    <label><?= t('settings.field.default_language') ?>
      <select name="default_language">
        <?php foreach ($languages as $l): ?>
        <option value="<?= e($l) ?>"<?= $defaultLanguage === $l ? ' selected' : '' ?>><?= t('settings.language.' . $l) ?></option>
        <?php endforeach; ?>
      </select>
      <small class="muted"><?= t('settings.field.default_language.help') ?></small>
    </label>
    <label><?= t('settings.field.timezone') ?>
      <input type="text" value="<?= e($timezone) ?>" readonly>
    </label>
    <div class="form-actions">
      <button class="btn primary" type="submit"><?= t('common.action.save') ?></button>
    </div>
  </form>
<?php endif; ?>
</section>
<?php View::footer(); ?>
