<?php
declare(strict_types=1);

/**
 * Nyelvi alrendszer — Syntraiq Demo 2.0
 *
 * Nyelvi fájlok: lang/<nyelv>/<modul>.php, PHP tömböt adnak vissza.
 * Kulcsforma: modul.terulet.elem (pl. machines.list.title).
 * Tartaléknyelv: angol. Hiányzó kulcs naplózódik.
 * Új nyelv felvétele: lang/<uj-nyelv>/ könyvtár létrehozása ugyanazokkal
 * a fájlokkal és kulcsokkal — kódmódosítás nem kell.
 */
final class I18n
{
    public const FALLBACK = 'en';
    public const DEFAULT_LANG = 'hu';

    private string $lang;
    /** @var array<string,string|array<string,string>> */
    private array $strings = [];
    /** @var array<string,string|array<string,string>> */
    private array $fallbackStrings = [];
    private string $logFile;

    public function __construct(string $lang, string $langDir, string $logFile)
    {
        $this->lang = $lang;
        $this->logFile = $logFile;
        $this->strings = self::loadDir($langDir . '/' . $lang);
        $this->fallbackStrings = $lang === self::FALLBACK
            ? $this->strings
            : self::loadDir($langDir . '/' . self::FALLBACK);
    }

    /** @return string[] elérhető nyelvek a lang/ könyvtár alapján */
    public static function availableLanguages(string $langDir): array
    {
        $langs = [];
        foreach (glob($langDir . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $langs[] = basename($dir);
        }
        sort($langs);
        return $langs;
    }

    /** Nyelvválasztás: ?lang= > cookie > Accept-Language > alapértelmezés. */
    public static function detect(string $langDir): string
    {
        $available = self::availableLanguages($langDir);
        $requested = $_GET['lang'] ?? $_COOKIE['lang'] ?? null;
        if (is_string($requested) && in_array($requested, $available, true)) {
            if (isset($_GET['lang'])) {
                setcookie('lang', $requested, [
                    'expires' => time() + 365 * 86400,
                    'path' => '/',
                    'samesite' => 'Lax',
                ]);
            }
            return $requested;
        }
        $accept = $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '';
        foreach (explode(',', $accept) as $part) {
            $code = strtolower(substr(trim($part), 0, 2));
            if (in_array($code, $available, true)) {
                return $code;
            }
        }
        return in_array(self::DEFAULT_LANG, $available, true) ? self::DEFAULT_LANG : self::FALLBACK;
    }

    public function lang(): string
    {
        return $this->lang;
    }

    /**
     * Fordítás kulcs alapján.
     * Paraméterek névvel: t('orders.remaining', ['count' => 5])
     * Többes szám: ha a szöveg tömb ('one'/'other'), a {count} paraméter dönt.
     * A paraméterértékek escape-elve kerülnek be.
     */
    public function t(string $key, array $params = []): string
    {
        $value = $this->strings[$key] ?? null;
        if ($value === null) {
            $value = $this->fallbackStrings[$key] ?? null;
            $this->logMissing($key, $value === null ? 'missing_everywhere' : 'fallback_used');
            if ($value === null) {
                return $key;
            }
        }
        if (is_array($value)) {
            $count = (int)($params['count'] ?? 0);
            $value = $value[$this->pluralForm($count)] ?? $value['other'] ?? $key;
        }
        foreach ($params as $name => $paramValue) {
            $value = str_replace(
                '{' . $name . '}',
                htmlspecialchars((string)$paramValue, ENT_QUOTES, 'UTF-8'),
                $value
            );
        }
        return $value;
    }

    /** Többesszám-szabály nyelvenként. Magyar: egy alak. Angol: one/other. */
    private function pluralForm(int $count): string
    {
        return match ($this->lang) {
            'hu' => 'other',
            default => $count === 1 ? 'one' : 'other',
        };
    }

    private function logMissing(string $key, string $reason): void
    {
        $dir = dirname($this->logFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents(
            $this->logFile,
            date('c') . "\t{$this->lang}\t{$reason}\t{$key}\n",
            FILE_APPEND | LOCK_EX
        );
    }

    /** @return array<string,string|array<string,string>> */
    private static function loadDir(string $dir): array
    {
        $strings = [];
        foreach (glob($dir . '/*.php') ?: [] as $file) {
            $data = require $file;
            if (is_array($data)) {
                $strings = array_merge($strings, $data);
            }
        }
        return $strings;
    }
}
