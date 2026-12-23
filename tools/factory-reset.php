<?php
declare(strict_types=1);
/**
 * Gyári nullázó / demo-visszaállítás parancssorból (csak CLI).
 *
 *   php tools/factory-reset.php --confirm=NULLAZAS
 *       Nullázás éles (live) módba: minden üzleti adat törlődik,
 *       csak a jenci szuperadmin marad. Előtte teljes SQL-mentés
 *       készül a storage/backups alá.
 *   php tools/factory-reset.php --restore-demo --confirm=DEMO
 *       Demo mintaadatok visszaállítása (jenci megmarad), mentéssel.
 *   php tools/factory-reset.php --backup-only
 *       Csak mentés készül, adat nem törlődik.
 */
if (PHP_SAPI !== 'cli') {
    exit("Csak parancssorból futtatható.\n");
}
if (!defined('APP_ROOT')) {
    define('APP_ROOT', dirname(__DIR__));
}

$options = getopt('', ['confirm::', 'restore-demo', 'backup-only', 'help']);
if (isset($options['help'])) {
    echo "Használat:\n"
        . "  php tools/factory-reset.php --confirm=NULLAZAS          nullázás éles módba\n"
        . "  php tools/factory-reset.php --restore-demo --confirm=DEMO   demo visszaállítása\n"
        . "  php tools/factory-reset.php --backup-only               csak mentés\n";
    exit(0);
}
$restoreDemo = isset($options['restore-demo']);
$backupOnly = isset($options['backup-only']);
$confirm = (string)($options['confirm'] ?? '');

if (!$backupOnly) {
    $expected = $restoreDemo ? 'DEMO' : 'NULLAZAS';
    if ($confirm !== $expected) {
        fwrite(STDERR, "HIBA: megerősítés szükséges: --confirm=$expected\n");
        exit(2);
    }
}

$configFile = APP_ROOT . '/config.php';
$config = require is_file($configFile) ? $configFile : APP_ROOT . '/config.example.php';
$db = $config['db'];
$pdo = new PDO(
    sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $db['host'], $db['port'], $db['name']),
    $db['user'],
    $db['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

require_once APP_ROOT . '/src/SystemMode.php';
require APP_ROOT . '/src/FactoryReset.php';

try {
    if ($backupOnly) {
        SystemMode::ensureSchema($pdo);
        $path = FactoryReset::backup($pdo);
        SystemMode::audit($pdo, 'backup_created', 'cli', ['backup' => basename($path)]);
        echo "Mentés kész: $path\n";
        exit(0);
    }
    $result = $restoreDemo
        ? FactoryReset::restoreDemo($pdo, FactoryReset::SUPERADMIN_USERNAME, static function (PDO $pdo): void {
            require_once APP_ROOT . '/tools/migrate-auto-extensions.php';
            require_once APP_ROOT . '/tools/migrate-clean-extensions.php';
            auto_extensions_migrate($pdo);
            clean_extensions_migrate($pdo);
        })
        : FactoryReset::resetToLive($pdo, FactoryReset::SUPERADMIN_USERNAME);
    echo ($restoreDemo ? 'Demo visszaállítva' : 'Nullázás kész, éles (live) mód')
        . ". Mentés: {$result['backup']}\n";
    foreach ($result['warnings'] as $warning) {
        fwrite(STDERR, "FIGYELEM: $warning\n");
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'HIBA: ' . $e->getMessage() . "\n");
    exit(1);
}
