<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
require APP_ROOT . '/src/AutoExtensions.php';
requireLogin();
Auth::requirePage('automotive');

/**
 * PPAP csatolmány jogosultságos letöltése. A fájl a storage/uploads/ppap
 * könyvtárban van véletlen névvel, közvetlenül nem érhető el webről;
 * csak bejelentkezett, automotive olvasási joggal rendelkező
 * felhasználó töltheti le, mindig csatolmányként (attachment).
 */

$id = (int)($_GET['id'] ?? 0);
$attachment = null;
try {
    $attachment = $id > 0 ? AutoExtensions::attachmentById($db, $id) : null;
} catch (PDOException) {
    $attachment = null;
}
$path = $attachment !== null ? AutoExtensions::attachmentPath($attachment) : null;

if ($attachment === null || $path === null) {
    http_response_code(404);
    View::header('autoext.attachment.title', 'automotive');
    ?>
<section class="card">
  <h2><?= t('autoext.attachment.not_found.title') ?></h2>
  <p><?= t('autoext.attachment.not_found.text') ?></p>
  <p><a class="btn primary" href="/automotive-extensions.php"><?= t('autoext.back') ?></a></p>
</section>
    <?php
    View::footer();
    exit;
}

// Csak az engedélyezett MIME lista szolgálható ki, a tárolt érték
// ellenére is; minden más application/octet-stream lesz.
$extension = strtolower(pathinfo((string)$attachment['stored_name'], PATHINFO_EXTENSION));
$mime = (string)$attachment['mime_type'];
if (!isset(AutoExtensions::ATTACHMENT_TYPES[$extension])
    || !in_array($mime, AutoExtensions::ATTACHMENT_TYPES[$extension], true)) {
    $mime = 'application/octet-stream';
}

$originalName = (string)$attachment['original_name'];
$asciiName = preg_replace('/[^\x20-\x7E]/', '_', $originalName) ?: 'attachment';
$asciiName = str_replace(['"', '\\'], '_', $asciiName);

header('Content-Type: ' . $mime);
header('Content-Disposition: attachment; filename="' . $asciiName
    . '"; filename*=UTF-8\'\'' . rawurlencode($originalName));
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($path);
exit;
