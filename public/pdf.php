<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
require APP_ROOT . '/src/Pdf.php';
requireLogin();
Auth::requirePdf((string)($_GET['doc'] ?? ''));

$doc = $_GET['doc'] ?? '';
[$filename, $content] = match ($doc) {
    'shift' => Pdf::shiftReport($db),
    'certificate' => Pdf::qualityCertificate($db),
    'oee' => Pdf::oeeReport($db),
    'vda' => Pdf::vdaLabel($db, (int)($_GET['id'] ?? 0)),
    default => [null, null],
};
if ($filename === null) {
    http_response_code(404);
    exit;
}
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . strlen($content));
echo $content;
