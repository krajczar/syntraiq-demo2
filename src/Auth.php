<?php
declare(strict_types=1);

/**
 * Szerepkör-jogosultságok (Jenő kérése, 2026-12-21).
 *
 * Szerepkörök: admin, operator (gyártás), quality (minőség),
 * maintenance (karbantartás), manager (vezetőség, csak olvasás),
 * viewer (néző, csak olvasás).
 * A mátrix oldalszintű olvasási és írási jogot ad; a menüszűrés,
 * az oldalszintű ellenőrzés és a POST-ellenőrzés is ebből dolgozik.
 * A pontos mátrix a README-ben is szerepel táblázattal.
 */
final class Auth
{
    /** Kiosztható szerepkörök. A superadmin nem kiosztható: csak a védett jenci fiók. */
    public const ROLES = ['admin', 'operator', 'quality', 'maintenance', 'manager', 'viewer'];
    public const SUPERADMIN = 'superadmin';

    /** Olvasási jog oldalanként. Az admin minden oldalt olvashat. */
    private const READ = [
        'dashboard'     => ['admin', 'operator', 'quality', 'maintenance', 'manager', 'viewer'],
        'machines'      => ['admin', 'operator', 'quality', 'maintenance', 'manager', 'viewer'],
        'tools'         => ['admin', 'operator', 'quality', 'maintenance', 'manager', 'viewer'],
        'products'      => ['admin', 'operator', 'quality', 'maintenance', 'manager', 'viewer'],
        'production'    => ['admin', 'operator', 'quality', 'maintenance', 'manager', 'viewer'],
        'orders'        => ['admin', 'operator', 'quality', 'manager', 'viewer'],
        'quality'       => ['admin', 'operator', 'quality', 'manager', 'viewer'],
        'automotive'    => ['admin', 'operator', 'quality', 'manager', 'viewer'],
        'cleanroom'     => ['admin', 'operator', 'quality', 'maintenance', 'manager', 'viewer'],
        'setup'         => ['admin', 'operator', 'quality', 'maintenance', 'manager', 'viewer'],
        'andon'         => ['admin', 'operator', 'quality', 'maintenance', 'manager', 'viewer'],
        'maintenance'   => ['admin', 'operator', 'maintenance', 'manager', 'viewer'],
        'reports'       => ['admin', 'quality', 'maintenance', 'manager', 'viewer'],
        'oee'           => ['admin', 'operator', 'quality', 'maintenance', 'manager', 'viewer'],
        'notifications' => ['admin', 'quality', 'maintenance', 'manager'],
        'users'         => ['admin'],
        'settings'      => ['admin'],
        'erp'           => ['admin', 'manager', 'viewer'],
        'partners'      => ['admin', 'manager', 'viewer'],
        'items'         => ['admin', 'manager', 'viewer'],
        'warehouses'    => ['admin', 'manager', 'viewer'],
        'purchase'      => ['admin', 'manager', 'viewer'],
        'sales'         => ['admin', 'manager', 'viewer'],
    ];

    /** Írási (módosító űrlap/POST) jog oldalanként. */
    private const WRITE = [
        // Gépek oldal: felvétel/szerkesztés és gépi API-token, adminnal.
        'machines'      => ['admin'],
        'tools'         => ['admin', 'maintenance'],
        'products'      => ['admin'],
        'production'    => ['admin', 'operator'],
        'orders'        => ['admin', 'operator'],
        'quality'       => ['admin', 'quality'],
        'automotive'    => ['admin', 'quality', 'operator'],
        'cleanroom'     => ['admin', 'quality', 'operator', 'maintenance'],
        'maintenance'   => ['admin', 'maintenance'],
        'andon'         => ['admin', 'operator', 'quality', 'maintenance'],
        // OEE oldal: állásidő-esemény rögzítése gyártás/karbantartás.
        'oee'           => ['admin', 'operator', 'maintenance'],
        'notifications' => ['admin'],
        'users'         => ['admin'],
        'settings'      => ['admin'],
        'partners'      => ['admin'],
        'items'         => ['admin'],
        'warehouses'    => ['admin'],
        'purchase'      => ['admin'],
        'sales'         => ['admin'],
    ];

    /** PDF-dokumentumok olvasási joga dokumentumtípusonként. */
    private const PDF = [
        'shift'       => ['admin', 'operator', 'quality', 'maintenance', 'manager', 'viewer'],
        'oee'         => ['admin', 'quality', 'maintenance', 'manager', 'viewer'],
        'certificate' => ['admin', 'quality', 'manager', 'viewer'],
        'vda'         => ['admin', 'operator', 'quality', 'manager', 'viewer'],
    ];

    public static function role(): string
    {
        $role = $_SESSION['user']['role'] ?? '';
        return ($role === self::SUPERADMIN || in_array($role, self::ROLES, true)) ? $role : 'viewer';
    }

    public static function isSuperadmin(): bool
    {
        return self::role() === self::SUPERADMIN;
    }

    public static function canRead(string $page): bool
    {
        return self::isSuperadmin() || in_array(self::role(), self::READ[$page] ?? [], true);
    }

    public static function canWrite(string $page): bool
    {
        return self::isSuperadmin() || in_array(self::role(), self::WRITE[$page] ?? [], true);
    }

    public static function canPdf(string $doc): bool
    {
        return self::isSuperadmin() || in_array(self::role(), self::PDF[$doc] ?? [], true);
    }

    /** Oldalszintű ellenőrzés: jogosulatlan elérésnél honosított 403 oldal. */
    public static function requirePage(string $page): void
    {
        if (!self::canRead($page)) {
            self::forbidden($page);
        }
    }

    /** Műveleti ellenőrzés POST előtt: írásjog nélkül 403. */
    public static function requireWrite(string $page): void
    {
        if (!self::canWrite($page)) {
            self::forbidden($page);
        }
    }

    /** Törlés/inaktiválás minden oldalon csak adminnak (2026-12-23). */
    public static function requireAdmin(string $page): void
    {
        if (!self::isSuperadmin() && self::role() !== 'admin') {
            self::forbidden($page);
        }
    }

    public static function requirePdf(string $doc): void
    {
        if (!self::canPdf($doc)) {
            self::forbidden('reports');
        }
    }

    private static function forbidden(string $page): never
    {
        http_response_code(403);
        View::header('common.forbidden.title', $page);
        ?>
<section class="card">
  <h2><?= t('common.forbidden.title') ?></h2>
  <p><?= t('common.forbidden.text', ['role' => t('common.role.' . self::role())]) ?></p>
  <p><a class="btn primary" href="/"><?= t('common.forbidden.back') ?></a></p>
</section>
        <?php
        View::footer();
        exit;
    }
}
