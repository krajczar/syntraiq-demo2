<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

require APP_ROOT . '/src/I18n.php';
require APP_ROOT . '/src/Format.php';
require APP_ROOT . '/src/Data.php';
require APP_ROOT . '/src/View.php';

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
$lang = I18n::detect($langDir);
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

function requireLogin(): array
{
    if (empty($_SESSION['user'])) {
        header('Location: /login.php');
        exit;
    }
    return $_SESSION['user'];
}
