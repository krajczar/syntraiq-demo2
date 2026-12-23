<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
$user = requireLogin();
Auth::requirePage('settings');

// Veszélyzóna (nullázás/demo-visszaállítás): kizárólag a jenci
// szuperadminé. Más admin nem látja, és POSTolni sem tudja.
$isJenci = ($user['username'] ?? '') === 'jenci' && Auth::isSuperadmin();

$errors = [];
$notice = null;
$languages = I18n::availableLanguages(APP_ROOT . '/lang');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $action = (string)($_POST['action'] ?? 'save_settings');

    if ($action === 'factory_reset' || $action === 'restore_demo') {
        if (!$isJenci) {
            http_response_code(403);
            $errors[] = t('settings.error.forbidden');
        } else {
            $confirmWord = $action === 'factory_reset' ? 'NULLÁZÁS' : 'DEMO VISSZAÁLLÍTÁS';
            $jenci = Data::findUser($db, 'jenci');
            if (!$jenci || !password_verify((string)($_POST['password'] ?? ''), (string)$jenci['password_hash'])) {
                $errors[] = t('settings.error.password');
            } elseif (trim((string)($_POST['confirm_word'] ?? '')) !== $confirmWord) {
                $errors[] = t('settings.error.confirm', ['word' => $confirmWord]);
            } else {
                require APP_ROOT . '/src/FactoryReset.php';
                try {
                    $result = $action === 'factory_reset'
                        ? FactoryReset::resetToLive($db, 'jenci')
                        : FactoryReset::restoreDemo($db, 'jenci', static function (PDO $pdo): void {
                            require_once APP_ROOT . '/tools/migrate-auto-extensions.php';
                            require_once APP_ROOT . '/tools/migrate-clean-extensions.php';
                            auto_extensions_migrate($pdo);
                            clean_extensions_migrate($pdo);
                        });
                    $notice = t(
                        $action === 'factory_reset'
                            ? 'settings.danger.reset.done'
                            : 'settings.danger.restore.done',
                        ['backup' => e($result['backup'])]
                    );
                    foreach ($result['warnings'] as $warning) {
                        $errors[] = e($warning);
                    }
                } catch (Throwable $e) {
                    $errors[] = t('settings.error.failed', ['message' => e($e->getMessage())]);
                }
            }
        }
    } else {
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
}

$appMode = SystemMode::mode($db);
$company = Data::setting($db, 'company_name', $appMode === SystemMode::LIVE ? 'Syntraiq MES' : 'Syntraiq MES DEMO');
$defaultLanguage = Data::setting($db, 'default_language', 'hu');
$timezone = $config['timezone'] ?? 'Europe/Budapest';

View::header('settings.title', 'settings');
?>
<?php if ($notice): ?>
<p class="notice success" data-toast="<?= e(html_entity_decode($notice, ENT_QUOTES, 'UTF-8')) ?>"><?= $notice ?></p>
<?php endif; ?>
<?php foreach ($errors as $error): ?>
<p class="notice error"><?= $error ?></p>
<?php endforeach; ?>

<section class="card">
  <h2><?= t('settings.org.title') ?></h2>
  <?php if (Auth::canWrite('settings')): ?>
<form method="post" class="form-grid" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save_settings">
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

<?php if ($isJenci): ?>
<section class="card" style="border:2px solid var(--red,#d64545)">
  <h2><?= t('settings.danger.title') ?></h2>
  <p><strong><?= t('settings.mode.current') ?>:</strong>
    <span class="badge"><?= t('settings.mode.' . $appMode) ?></span></p>
  <p><?= t('settings.danger.text') ?></p>
  <p class="muted"><?= t('settings.danger.backup_note') ?></p>

  <h3><?= t('settings.danger.reset.title') ?></h3>
  <p><?= t('settings.danger.reset.text') ?></p>
  <form method="post" class="form-grid" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="factory_reset">
    <label><?= t('settings.danger.password') ?>
      <input type="password" name="password" autocomplete="current-password" required>
    </label>
    <label><?= t('settings.danger.reset.confirm_label', ['word' => 'NULLÁZÁS']) ?>
      <input type="text" name="confirm_word" autocomplete="off" required>
    </label>
    <div class="form-actions">
      <button class="btn" type="submit" style="background:var(--red,#d64545);border-color:var(--red,#d64545);color:#fff"><?= t('settings.danger.reset.submit') ?></button>
    </div>
  </form>

  <h3><?= t('settings.danger.restore.title') ?></h3>
  <p><?= t('settings.danger.restore.text') ?></p>
  <form method="post" class="form-grid" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="restore_demo">
    <label><?= t('settings.danger.password') ?>
      <input type="password" name="password" autocomplete="current-password" required>
    </label>
    <label><?= t('settings.danger.restore.confirm_label', ['word' => 'DEMO VISSZAÁLLÍTÁS']) ?>
      <input type="text" name="confirm_word" autocomplete="off" required>
    </label>
    <div class="form-actions">
      <button class="btn" type="submit" style="background:var(--amber,#d9930d);border-color:var(--amber,#d9930d);color:#fff"><?= t('settings.danger.restore.submit') ?></button>
    </div>
  </form>
</section>
<?php endif; ?>
<?php View::footer(); ?>
