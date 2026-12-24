<?php
declare(strict_types=1);

/** Közös felületi keret: oldalsáv, fejléc, sötét mód. Nyelvváltó nincs: nyelvet csak belépéskor lehet választani. */
final class View
{
    /** Mód szerinti tagline kulcs (demo: „Demo 2.0”, live: éles rendszer). */
    public static function taglineKey(): string
    {
        global $db;
        return isset($db) && SystemMode::isLive($db)
            ? 'common.app.tagline_live'
            : 'common.app.tagline';
    }

    public static function header(string $titleKey, string $active): void
    {
        global $i18n, $lang;
        $user = $_SESSION['user'] ?? null;
        $nav = [
            ['dashboard', '/', 'common.nav.dashboard', '▦'],
            ['machines', '/machines.php', 'common.nav.machines', '⚙'],
            ['tools', '/tools.php', 'common.nav.tools', '⬢'],
            ['products', '/products.php', 'common.nav.products', '▤'],
            ['production', '/production.php', 'common.nav.production', '▣'],
            ['quality', '/quality.php', 'common.nav.quality', '✓'],
            ['automotive', '/automotive.php', 'common.nav.automotive', '⬣'],
            ['cleanroom', '/cleanroom.php', 'common.nav.cleanroom', '◎'],
            ['setup', '/setup.php', 'common.nav.setup', '◎'],
            ['andon', '/andon.php', 'common.nav.andon', '◉'],
            ['maintenance', '/maintenance.php', 'common.nav.maintenance', '⚒'],
            ['reports', '/reports.php', 'common.nav.reports', '▥'],
            ['oee', '/oee.php', 'common.nav.oee', '◔'],
            ['notifications', '/notifications.php', 'common.nav.notifications', '✉'],
            ['users', '/users.php', 'common.nav.users', '☺'],
            ['settings', '/settings.php', 'common.nav.settings', '⚙'],
            ['orders', '/orders.php', 'common.nav.orders', '☰'],
        ];
        // Menüszűrés szerepkör szerint: amihez nincs olvasási jog, nem jelenik meg.
        $nav = array_values(array_filter($nav, fn($item) => Auth::canRead($item[0])));
        // ERP szekció: csak a kész modulok jelennek meg (fájl létezése alapján).
        $erpNav = array_values(array_filter([
            ['erp', '/erp.php', 'common.nav.erp_overview', '◆'],
            ['partners', '/partners.php', 'common.nav.partners', '☻'],
            ['items', '/items.php', 'common.nav.items', '▦'],
            ['warehouses', '/warehouses.php', 'common.nav.warehouses', '⌂'],
            ['purchase', '/purchase.php', 'common.nav.purchase', '⇥'],
            ['sales', '/sales.php', 'common.nav.sales', '⇤'],
        ], fn($item) => is_file(APP_ROOT . '/public' . $item[1]) && Auth::canRead($item[0])));
        ?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= t($titleKey) ?> · <?= t('common.app.name') ?></title>
<link rel="stylesheet" href="/assets/app.css">
<script>document.documentElement.dataset.theme=localStorage.getItem('theme')||'light';if(localStorage.getItem('sidebar')==='collapsed')document.documentElement.dataset.sidebar='collapsed';</script>
</head>
<body>
<div class="shell">
  <aside class="sidebar" id="sidebar">
    <div class="brand">
      <span class="logo" aria-hidden="true">S</span>
      <span class="brand-text"><strong><?= t('common.app.name') ?></strong><small><?= t(self::taglineKey()) ?></small></span>
    </div>
    <nav aria-label="<?= t('common.nav.label') ?>">
      <?php foreach ($nav as [$key, $url, $label, $icon]): ?>
      <a class="nav-item<?= $active === $key ? ' active' : '' ?>" href="<?= e($url) ?>">
        <span class="nav-icon" aria-hidden="true"><?= $icon ?></span><span class="nav-label"><?= t($label) ?></span>
      </a>
      <?php endforeach; ?>
      <?php if ($erpNav): ?>
      <span class="nav-section"><?= t('common.nav.erp') ?></span>
      <?php foreach ($erpNav as [$key, $url, $label, $icon]): ?>
      <a class="nav-item<?= $active === $key ? ' active' : '' ?>" href="<?= e($url) ?>">
        <span class="nav-icon" aria-hidden="true"><?= $icon ?></span><span class="nav-label"><?= t($label) ?></span>
      </a>
      <?php endforeach; ?>
      <?php endif; ?>
    </nav>
    <button class="collapse-btn" id="collapseBtn" type="button" aria-label="<?= t('common.nav.collapse') ?>">⇤</button>
  </aside>
  <div class="main">
    <header class="topbar">
      <button class="icon-btn menu-btn" id="menuBtn" type="button" aria-label="<?= t('common.nav.label') ?>">☰</button>
      <h1><?= t($titleKey) ?></h1>
      <div class="topbar-actions">
        <button class="icon-btn" id="themeBtn" type="button" aria-label="<?= t('common.theme.toggle') ?>">◐</button>
        <?php if ($user): ?>
        <span class="user-chip"><?= e($user['display_name']) ?> · <?= t('common.role.' . $user['role']) ?></span>
        <a class="btn ghost" href="/logout.php"><?= t('common.auth.logout') ?></a>
        <?php endif; ?>
      </div>
    </header>
    <main class="content">
        <?php
    }

    public static function footer(): void
    {
        global $db;
        $footerKey = isset($db) && SystemMode::isLive($db)
            ? 'common.footer.live'
            : 'common.footer.demo';
        ?>
    </main>
    <footer class="footer"><?= t($footerKey) ?></footer>
  </div>
</div>
<div class="toast" id="toast" role="status" aria-live="polite"></div>
<script src="/assets/app.js"></script>
</body>
</html>
        <?php
    }

    /** Rövid képernyő-súgó a fő képernyőkhöz (nyelvi fájlból). */
    public static function help(string $screen): void
    {
        ?>
<details class="card help">
  <summary><?= t('help.toggle') ?></summary>
  <h2><?= t('help.' . $screen . '.title') ?></h2>
  <p><?= t('help.' . $screen . '.text') ?></p>
</details>
        <?php
    }

    public static function statusBadge(string $status): string
    {
        return '<span class="badge st-' . e($status) . '">' . t('common.status.' . $status) . '</span>';
    }

    /** Inaktív jelölés a listákban. */
    public static function inactiveBadge(): string
    {
        return ' <span class="badge st-inactive">' . t('common.lifecycle.inactive') . '</span>';
    }

    /**
     * Törlés/inaktiválás vagy visszaaktiválás gomb megerősítéssel.
     * A megerősítés szövege előre megmondja, mi történik: hivatkozás
     * nélkül végleges törlés, hivatkozással inaktiválás (visszafordítható).
     * $alwaysDeactivate: felhasználónál mindig inaktiválás.
     * $extraConfirmKey: entitás-specifikus kiegészítés (pl. gépi token).
     */
    public static function lifecycleForm(
        string $url,
        int $id,
        bool $active,
        int $refs,
        string $name,
        bool $alwaysDeactivate = false,
        ?string $extraConfirmKey = null
    ): string {
        if (!$active) {
            $confirm = t('common.lifecycle.confirm_reactivate', ['name' => $name]);
            if ($extraConfirmKey !== null) {
                $confirm .= ' ' . t($extraConfirmKey);
            }
            $action = 'reactivate';
            $label = t('common.action.reactivate');
        } elseif ($alwaysDeactivate || $refs > 0) {
            $confirm = $alwaysDeactivate
                ? t('common.lifecycle.confirm_deactivate_user', ['name' => $name])
                : t('common.lifecycle.confirm_deactivate', ['name' => $name, 'count' => $refs]);
            if ($extraConfirmKey !== null) {
                $confirm .= ' ' . t($extraConfirmKey);
            }
            $action = 'delete';
            $label = t('common.action.deactivate');
        } else {
            $confirm = t('common.lifecycle.confirm_delete', ['name' => $name]);
            $action = 'delete';
            $label = t('common.action.delete');
        }
        return '<form method="post" action="' . e($url) . '" style="margin:0;display:inline"'
            . ' onsubmit="return confirm(' . e(json_encode($confirm, JSON_UNESCAPED_UNICODE)) . ')">'
            . csrf_field()
            . '<input type="hidden" name="action" value="' . $action . '">'
            . '<input type="hidden" name="id" value="' . $id . '">'
            . '<button class="btn ghost" type="submit">' . $label . '</button></form>';
    }
}
