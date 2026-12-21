<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

require APP_ROOT . '/src/I18n.php';
require APP_ROOT . '/src/Format.php';
require APP_ROOT . '/src/Data.php';
require APP_ROOT . '/src/View.php';
require APP_ROOT . '/src/Auth.php';

$configFile = APP_ROOT . '/config.php';
$config = is_file($configFile) ? require $configFile : require APP_ROOT . '/config.example.php';

date_default_timezone_set($config['timezone'] ?? 'Europe/Budapest');

session_name('syntraiq_demo2');
session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
    'cookie_secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
]);

$langDir = APP_ROOT . '/lang';

/**
 * Nyelvválasztás szabálya (Jenő kérése, 2026-12-21):
 * - Nyelvet csak a belépőoldalon lehet választani; bejelentkezve a
 *   felületen nincs nyelvváltó, és a ?lang= paraméter sem vált nyelvet.
 * - A belépőoldali választó alapértéke „Alapértelmezett”: ilyenkor a
 *   felhasználóhoz rögzített alapértelmezett nyelv (users.language)
 *   érvényesül. Ha a felhasználó nyelvet választ (pl. Magyar/English/Deutsch),
 *   az lesz a munkamenet nyelve.
 * - A választott nyelv a munkamenetben rögzül ($_SESSION['lang']),
 *   kilépésig nem változik.
 * - Belépés előtt a belépőoldal a kiválasztott nyelven jelenik meg;
 *   „Alapértelmezett” esetén a böngésző nyelvén (ennek hiányában magyarul),
 *   mert a felhasználó alapértelmezett nyelve csak belépéskor derül ki.
 */
if (!empty($_SESSION['user'])) {
    // Bejelentkezve: a belépéskor rögzített munkamenet-nyelv dönt.
    $lang = I18n::isAvailable($langDir, $_SESSION['lang'] ?? null)
        ? $_SESSION['lang']
        : (I18n::isAvailable($langDir, $_SESSION['user']['language'] ?? null)
            ? $_SESSION['user']['language']
            : I18n::DEFAULT_LANG);
    $_SESSION['lang'] = $lang;
} else {
    // Belépés előtt: a belépőoldali előválasztás (?lang=hu|en) csak a
    // belépőoldal megjelenítését állítja; „default”/hiány esetén böngészőnyelv.
    $preselect = $_GET['lang'] ?? null;
    $lang = I18n::isAvailable($langDir, $preselect)
        ? $preselect
        : I18n::browserLanguage($langDir);
}
$i18n = new I18n($lang, $langDir, APP_ROOT . '/storage/logs/missing-lang.log');
$fmt = new Format($lang);
$db = Data::connect($config['db']);

function t(string $key, array $params = []): string
{
    global $i18n;
    return $i18n->t($key, $params);
}

function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/** CSRF-token a munkamenetben; belépéskor rotálódik (login.php). */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

/** Minden POST előtt hívandó: hibás/hiányzó tokennél honosított 403. */
function csrf_require(): void
{
    $sent = (string)($_POST['_csrf'] ?? '');
    if ($sent === '' || !hash_equals(csrf_token(), $sent)) {
        http_response_code(403);
        $title = t('common.csrf.title');
        echo '<!DOCTYPE html><html lang="' . e($GLOBALS['lang'] ?? 'hu') . '"><head><meta charset="utf-8">'
            . '<title>' . $title . '</title><link rel="stylesheet" href="/assets/app.css"></head>'
            . '<body><main class="content"><section class="card"><h1>' . $title . '</h1><p>'
            . t('common.csrf.text') . '</p><p><a class="btn primary" href="/login.php">'
            . t('common.csrf.back') . '</a></p></section></main></body></html>';
        exit;
    }
}

function requireLogin(): array
{
    if (empty($_SESSION['user'])) {
        header('Location: /login.php');
        exit;
    }
    return $_SESSION['user'];
}
