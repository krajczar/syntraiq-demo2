<?php
declare(strict_types=1);

/**
 * Gyári nullázó és demo-visszaállítás.
 *
 * Biztonsági szabályok:
 * - Csak a jenci szuperadmin hívhatja; ezt a szolgáltatás is ellenőrzi,
 *   nem csak a felület (a CLI is jenci nevében fut).
 * - Minden művelet előtt teljes SQL-mentés készül a storage/backups alá
 *   (0600 joggal). Mentés nélkül nincs nullázás.
 * - A settings és a system_events tábla túléli mindkét műveletet:
 *   a szervezeti beállítások és az auditnapló megmaradnak.
 * - A jenci fiók (jelszó-hash-sel együtt) mindkét művelet után megmarad,
 *   aktív szuperadminként.
 *
 * A TRUNCATE/DDL MariaDB-ben implicit commitot okoz, ezért a művelet
 * nem vonható vissza tranzakcióval — a mentés az egyetlen visszaút.
 */
final class FactoryReset
{
    public const SUPERADMIN_USERNAME = 'jenci';

    /** Ezek a táblák nem ürülnek ki nullázáskor/demo-visszaállításkor. */
    private const PRESERVED_TABLES = ['settings', 'system_events'];

    /**
     * Teljes SQL-mentés (séma + adatok) PHP-ból, mysqldump nélkül.
     * A fájl jelszó-hash-eket és token-hash-eket is tartalmaz, ezért
     * 0600 joggal készül, és érzékeny adatként kezelendő.
     * Visszaadja a mentésfájl abszolút útját.
     */
    public static function backup(PDO $db, ?string $backupDir = null): string
    {
        $dir = $backupDir ?? self::appRoot() . '/storage/backups';
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new RuntimeException("A mentési könyvtár nem hozható létre: $dir");
        }
        $base = 'syntraiq-backup-' . date('Ymd-His');
        $path = $dir . '/' . $base . '.sql';
        $handle = @fopen($path, 'xb');
        if ($handle === false) {
            $path = $dir . '/' . $base . '-' . bin2hex(random_bytes(3)) . '.sql';
            $handle = @fopen($path, 'xb');
        }
        if ($handle === false) {
            throw new RuntimeException("A mentésfájl nem hozható létre: $path");
        }
        @chmod($path, 0600);

        // InnoDB táblák konzisztens pillanatképe egy tranzakcióban,
        // hogy párhuzamos írás ne keveredjen a mentésbe.
        $ownTransaction = !$db->inTransaction();
        if ($ownTransaction) {
            $db->beginTransaction();
        }
        try {
            $database = (string)$db->query('SELECT DATABASE()')->fetchColumn();
            self::write($handle, "-- Syntraiq mentés (séma + adatok)\n");
            self::write($handle, '-- Készült: ' . date('Y-m-d H:i:s') . "\n");
            self::write($handle, "-- Adatbázis: $database\n");
            self::write($handle, "-- Figyelem: a fájl jelszó- és token-hash-eket tartalmaz.\n");
            self::write($handle, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");

            foreach (self::tables($db) as $table) {
                self::backupTable($db, $handle, $table);
            }
            foreach (self::views($db) as $view) {
                $row = $db->query('SHOW CREATE VIEW ' . self::quoteIdent($view))->fetch(PDO::FETCH_ASSOC);
                $create = $row['Create View'] ?? null;
                if (is_string($create) && $create !== '') {
                    self::write($handle, 'DROP VIEW IF EXISTS ' . self::quoteIdent($view) . ";\n$create;\n\n");
                }
            }
            self::write($handle, "SET FOREIGN_KEY_CHECKS=1;\n");
            if (!fflush($handle)) {
                throw new RuntimeException("A mentés írása sikertelen: $path");
            }
        } catch (Throwable $e) {
            fclose($handle);
            @unlink($path); // félkész mentés ne maradjon visszaútként feltüntetve
            if ($ownTransaction && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
        fclose($handle);
        if ($ownTransaction && $db->inTransaction()) {
            $db->commit();
        }
        return $path;
    }

    /**
     * Nullázás éles (live) módba: minden üzleti adat törlődik, csak a
     * jenci szuperadmin, a settings és az auditnapló marad.
     *
     * @return array{backup:string, mode:string, warnings:string[]}
     */
    public static function resetToLive(PDO $db, string $username): array
    {
        self::assertSuperadmin($db, $username);
        SystemMode::ensureSchema($db);
        $backup = self::backup($db);

        try {
            self::truncateBusinessTables($db, keepUsersTable: true);
            $db->prepare('DELETE FROM users WHERE username <> :u')
                ->execute(['u' => self::SUPERADMIN_USERNAME]);
            $db->prepare(
                "UPDATE users SET role = 'superadmin', active = 1 WHERE username = :u"
            )->execute(['u' => self::SUPERADMIN_USERNAME]);
            self::resetUsersAutoIncrement($db);
        } catch (Throwable $e) {
            self::auditQuietly($db, 'factory_reset_failed', $username, $backup, $e);
            throw new RuntimeException(
                'A nullázás megszakadt. Mentés: ' . $backup . ' — ' . $e->getMessage(),
                0,
                $e
            );
        }

        $warnings = [];
        // Gépi tokenek nyers listája és feltöltött fájlok: a mentés után törlődnek.
        $tokenFile = self::appRoot() . '/storage/machine-tokens.txt';
        if (is_file($tokenFile) && !@unlink($tokenFile)) {
            $warnings[] = 'A machine-tokens.txt nem törölhető: ' . $tokenFile;
        }
        foreach (self::clearDirectory(self::appRoot() . '/storage/uploads') as $warning) {
            $warnings[] = $warning;
        }

        SystemMode::setMode($db, SystemMode::LIVE, $username);
        SystemMode::audit($db, 'factory_reset_to_live', $username, [
            'backup' => basename($backup),
            'warnings' => $warnings,
        ]);
        return ['backup' => $backup, 'mode' => SystemMode::LIVE, 'warnings' => $warnings];
    }

    /**
     * Demo mintaadatok visszaállítása: az üzleti táblák kiürülnek, a
     * mintaadat a seed logikával töltődik újra. A jenci fiók, a settings
     * és az auditnapló megmarad; a mód demo lesz.
     *
     * Az $afterSeed hook a mintaadat betöltése után fut (pl. bővítő
     * modulok migrációja/mintaadata); a PDO-t kapja paraméterként.
     *
     * @return array{backup:string, mode:string, warnings:string[]}
     */
    public static function restoreDemo(PDO $db, string $username, ?callable $afterSeed = null): array
    {
        self::assertSuperadmin($db, $username);
        SystemMode::ensureSchema($db);
        $jenci = self::superadminRow($db);
        $settings = $db->query('SELECT setting_key, setting_value FROM settings')
            ->fetchAll(PDO::FETCH_KEY_PAIR);
        $backup = self::backup($db);

        try {
            self::truncateBusinessTables($db, keepUsersTable: true);
            $db->prepare('DELETE FROM users WHERE username <> :u')
                ->execute(['u' => self::SUPERADMIN_USERNAME]);
            self::resetUsersAutoIncrement($db);

            if (!function_exists('syntraiq_seed_demo')) {
                require self::appRoot() . '/tools/seed.php';
            }
            syntraiq_seed_demo($db, ['preserve_system' => true, 'app_root' => self::appRoot()]);

            // jenci és settings visszaállítása a seed után is (biztos, ami biztos):
            // a seed preserve módban nem bántja őket, de a sor létezését és a
            // szervezeti beállításokat itt garantáljuk.
            self::restoreSuperadmin($db, $jenci);
            $upsert = $db->prepare(
                'INSERT INTO settings (setting_key, setting_value) VALUES (:k, :v)
                 ON DUPLICATE KEY UPDATE setting_value = :v'
            );
            foreach ($settings as $key => $value) {
                if ($key !== 'app_mode') {
                    $upsert->execute(['k' => $key, 'v' => $value]);
                }
            }
            // A mód már a hook előtt demo, hogy a bővítő migrációk is
            // mintaadattal futhassanak; az audit a hook után kerül be.
            SystemMode::setMode($db, SystemMode::DEMO, $username, audit: false);

            if ($afterSeed !== null) {
                $afterSeed($db);
                self::restoreSuperadmin($db, $jenci);
            }
        } catch (Throwable $e) {
            self::auditQuietly($db, 'demo_restore_failed', $username, $backup, $e);
            throw new RuntimeException(
                'A demo-visszaállítás megszakadt. Mentés: ' . $backup . ' — ' . $e->getMessage(),
                0,
                $e
            );
        }

        SystemMode::audit($db, 'demo_restored', $username, ['backup' => basename($backup)]);
        return ['backup' => $backup, 'mode' => SystemMode::DEMO, 'warnings' => []];
    }

    /** Csak jenci, és csak létező, aktív szuperadmin sorral. */
    private static function assertSuperadmin(PDO $db, string $username): void
    {
        if ($username !== self::SUPERADMIN_USERNAME) {
            throw new RuntimeException('Ezt a műveletet csak a jenci szuperadmin végezheti el.');
        }
        $row = self::superadminRow($db);
        if (($row['role'] ?? '') !== 'superadmin' || !(int)($row['active'] ?? 0)) {
            throw new RuntimeException('A jenci fiók nem aktív szuperadmin; a művelet nem indítható.');
        }
    }

    private static function superadminRow(PDO $db): array
    {
        if (!in_array('users', self::tables($db), true)) {
            throw new RuntimeException('Nincs users tábla; a rendszer nincs telepítve.');
        }
        $stmt = $db->prepare('SELECT * FROM users WHERE username = :u');
        $stmt->execute(['u' => self::SUPERADMIN_USERNAME]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new RuntimeException('A jenci fiók nem létezik; a művelet nem indítható.');
        }
        return $row;
    }

    /** jenci sor garantálása a seed/hook után (szerepkör, aktivitás, hash). */
    private static function restoreSuperadmin(PDO $db, array $jenci): void
    {
        $stmt = $db->prepare('SELECT id FROM users WHERE username = :u');
        $stmt->execute(['u' => self::SUPERADMIN_USERNAME]);
        if ($stmt->fetchColumn() === false) {
            $columns = array_keys($jenci);
            $sql = 'INSERT INTO users (' . implode(', ', array_map(self::quoteIdent(...), $columns)) . ')'
                . ' VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')';
            $db->prepare($sql)->execute(array_values($jenci));
        }
        $db->prepare(
            "UPDATE users SET role = 'superadmin', active = 1, password_hash = :hash WHERE username = :u"
        )->execute(['hash' => $jenci['password_hash'], 'u' => self::SUPERADMIN_USERNAME]);
    }

    /**
     * Minden tábla ürítése dinamikusan, a megőrzöttek (settings,
     * system_events) és kérésre a users kivételével. A TRUNCATE az
     * AUTO_INCREMENT számlálót is nullázza.
     */
    private static function truncateBusinessTables(PDO $db, bool $keepUsersTable): void
    {
        $skip = self::PRESERVED_TABLES;
        if ($keepUsersTable) {
            $skip[] = 'users';
        }
        $db->exec('SET FOREIGN_KEY_CHECKS=0');
        try {
            foreach (self::tables($db) as $table) {
                if (!in_array($table, $skip, true)) {
                    $db->exec('TRUNCATE TABLE ' . self::quoteIdent($table));
                }
            }
        } finally {
            $db->exec('SET FOREIGN_KEY_CHECKS=1');
        }
    }

    /** users AUTO_INCREMENT a megmaradó legnagyobb id utánra. */
    private static function resetUsersAutoIncrement(PDO $db): void
    {
        try {
            $max = (int)$db->query('SELECT COALESCE(MAX(id), 0) FROM users')->fetchColumn();
            $db->exec('ALTER TABLE users AUTO_INCREMENT = ' . ($max + 1));
        } catch (PDOException) {
            // Nem kritikus: a számláló magasabban marad, működési hiba nincs.
        }
    }

    /** @return string[] alaptáblák nevei */
    private static function tables(PDO $db): array
    {
        $rows = $db->query(
            "SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'
             ORDER BY TABLE_NAME"
        )->fetchAll(PDO::FETCH_COLUMN);
        return array_map('strval', $rows);
    }

    /** @return string[] nézetek nevei */
    private static function views(PDO $db): array
    {
        $rows = $db->query(
            "SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'VIEW'
             ORDER BY TABLE_NAME"
        )->fetchAll(PDO::FETCH_COLUMN);
        return array_map('strval', $rows);
    }

    /** Egy tábla sémája + adatai INSERT-ekben, soronként streamelve. */
    private static function backupTable(PDO $db, $handle, string $table): void
    {
        $quoted = self::quoteIdent($table);
        $row = $db->query("SHOW CREATE TABLE $quoted")->fetch(PDO::FETCH_ASSOC);
        $create = $row['Create Table'] ?? null;
        if (!is_string($create) || $create === '') {
            throw new RuntimeException("A tábla sémája nem olvasható: $table");
        }
        self::write($handle, "DROP TABLE IF EXISTS $quoted;\n$create;\n");

        $columns = [];
        foreach ($db->query("SHOW COLUMNS FROM $quoted")->fetchAll(PDO::FETCH_ASSOC) as $column) {
            $columns[(string)$column['Field']] = strtolower((string)$column['Type']);
        }
        if (!$columns) {
            self::write($handle, "\n");
            return;
        }
        $columnList = implode(', ', array_map(self::quoteIdent(...), array_keys($columns)));

        // Nagy táblánál (telemetria) se töltsük be az egészet memóriába.
        $previousBuffered = null;
        if (defined('PDO::MYSQL_ATTR_USE_BUFFERED_QUERY')) {
            $previousBuffered = $db->getAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY);
            $db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
        }
        try {
            $stmt = $db->query("SELECT * FROM $quoted");
            $batch = [];
            while (($data = $stmt->fetch(PDO::FETCH_ASSOC)) !== false) {
                $values = [];
                foreach ($columns as $name => $type) {
                    $values[] = self::sqlValue($db, $data[$name] ?? null, $type);
                }
                $batch[] = '(' . implode(', ', $values) . ')';
                if (count($batch) >= 200) {
                    self::write($handle, "INSERT INTO $quoted ($columnList) VALUES\n"
                        . implode(",\n", $batch) . ";\n");
                    $batch = [];
                }
            }
            $stmt->closeCursor();
            if ($batch) {
                self::write($handle, "INSERT INTO $quoted ($columnList) VALUES\n"
                    . implode(",\n", $batch) . ";\n");
            }
        } finally {
            if ($previousBuffered !== null) {
                $db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, $previousBuffered);
            }
        }
        self::write($handle, "\n");
    }

    /** Érték SQL-literálként, oszloptípus alapján. */
    private static function sqlValue(PDO $db, mixed $value, string $type): string
    {
        if ($value === null) {
            return 'NULL';
        }
        $value = (string)$value;
        if (preg_match('/^(tinyint|smallint|mediumint|int|bigint|decimal|numeric|float|double|real|year)\b/', $type)
            && is_numeric($value)) {
            return $value;
        }
        if (preg_match('/^(blob|tinyblob|mediumblob|longblob|binary|varbinary)\b/', $type)) {
            return "X'" . bin2hex($value) . "'";
        }
        if (str_starts_with($type, 'bit')) {
            $int = is_numeric($value) ? (int)$value : (strlen($value) ? ord($value[strlen($value) - 1]) : 0);
            return "b'" . decbin($int) . "'";
        }
        return $db->quote($value);
    }

    /** Könyvtár tartalmának törlése (a könyvtár marad). @return string[] figyelmeztetések */
    private static function clearDirectory(string $dir): array
    {
        if (!is_dir($dir)) {
            return [];
        }
        $root = realpath(self::appRoot() . '/storage');
        $real = realpath($dir);
        if ($root === false || $real === false || !str_starts_with($real, $root)) {
            return ['A feltöltések könyvtára nem biztonságos útvonal, nem töröltem: ' . $dir];
        }
        $warnings = [];
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($real, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $path = $item->getPathname();
            $ok = ($item->isDir() && !$item->isLink()) ? @rmdir($path) : @unlink($path);
            if (!$ok) {
                $warnings[] = 'Nem törölhető: ' . $path;
            }
        }
        return $warnings;
    }

    private static function auditQuietly(PDO $db, string $event, string $username, string $backup, Throwable $e): void
    {
        try {
            SystemMode::audit($db, $event, $username, [
                'backup' => basename($backup),
                'error' => $e->getMessage(),
            ]);
        } catch (Throwable) {
            // Az eredeti hiba a fontos; audit-hiba ne fedje el.
        }
    }

    private static function quoteIdent(string $ident): string
    {
        return '`' . str_replace('`', '``', $ident) . '`';
    }

    /** @param resource $handle */
    private static function write($handle, string $text): void
    {
        if (fwrite($handle, $text) === false) {
            throw new RuntimeException('A mentés írása sikertelen (lemezhiba?).');
        }
    }

    private static function appRoot(): string
    {
        return defined('APP_ROOT') ? APP_ROOT : dirname(__DIR__);
    }
}
