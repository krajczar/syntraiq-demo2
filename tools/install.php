<?php
declare(strict_types=1);
/**
 * On-premise telepítő (csak CLI).
 *
 *   php tools/install.php --mode=live \
 *       --db-host=127.0.0.1 --db-name=syntraiq --db-user=syntraiq \
 *       --db-password=... --company="Cég Kft."
 *
 * Környezeti változók is használhatók (argumentum felülírja őket):
 * DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASSWORD, APP_TIMEZONE,
 * APP_MODE, APP_COMPANY, JENCI_PASSWORD_FILE.
 *
 * Mit csinál:
 * - ellenőrzi a PHP-verziót és a szükséges kiterjesztéseket;
 * - config.php-t ír (0600), ha még nincs (meglévőt csak
 *   --overwrite-config esetén ír felül);
 * - létrehozza az adatbázist, ha van hozzá jogosultság;
 * - üres adatbázisba sémát tölt: demo módban mintaadattal, live
 *   módban mintaadat nélkül, és beállítja a rendszer-módot;
 * - meglévő telepítésnél nem töröl és módot sem vált: csak a
 *   rendszer-mód migrációt futtatja és a jenci fiókot biztosítja;
 * - ha nincs jenci fiók, létrehozza; a kezdeti jelszó kizárólag
 *   0600 jogú fájlba kerül, kimenetben sosem jelenik meg.
 *   Első belépéskor kötelező jelszócsere, utána a fájl törlendő.
 */
if (PHP_SAPI !== 'cli') {
    exit("Csak parancssorból futtatható.\n");
}
if (!defined('APP_ROOT')) {
    define('APP_ROOT', dirname(__DIR__));
}

$options = getopt('', [
    'mode::', 'db-host::', 'db-port::', 'db-name::', 'db-user::',
    'db-password::', 'timezone::', 'company::', 'jenci-password-file::',
    'overwrite-config', 'skip-config', 'wait::', 'help',
]);
if (isset($options['help'])) {
    echo "Használat: php tools/install.php [--mode=demo|live] [--db-host=...] "
        . "[--db-port=3306] [--db-name=...] [--db-user=...] [--db-password=...]\n"
        . "  [--timezone=Europe/Budapest] [--company=\"Cégnév\"] "
        . "[--jenci-password-file=útvonal] [--overwrite-config] [--wait=másodperc]\n"
        . "Környezeti változók: DB_HOST DB_PORT DB_NAME DB_USER DB_PASSWORD "
        . "APP_TIMEZONE APP_MODE APP_COMPANY JENCI_PASSWORD_FILE\n";
    exit(0);
}

$fail = function (string $message): never {
    fwrite(STDERR, "HIBA: $message\n");
    exit(1);
};

// --- Környezet ellenőrzése ---
if (PHP_VERSION_ID < 80100) {
    $fail('PHP 8.1 vagy újabb szükséges (jelenlegi: ' . PHP_VERSION . ').');
}
foreach (['pdo_mysql', 'mbstring', 'json'] as $extension) {
    if (!extension_loaded($extension)) {
        $fail("Hiányzó PHP-kiterjesztés: $extension");
    }
}
if (!is_file(APP_ROOT . '/vendor/autoload.php')) {
    echo "FIGYELEM: a vendor/autoload.php hiányzik; PDF-generáláshoz composer install szükséges.\n";
}
foreach (['storage', 'storage/logs', 'storage/backups', 'storage/uploads', 'storage/mpdf'] as $dir) {
    $path = APP_ROOT . '/' . $dir;
    if (!is_dir($path) && !@mkdir($path, 0775, true) && !is_dir($path)) {
        $fail("A könyvtár nem hozható létre: $path");
    }
    if (!is_writable($path)) {
        echo "FIGYELEM: a könyvtár nem írható a telepítőt futtató felhasználónak: $path\n"
            . "A webszerver felhasználójának írási jog kell rá.\n";
    }
}

// --- Beállítások: argumentum > környezeti változó > config.php > alapérték ---
$configFile = APP_ROOT . '/config.php';
$existingConfig = is_file($configFile) ? require $configFile : [];
$pick = function (string $option, string $env, mixed $fallback) use ($options): mixed {
    if (isset($options[$option]) && $options[$option] !== false && $options[$option] !== '') {
        return $options[$option];
    }
    $value = getenv($env);
    return ($value === false || $value === '') ? $fallback : $value;
};
$mode = strtolower((string)$pick('mode', 'APP_MODE', 'demo'));
if (!in_array($mode, ['demo', 'live'], true)) {
    $fail('--mode csak demo vagy live lehet.');
}
$timezone = (string)$pick('timezone', 'APP_TIMEZONE', $existingConfig['timezone'] ?? 'Europe/Budapest');
if (!in_array($timezone, timezone_identifiers_list(), true)) {
    $fail("Ismeretlen időzóna: $timezone");
}
date_default_timezone_set($timezone);
$db = [
    'host' => (string)$pick('db-host', 'DB_HOST', $existingConfig['db']['host'] ?? '127.0.0.1'),
    'port' => (int)$pick('db-port', 'DB_PORT', $existingConfig['db']['port'] ?? 3306),
    'name' => (string)$pick('db-name', 'DB_NAME', $existingConfig['db']['name'] ?? 'syntraiq_demo2'),
    'user' => (string)$pick('db-user', 'DB_USER', $existingConfig['db']['user'] ?? 'syntraiq_demo2'),
    'password' => (string)$pick('db-password', 'DB_PASSWORD', $existingConfig['db']['password'] ?? ''),
];
if ($db['password'] === '' || $db['password'] === 'CHANGE_ME') {
    $fail('Adj meg adatbázis-jelszót (--db-password vagy DB_PASSWORD).');
}
if (!preg_match('/^[A-Za-z0-9_]+$/', $db['name'])) {
    $fail('Az adatbázis neve csak betűt, számot és aláhúzást tartalmazhat.');
}
$company = (string)$pick('company', 'APP_COMPANY', '');
$jenciPasswordFile = (string)$pick(
    'jenci-password-file',
    'JENCI_PASSWORD_FILE',
    APP_ROOT . '/storage/jenci-initial-password.txt'
);
$waitSeconds = max(0, (int)($options['wait'] ?? 0));

// --- config.php írása ---
if (isset($options['skip-config'])) {
    // Docker: nincs config.php, a config.example.php a környezeti
    // változókat olvassa; így env-változásnál sincs elavult fájl.
    echo "config.php írás kihagyva (--skip-config); környezeti változók érvényesek.\n";
} elseif (!is_file($configFile) || isset($options['overwrite-config'])) {
    $content = "<?php\n// Telepítő által létrehozva; ne kerüljön verziókezelésbe.\nreturn "
        . var_export(['timezone' => $timezone, 'db' => $db], true) . ";\n";
    if (file_put_contents($configFile, $content, LOCK_EX) === false) {
        $fail("A config.php nem írható: $configFile");
    }
    @chmod($configFile, 0600);
    echo "config.php létrehozva (0600).\n";
} else {
    echo "config.php már létezik, nem írtam felül (--overwrite-config felülírná).\n";
}

// --- Adatbázis kapcsolat (Dockerben a DB indulására várhat) ---
$connect = function (bool $withDb) use ($db): PDO {
    $dsn = sprintf('mysql:host=%s;port=%d;%scharset=utf8mb4',
        $db['host'], $db['port'], $withDb ? 'dbname=' . $db['name'] . ';' : '');
    return new PDO($dsn, $db['user'], $db['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
};
$deadline = time() + $waitSeconds;
while (true) {
    try {
        $pdo = $connect(false);
        break;
    } catch (PDOException $e) {
        if (time() >= $deadline) {
            $fail('Adatbázis-kapcsolat sikertelen: ' . $e->getMessage());
        }
        sleep(2);
    }
}
try {
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$db['name']}` "
        . 'CHARACTER SET utf8mb4 COLLATE utf8mb4_hungarian_ci');
} catch (PDOException) {
    // Nincs CREATE jogosultság: ha az adatbázis létezik, az elég.
    echo "FIGYELEM: az adatbázis létrehozása nem sikerült (jogosultság?); meglévő adatbázist próbálok.\n";
}
try {
    $pdo = $connect(true);
} catch (PDOException $e) {
    $fail('Az adatbázis nem érhető el: ' . $e->getMessage());
}

// --- Séma / mintaadat ---
require_once APP_ROOT . '/src/SystemMode.php';
$tableCount = (int)$pdo->query(
    'SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE()'
)->fetchColumn();
$usersExist = (int)$pdo->query(
    "SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'"
)->fetchColumn() > 0;
$userCount = $usersExist ? (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() : 0;
$isFresh = $tableCount === 0
    || (!$usersExist && $tableCount <= 2)
    || ($usersExist && $userCount === 0 && $tableCount <= 2);

if ($isFresh) {
    require APP_ROOT . '/tools/seed.php';
    if ($mode === 'demo') {
        syntraiq_seed_demo($pdo, ['preserve_system' => true, 'app_root' => APP_ROOT]);
        echo "Séma és demo mintaadat betöltve.\n";
    } else {
        syntraiq_seed_demo($pdo, [
            'preserve_system' => true,
            'schema_only' => true,
            'app_root' => APP_ROOT,
        ]);
        echo "Séma betöltve mintaadat nélkül (éles mód).\n";
    }
    SystemMode::ensureSchema($pdo);
    if ($company !== '') {
        $pdo->prepare(
            'INSERT INTO settings (setting_key, setting_value) VALUES (\'company_name\', :v)
             ON DUPLICATE KEY UPDATE setting_value = :v'
        )->execute(['v' => $company]);
    } elseif ($mode === 'live') {
        $pdo->exec(
            "INSERT IGNORE INTO settings (setting_key, setting_value)
             VALUES ('company_name', 'Syntraiq MES'), ('default_language', 'hu')"
        );
    }
    SystemMode::setMode($pdo, $mode, 'install');
    SystemMode::audit($pdo, 'installed', 'install', ['mode' => $mode]);
} else {
    // Meglévő telepítés: nem törlünk, módot nem váltunk.
    require APP_ROOT . '/tools/migrate-system.php';
    system_migrate($pdo);
    echo 'Meglévő telepítés észlelve; adat és mód változatlan (aktuális mód: '
        . SystemMode::mode($pdo) . ").\n";
    if ($mode !== SystemMode::mode($pdo)) {
        echo "FIGYELEM: a kért --mode=$mode nem érvényesült meglévő telepítésen. "
            . "Módváltás a felület veszélyzónájában vagy a tools/factory-reset.php-val történik.\n";
    }
}

// --- users.must_change_password oszlop (régebbi sémán is) ---
$usersExist = (int)$pdo->query(
    "SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'"
)->fetchColumn() > 0;
if (!$usersExist) {
    $fail('Nincs users tábla; az adatbázis állapota nem telepíthető automatikusan.');
}
$hasColumn = (int)$pdo->query(
    "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'
       AND COLUMN_NAME = 'must_change_password'"
)->fetchColumn() > 0;
if (!$hasColumn) {
    $pdo->exec('ALTER TABLE users ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0');
}

// --- jenci szuperadmin ---
$stmt = $pdo->prepare('SELECT id, role FROM users WHERE username = ?');
$stmt->execute(['jenci']);
$jenci = $stmt->fetch();
if ($jenci) {
    echo "A jenci fiók már létezik, nem módosítottam.\n";
} else {
    if (is_file($jenciPasswordFile)) {
        $fail("A kezdeti jelszó fájlja már létezik, nem írom felül: $jenciPasswordFile");
    }
    $dir = dirname($jenciPasswordFile);
    if (!is_dir($dir) || !is_writable($dir)) {
        $fail("A kezdeti jelszó könyvtára nem írható: $dir");
    }
    $initial = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
    $pdo->prepare(
        'INSERT INTO users (username, display_name, role, language, password_hash, active, must_change_password)
         VALUES (?, ?, ?, ?, ?, 1, 1)'
    )->execute(['jenci', 'Jenő', 'superadmin', 'hu', password_hash($initial, PASSWORD_DEFAULT)]);
    if (file_put_contents($jenciPasswordFile, $initial . "\n", LOCK_EX) === false) {
        $fail("A jenci fiók létrejött, de a kezdeti jelszó fájlja nem írható: $jenciPasswordFile");
    }
    @chmod($jenciPasswordFile, 0600);
    echo "jenci szuperadmin létrehozva. Kezdeti jelszó: $jenciPasswordFile (0600). "
        . "Első belépéskor kötelező csere, utána a fájl törlendő.\n";
}

echo 'Telepítés kész. Rendszer-mód: ' . SystemMode::mode($pdo) . "\n";
