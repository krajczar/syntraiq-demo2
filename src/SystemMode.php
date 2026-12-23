<?php
declare(strict_types=1);

/**
 * Rendszer-mód: demo vagy live (éles).
 *
 * A mód a settings tábla app_mode kulcsában él. Biztonságos alapértelmezés
 * a demo: hiányzó tábla/kulcs vagy ismeretlen érték esetén is demo a mód,
 * így egy félkész telepítés sosem viselkedik véletlenül élesként — és
 * fordítva, éles mód csak kifejezett beállítással (nullázó, telepítő)
 * jöhet létre.
 *
 * Az audit események a system_events táblába kerülnek; ez a tábla és a
 * settings a nullázást/demo-visszaállítást is túléli.
 */
final class SystemMode
{
    public const DEMO = 'demo';
    public const LIVE = 'live';

    /** Egy kérésen belüli gyorsítótár (PDO-objektumonként). */
    private static ?int $cachedPdoId = null;
    private static ?string $cachedMode = null;

    /** settings + system_events tábla létrehozása, ha még nincs (idempotens). */
    public static function ensureSchema(PDO $db): void
    {
        $db->exec(
            'CREATE TABLE IF NOT EXISTS settings (
                setting_key VARCHAR(80) PRIMARY KEY,
                setting_value VARCHAR(255) NOT NULL
            ) ENGINE=InnoDB'
        );
        $db->exec(
            'CREATE TABLE IF NOT EXISTS system_events (
                id BIGINT AUTO_INCREMENT PRIMARY KEY,
                event_type VARCHAR(80) NOT NULL,
                username VARCHAR(50) NULL,
                details TEXT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_system_events_type_time (event_type, created_at)
            ) ENGINE=InnoDB'
        );
    }

    /** Aktuális mód: 'demo' vagy 'live'. Hiányzó beállításnál demo. */
    public static function mode(PDO $db): string
    {
        $pdoId = spl_object_id($db);
        if (self::$cachedPdoId === $pdoId && self::$cachedMode !== null) {
            return self::$cachedMode;
        }
        $mode = self::DEMO;
        try {
            $stmt = $db->prepare("SELECT setting_value FROM settings WHERE setting_key = 'app_mode'");
            $stmt->execute();
            $value = $stmt->fetchColumn();
            if ($value === self::LIVE) {
                $mode = self::LIVE;
            }
        } catch (PDOException) {
            // Még nincs settings tábla (telepítés előtt): biztonságos alap a demo.
            $mode = self::DEMO;
        }
        self::$cachedPdoId = $pdoId;
        self::$cachedMode = $mode;
        return $mode;
    }

    public static function isDemo(PDO $db): bool
    {
        return self::mode($db) === self::DEMO;
    }

    public static function isLive(PDO $db): bool
    {
        return self::mode($db) === self::LIVE;
    }

    /**
     * Mód beállítása (settings upsert) + audit esemény.
     * Csak a nullázó, a demo-visszaállítás és a telepítő hívja.
     */
    public static function setMode(PDO $db, string $mode, string $username = '', bool $audit = true): void
    {
        if ($mode !== self::DEMO && $mode !== self::LIVE) {
            throw new InvalidArgumentException("Ismeretlen rendszer-mód: $mode");
        }
        self::ensureSchema($db);
        $previous = self::mode($db);
        $db->prepare(
            'INSERT INTO settings (setting_key, setting_value) VALUES (\'app_mode\', :v)
             ON DUPLICATE KEY UPDATE setting_value = :v'
        )->execute(['v' => $mode]);
        self::$cachedPdoId = spl_object_id($db);
        self::$cachedMode = $mode;
        if ($audit && $previous !== $mode) {
            self::audit($db, 'mode_changed', $username, ['from' => $previous, 'to' => $mode]);
        }
    }

    /** Audit esemény rögzítése a system_events táblába. */
    public static function audit(PDO $db, string $eventType, string $username = '', array $details = []): void
    {
        self::ensureSchema($db);
        $db->prepare(
            'INSERT INTO system_events (event_type, username, details) VALUES (:type, :user, :details)'
        )->execute([
            'type' => $eventType,
            'user' => $username !== '' ? $username : null,
            'details' => $details
                ? json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : null,
        ]);
    }
}
