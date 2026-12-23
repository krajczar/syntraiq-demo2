<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
require APP_ROOT . '/src/AutoExtensions.php';
requireLogin();
Auth::requirePage('automotive');

/**
 * Autóipari bővítések egy oldalon: EDIFACT fájlszintű DELFOR/DESADV,
 * SSCC/VDA 4994 jellegű címke, PPAP csatolmány és élő kapcsolatok,
 * beszállítói PPAP/SCAR, CSR nyilvántartás.
 * Az EDIFACT nem szolgáltatói kapcsolat: fájl letöltés/feltöltés.
 */

$errors = [];
$notice = null;
$canWrite = Auth::canWrite('automotive');
$userName = (string)($_SESSION['user']['display_name'] ?? $_SESSION['user']['username'] ?? '');

$dbErrorKey = function (PDOException $e): string {
    $sqlState = (string)$e->getCode();
    $mysqlCode = (int)($e->errorInfo[1] ?? 0);
    if ($sqlState === '42S02' || $mysqlCode === 1146) {
        return 'autoext.error.migration';
    }
    if ($sqlState === '23000' || $mysqlCode === 1062) {
        return 'autoext.error.duplicate';
    }
    return 'autoext.error.generic';
};

// --- Letöltések (olvasási jog elég, állapotot nem módosítanak) ---
if (($_GET['download'] ?? '') === 'edi') {
    $type = strtoupper((string)($_GET['type'] ?? ''));
    try {
        $file = AutoExtensions::generateEdifact($db, (int)($_GET['id'] ?? 0), $type);
    } catch (PDOException) {
        $file = null;
    }
    if ($file === null) {
        http_response_code(404);
        View::header('autoext.title', 'automotive');
        echo '<section class="card"><p>' . t('autoext.error.not_found') . '</p>'
            . '<p><a class="btn primary" href="/automotive-extensions.php">'
            . t('autoext.back') . '</a></p></section>';
        View::footer();
        exit;
    }
    header('Content-Type: text/plain; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $file['filename'] . '"');
    header('Content-Length: ' . strlen($file['content']));
    header('X-Content-Type-Options: nosniff');
    echo $file['content'];
    exit;
}
if (($_GET['download'] ?? '') === 'zpl') {
    try {
        $label = AutoExtensions::ssccLabelById($db, (int)($_GET['id'] ?? 0));
    } catch (PDOException) {
        $label = null;
    }
    if ($label === null) {
        http_response_code(404);
        View::header('autoext.title', 'automotive');
        echo '<section class="card"><p>' . t('autoext.error.not_found') . '</p>'
            . '<p><a class="btn primary" href="/automotive-extensions.php">'
            . t('autoext.back') . '</a></p></section>';
        View::footer();
        exit;
    }
    $zpl = AutoExtensions::buildZpl($label, [
        'partner' => t('autoext.sscc.label.partner'),
        'product' => t('autoext.sscc.label.product'),
        'lot' => t('autoext.sscc.label.lot'),
        'qty' => t('autoext.sscc.label.qty'),
        'date' => t('autoext.sscc.label.date'),
        'sscc' => t('autoext.sscc.label.sscc'),
        'title' => t('autoext.sscc.label.title'),
    ]);
    header('Content-Type: text/plain; charset=utf-8');
    header('Content-Disposition: attachment; filename="sscc-' . $label['sscc'] . '.zpl"');
    header('Content-Length: ' . strlen($zpl));
    header('X-Content-Type-Options: nosniff');
    echo $zpl;
    exit;
}

// --- POST műveletek ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    Auth::requireWrite('automotive');
    $action = (string)($_POST['action'] ?? '');
    $dueRaw = trim((string)($_POST['due_date'] ?? ''));
    $dueDate = AutoExtensions::validDate($dueRaw);
    $dueInvalid = $dueRaw !== '' && $dueDate === null;
    try {
        if ($action === 'edi_upload') {
            $file = $_FILES['edi_file'] ?? [];
            $fileError = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
            $originalName = basename(str_replace('\\', '/', (string)($file['name'] ?? '')));
            $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
            if ($fileError === UPLOAD_ERR_NO_FILE) {
                $errors[] = t('autoext.edi.error.no_file');
            } elseif ($fileError === UPLOAD_ERR_INI_SIZE || $fileError === UPLOAD_ERR_FORM_SIZE) {
                $errors[] = t('autoext.edi.error.too_large');
            } elseif ($fileError !== UPLOAD_ERR_OK
                || empty($file['tmp_name']) || !is_uploaded_file((string)$file['tmp_name'])) {
                $errors[] = t('autoext.edi.error.upload_failed');
            } elseif (!in_array($extension, ['edi', 'txt'], true)) {
                $errors[] = t('autoext.edi.error.bad_extension', ['detail' => $extension]);
            } elseif ((int)($file['size'] ?? 0) > 1048576) {
                $errors[] = t('autoext.edi.error.too_large');
            } else {
                $content = file_get_contents((string)$file['tmp_name']);
                $result = AutoExtensions::importEdifact($db, $content === false ? '' : $content);
                if ($result['ok']) {
                    $first = $result['messages'][0] ?? [];
                    $notice = t('autoext.edi.upload.saved', [
                        'codes' => implode(', ', $result['created']),
                        'type' => (string)($first['type'] ?? ''),
                        'reference' => (string)($first['reference'] ?? ''),
                    ]);
                } else {
                    $key = 'autoext.edi.error.' . (string)$result['error'];
                    $errors[] = t($key, ['detail' => (string)$result['detail']]);
                }
            }
        } elseif ($action === 'sscc_create') {
            $result = AutoExtensions::createSsccLabel(
                $db, (int)($_POST['finished_lot_id'] ?? 0), $userName
            );
            if ($result['ok']) {
                $notice = t('autoext.sscc.saved', ['sscc' => (string)$result['label']['sscc']]);
            } else {
                $errors[] = t('autoext.sscc.error.' . (string)$result['error']);
            }
        } elseif ($action === 'ppap_upload') {
            $result = AutoExtensions::storePpapAttachment(
                $db, (int)($_POST['ppap_id'] ?? 0), $_FILES['attachment'] ?? [], $userName
            );
            if ($result['ok']) {
                $notice = t('autoext.ppap.saved',
                    ['name' => (string)$result['attachment']['original_name']]);
            } else {
                $errors[] = t('autoext.ppap.error.' . (string)$result['error'],
                    ['detail' => (string)$result['detail']]);
            }
        } elseif ($action === 'ppap_link') {
            $type = (string)($_POST['link_type'] ?? '');
            $targetField = [
                'pfmea' => 'pfmea_item_id',
                'control_plan' => 'control_plan_item_id',
                'msa' => 'msa_study_id',
            ][$type] ?? '';
            $result = AutoExtensions::createPpapLink(
                $db, (int)($_POST['ppap_id'] ?? 0), $type,
                $targetField !== '' ? (int)($_POST[$targetField] ?? 0) : 0,
                trim((string)($_POST['note'] ?? '')), $userName
            );
            if ($result['ok']) {
                $notice = t('autoext.links.saved');
            } else {
                $errors[] = t('autoext.links.error.' . (string)$result['error']);
            }
        } elseif ($action === 'ppap_unlink') {
            $notice = AutoExtensions::deletePpapLink($db, (int)($_POST['id'] ?? 0))
                ? t('autoext.links.removed')
                : null;
            if ($notice === null) {
                $errors[] = t('autoext.error.not_found');
            }
        } elseif ($action === 'supplier_ppap_create') {
            if ((int)($_POST['partner_id'] ?? 0) <= 0) {
                $errors[] = t('autoext.error.required');
            } elseif ($dueInvalid) {
                $errors[] = t('autoext.error.date');
            } else {
                $code = AutoExtensions::createSupplierPpap(
                    $db, (int)$_POST['partner_id'],
                    (int)($_POST['product_id'] ?? 0) ?: null,
                    (int)($_POST['level'] ?? 3),
                    (string)($_POST['status'] ?? 'requested'),
                    $dueDate,
                    trim((string)($_POST['owner'] ?? '')),
                    trim((string)($_POST['note'] ?? ''))
                );
                $notice = t('autoext.supplier.ppap.saved', ['code' => $code]);
            }
        } elseif ($action === 'supplier_ppap_status') {
            if ($dueInvalid) {
                $errors[] = t('autoext.error.date');
            } elseif (AutoExtensions::updateSupplierPpap(
                $db, (int)($_POST['id'] ?? 0), (string)($_POST['status'] ?? ''),
                $dueDate, trim((string)($_POST['owner'] ?? ''))
            )) {
                $notice = t('autoext.supplier.ppap.update.saved');
            } else {
                $errors[] = t('autoext.error.not_found');
            }
        } elseif ($action === 'scar_create') {
            $title = trim((string)($_POST['title'] ?? ''));
            if ((int)($_POST['partner_id'] ?? 0) <= 0 || $title === '') {
                $errors[] = t('autoext.error.required');
            } elseif ($dueInvalid) {
                $errors[] = t('autoext.error.date');
            } else {
                $code = AutoExtensions::createScar(
                    $db, (int)$_POST['partner_id'],
                    (int)($_POST['supplier_ppap_id'] ?? 0) ?: null,
                    $title,
                    trim((string)($_POST['description'] ?? '')),
                    (string)($_POST['severity'] ?? 'major'),
                    $dueDate,
                    trim((string)($_POST['owner'] ?? ''))
                );
                $notice = t('autoext.scar.saved', ['code' => $code]);
            }
        } elseif ($action === 'scar_update') {
            if ($dueInvalid) {
                $errors[] = t('autoext.error.date');
            } else {
                $result = AutoExtensions::updateScar(
                    $db, (int)($_POST['id'] ?? 0),
                    (string)($_POST['status'] ?? ''),
                    trim((string)($_POST['response'] ?? '')),
                    trim((string)($_POST['corrective_action'] ?? '')),
                    $dueDate,
                    trim((string)($_POST['owner'] ?? ''))
                );
                if ($result['ok']) {
                    $notice = t('autoext.scar.update.saved');
                } else {
                    $errors[] = t('autoext.scar.error.' . (string)$result['error']);
                }
            }
        } elseif ($action === 'csr_create') {
            $requirement = trim((string)($_POST['requirement'] ?? ''));
            $partnerId = (int)($_POST['partner_id'] ?? 0) ?: null;
            $customerName = trim((string)($_POST['customer_name'] ?? ''));
            if ($requirement === '' || ($partnerId === null && $customerName === '')) {
                $errors[] = t('autoext.error.required');
            } elseif ($dueInvalid) {
                $errors[] = t('autoext.error.date');
            } else {
                $code = AutoExtensions::createCsr(
                    $db, $partnerId, $customerName, $requirement,
                    trim((string)($_POST['source'] ?? '')),
                    trim((string)($_POST['version'] ?? '')),
                    (string)($_POST['compliance_status'] ?? 'not_assessed'),
                    trim((string)($_POST['owner'] ?? '')),
                    $dueDate,
                    trim((string)($_POST['note'] ?? ''))
                );
                $notice = t('autoext.csr.saved', ['code' => $code]);
            }
        } elseif ($action === 'csr_status') {
            if ($dueInvalid) {
                $errors[] = t('autoext.error.date');
            } elseif (AutoExtensions::updateCsr(
                $db, (int)($_POST['id'] ?? 0),
                (string)($_POST['compliance_status'] ?? ''),
                trim((string)($_POST['owner'] ?? '')), $dueDate
            )) {
                $notice = t('autoext.csr.update.saved');
            } else {
                $errors[] = t('autoext.error.not_found');
            }
        }
    } catch (PDOException $e) {
        $errors[] = t($dbErrorKey($e));
    }
}

// --- Adatok ---
$ediMessages = [];
$finishedLots = [];
$ppaps = [];
$partners = [];
$products = [];
$pfmeas = [];
$controlPlan = [];
$msas = [];
try {
    $ediMessages = Industry::ediMessages($db, 100);
    $finishedLots = Industry::finishedLots($db);
    $ppaps = Industry::ppapPackages($db);
    $partners = Data::partners($db);
    $products = Data::products($db);
    $pfmeas = Industry::pfmeaItems($db);
    $controlPlan = Industry::controlPlanItems($db);
    $msas = Industry::msaStudies($db);
} catch (PDOException $e) {
    $errors[] = t($dbErrorKey($e));
}

$ssccLabels = [];
$attachments = [];
$ppapLinks = [];
$linkSuggestions = [];
$supplierPpaps = [];
$scars = [];
$csrRequirements = [];
$migrationMissing = false;
try {
    $ssccLabels = AutoExtensions::ssccLabels($db);
    $attachments = AutoExtensions::ppapAttachments($db);
    $ppapLinks = AutoExtensions::ppapLinks($db);
    $linkSuggestions = AutoExtensions::ppapLinkSuggestions($db);
    $supplierPpaps = AutoExtensions::supplierPpaps($db);
    $scars = AutoExtensions::supplierScars($db);
    $csrRequirements = AutoExtensions::csrRequirements($db);
} catch (PDOException $e) {
    $migrationMissing = true;
    $errors[] = t($dbErrorKey($e));
}

$prefixInfo = AutoExtensions::companyPrefix($db);
$suppliers = array_values(array_filter($partners,
    fn($p) => in_array($p['type'] ?? '', ['supplier', 'both'], true)));
if ($suppliers === []) {
    $suppliers = $partners;
}
$customers = array_values(array_filter($partners,
    fn($p) => in_array($p['type'] ?? '', ['customer', 'both'], true)));
if ($customers === []) {
    $customers = $partners;
}
$previewLabel = null;
$previewId = (int)($_GET['label'] ?? 0);
foreach ($ssccLabels as $label) {
    if ($previewId > 0 && (int)$label['id'] === $previewId) {
        $previewLabel = $label;
        break;
    }
}
if ($previewLabel === null && $ssccLabels !== []) {
    $previewLabel = $ssccLabels[0];
}
$openScars = count(array_filter($scars, fn($s) => $s['status'] !== 'closed'));
$openCsr = count(array_filter($csrRequirements,
    fn($c) => in_array($c['compliance_status'], ['not_assessed', 'partial', 'non_compliant'], true)));
$ppapLabel = fn(array $pp): string => trim(
    (string)($pp['product_code'] ?? '') . ' · ' . (string)($pp['product_name'] ?? '—')
    . ' · ' . (string)($pp['partner_name'] ?? '—')
);
$formatSize = function (int $bytes) use ($fmt): string {
    if ($bytes >= 1048576) {
        return $fmt->number($bytes / 1048576, 1) . ' ' . t('autoext.unit.mb');
    }
    return $fmt->number(max(1, (int)round($bytes / 1024))) . ' ' . t('autoext.unit.kb');
};

View::header('autoext.title', 'automotive');
?>
<?php if ($notice): ?><p class="notice success" data-toast="<?= e($notice) ?>"><?= e($notice) ?></p><?php endif; ?>
<?php foreach (array_unique($errors) as $error): ?><p class="notice error"><?= e($error) ?></p><?php endforeach; ?>
<p class="muted"><?= t('autoext.intro') ?></p>
<p>
  <a class="btn ghost" href="#edi"><?= t('autoext.nav.edi') ?></a>
  <a class="btn ghost" href="#sscc"><?= t('autoext.nav.sscc') ?></a>
  <a class="btn ghost" href="#ppap"><?= t('autoext.nav.ppap') ?></a>
  <a class="btn ghost" href="#supplier"><?= t('autoext.nav.supplier') ?></a>
  <a class="btn ghost" href="#csr"><?= t('autoext.nav.csr') ?></a>
  <a class="btn ghost" href="/automotive.php"><?= t('automotive.title') ?></a>
</p>

<section class="kpi-grid">
  <article class="card kpi"><span class="kpi-label"><?= t('autoext.kpi.sscc_labels') ?></span>
    <span class="kpi-value"><?= $fmt->number(count($ssccLabels)) ?></span></article>
  <article class="card kpi"><span class="kpi-label"><?= t('autoext.kpi.attachments') ?></span>
    <span class="kpi-value"><?= $fmt->number(count($attachments)) ?></span></article>
  <article class="card kpi"><span class="kpi-label"><?= t('autoext.kpi.supplier_ppap') ?></span>
    <span class="kpi-value"><?= $fmt->number(count($supplierPpaps)) ?></span></article>
  <article class="card kpi"><span class="kpi-label"><?= t('autoext.kpi.open_scar') ?></span>
    <span class="kpi-value"><?= $fmt->number($openScars) ?></span></article>
  <article class="card kpi"><span class="kpi-label"><?= t('autoext.kpi.open_csr') ?></span>
    <span class="kpi-value"><?= $fmt->number($openCsr) ?></span></article>
</section>

<section class="card table-card" id="edi">
  <h2><?= t('autoext.edi.title') ?></h2>
  <p class="muted"><?= t('autoext.edi.help') ?></p>

  <h3><?= t('autoext.edi.generate.title') ?></h3>
  <?php if ($ediMessages === []): ?>
  <p class="muted"><?= t('autoext.edi.empty') ?></p>
  <?php else: ?>
  <form method="get" class="form-grid">
    <input type="hidden" name="download" value="edi">
    <label><?= t('autoext.edi.col.message') ?><select name="id">
      <?php foreach ($ediMessages as $edi): ?>
      <option value="<?= (int)$edi['id'] ?>"><?= e($edi['code']) ?> ·
        <?= t('automotive.edi.type.' . $edi['type']) ?> ·
        <?= e($edi['partner_name'] ?? '—') ?> · <?= e($edi['product_name'] ?? '—') ?> ·
        <?= $fmt->number((int)$edi['qty']) ?></option>
      <?php endforeach; ?>
    </select></label>
    <label><?= t('automotive.col.type') ?><select name="type">
      <option value="DELFOR">DELFOR</option>
      <option value="DESADV">DESADV</option>
    </select></label>
    <div class="form-actions"><button class="btn primary" type="submit"><?= t('autoext.edi.download') ?></button></div>
  </form>

  <table>
    <thead><tr><th><?= t('automotive.col.code') ?></th><th><?= t('automotive.col.type') ?></th>
    <th><?= t('automotive.col.customer') ?></th><th><?= t('automotive.col.product') ?></th>
    <th><?= t('automotive.col.finished_lot') ?></th><th class="num"><?= t('automotive.col.qty') ?></th>
    <th><?= t('automotive.col.due') ?></th><th><?= t('automotive.col.status') ?></th>
    <th><?= t('automotive.col.reference') ?></th><th><?= t('automotive.col.actions') ?></th></tr></thead>
    <tbody>
    <?php foreach (array_slice($ediMessages, 0, 20) as $edi): ?>
    <tr><td><strong><?= e($edi['code']) ?></strong></td>
    <td><?= t('automotive.edi.type.' . $edi['type']) ?></td>
    <td><?= e($edi['partner_name'] ?? '—') ?></td><td><?= e($edi['product_name'] ?? '—') ?></td>
    <td><?= e($edi['finished_code'] ?? '—') ?></td>
    <td class="num"><?= $fmt->number((int)$edi['qty']) ?></td>
    <td><?= $fmt->date($edi['due_date']) ?></td>
    <td><?= t('automotive.edi.status.' . $edi['status']) ?></td>
    <td><?= e($edi['reference']) ?></td>
    <td><a href="/automotive-extensions.php?download=edi&amp;id=<?= (int)$edi['id'] ?>&amp;type=DELFOR">DELFOR</a> ·
        <a href="/automotive-extensions.php?download=edi&amp;id=<?= (int)$edi['id'] ?>&amp;type=DESADV">DESADV</a></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <?php if ($canWrite): ?>
  <h3><?= t('autoext.edi.upload.title') ?></h3>
  <p class="muted"><?= t('autoext.edi.upload.help') ?></p>
  <form method="post" enctype="multipart/form-data" class="form-grid" novalidate><?= csrf_field() ?>
    <input type="hidden" name="action" value="edi_upload">
    <label><?= t('autoext.edi.upload.file') ?>
      <input type="file" name="edi_file" accept=".edi,.txt" required></label>
    <div class="form-actions"><button class="btn primary" type="submit"><?= t('autoext.edi.upload.button') ?></button></div>
  </form>
  <?php endif; ?>
</section>

<section class="card table-card" id="sscc">
  <h2><?= t('autoext.sscc.title') ?></h2>
  <p class="muted"><?= t('autoext.sscc.help') ?></p>
  <p class="notice <?= $prefixInfo['is_demo'] ? 'error' : 'success' ?>">
    <?= t($prefixInfo['is_demo'] ? 'autoext.sscc.demo_prefix' : 'autoext.sscc.real_prefix',
          ['prefix' => $prefixInfo['prefix']]) ?>
  </p>

  <?php if ($canWrite): ?>
  <form method="post" class="form-grid" novalidate><?= csrf_field() ?>
    <input type="hidden" name="action" value="sscc_create">
    <label><?= t('autoext.sscc.select_lot') ?><select name="finished_lot_id" required>
      <?php foreach ($finishedLots as $lot): ?>
      <option value="<?= (int)$lot['id'] ?>"><?= e($lot['code']) ?> ·
        <?= e($lot['product_name'] ?? '—') ?> · <?= e($lot['partner_name'] ?? '—') ?> ·
        <?= $fmt->number((int)$lot['qty']) ?></option>
      <?php endforeach; ?>
    </select></label>
    <div class="form-actions"><button class="btn primary" type="submit"><?= t('autoext.sscc.create') ?></button></div>
  </form>
  <?php endif; ?>

  <?php if ($ssccLabels === []): ?>
  <p class="muted"><?= t('autoext.sscc.empty') ?></p>
  <?php else: ?>
  <table>
    <thead><tr><th><?= t('autoext.sscc.col.sscc') ?></th><th><?= t('automotive.col.customer') ?></th>
    <th><?= t('automotive.col.product') ?></th><th><?= t('automotive.col.finished_lot') ?></th>
    <th class="num"><?= t('automotive.col.qty') ?></th><th><?= t('autoext.col.created') ?></th>
    <th><?= t('automotive.col.actions') ?></th></tr></thead>
    <tbody>
    <?php foreach ($ssccLabels as $label): ?>
    <tr><td><strong><?= e($label['sscc']) ?></strong>
      <?php if ((int)$label['is_demo_prefix']): ?><span class="badge st-setup"><?= t('autoext.sscc.demo_badge') ?></span><?php endif; ?></td>
    <td><?= e($label['partner_name'] ?: '—') ?></td>
    <td><?= e(trim((string)$label['product_code'] . ' ' . (string)$label['product_name'])) ?></td>
    <td><?= e($label['lot_code']) ?></td>
    <td class="num"><?= $fmt->number((int)$label['qty']) ?></td>
    <td><?= $fmt->dateTime($label['created_at']) ?><br>
        <small class="muted"><?= e($label['created_by']) ?></small></td>
    <td><a href="/automotive-extensions.php?label=<?= (int)$label['id'] ?>#sscc"><?= t('autoext.sscc.zpl_preview') ?></a> ·
        <a href="/automotive-extensions.php?download=zpl&amp;id=<?= (int)$label['id'] ?>"><?= t('autoext.sscc.download_zpl') ?></a></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <?php if ($previewLabel !== null): ?>
  <h3><?= t('autoext.sscc.preview.title') ?></h3>
  <div class="grid-2">
    <article class="card">
      <p><strong><?= t('autoext.sscc.label.title') ?></strong></p>
      <p><?= t('autoext.sscc.label.partner') ?>: <strong><?= e($previewLabel['partner_name'] ?: '—') ?></strong><br>
      <?= t('autoext.sscc.label.product') ?>:
        <strong><?= e(trim((string)$previewLabel['product_code'] . ' ' . (string)$previewLabel['product_name'])) ?></strong><br>
      <?= t('autoext.sscc.label.lot') ?>: <strong><?= e($previewLabel['lot_code']) ?></strong><br>
      <?= t('autoext.sscc.label.qty') ?>: <strong><?= $fmt->number((int)$previewLabel['qty']) ?></strong><br>
      <?= t('autoext.sscc.label.date') ?>: <?= $fmt->date($previewLabel['created_at']) ?><br>
      <?= t('autoext.sscc.label.sscc') ?>: <strong>(00)<?= e($previewLabel['sscc']) ?></strong></p>
      <p><a class="btn primary" href="/automotive-extensions.php?download=zpl&amp;id=<?= (int)$previewLabel['id'] ?>">
        <?= t('autoext.sscc.download_zpl') ?></a></p>
    </article>
    <article class="card">
      <p><strong><?= t('autoext.sscc.zpl_preview') ?></strong></p>
      <pre><?= e(AutoExtensions::buildZpl($previewLabel, [
          'partner' => t('autoext.sscc.label.partner'),
          'product' => t('autoext.sscc.label.product'),
          'lot' => t('autoext.sscc.label.lot'),
          'qty' => t('autoext.sscc.label.qty'),
          'date' => t('autoext.sscc.label.date'),
          'sscc' => t('autoext.sscc.label.sscc'),
          'title' => t('autoext.sscc.label.title'),
      ])) ?></pre>
    </article>
  </div>
  <?php endif; ?>
</section>

<section class="card table-card" id="ppap">
  <h2><?= t('autoext.ppap.title') ?></h2>

  <h3><?= t('autoext.ppap.attachments.title') ?></h3>
  <p class="muted"><?= t('autoext.ppap.attachments.help') ?></p>
  <?php if ($canWrite): ?>
  <form method="post" enctype="multipart/form-data" class="form-grid" novalidate><?= csrf_field() ?>
    <input type="hidden" name="action" value="ppap_upload">
    <input type="hidden" name="MAX_FILE_SIZE" value="<?= AutoExtensions::ATTACHMENT_MAX_BYTES ?>">
    <label><?= t('automotive.col.ppap_package') ?><select name="ppap_id" required>
      <?php foreach ($ppaps as $pp): ?>
      <option value="<?= (int)$pp['id'] ?>"><?= e($ppapLabel($pp)) ?> ·
        <?= t('automotive.ppap.status.' . $pp['status']) ?></option>
      <?php endforeach; ?>
    </select></label>
    <label><?= t('autoext.ppap.col.file') ?>
      <input type="file" name="attachment" accept=".pdf,.png,.jpg,.jpeg,.txt,.csv,.xlsx,.docx" required></label>
    <div class="form-actions"><button class="btn primary" type="submit"><?= t('autoext.ppap.upload.button') ?></button></div>
  </form>
  <?php endif; ?>

  <?php if ($attachments === []): ?>
  <p class="muted"><?= t('autoext.ppap.empty') ?></p>
  <?php else: ?>
  <table>
    <thead><tr><th><?= t('autoext.ppap.col.file') ?></th><th><?= t('automotive.col.ppap_package') ?></th>
    <th class="num"><?= t('autoext.ppap.col.size') ?></th><th><?= t('autoext.ppap.col.uploaded_by') ?></th>
    <th><?= t('autoext.ppap.col.uploaded_at') ?></th><th><?= t('automotive.col.actions') ?></th></tr></thead>
    <tbody>
    <?php foreach ($attachments as $attachment): ?>
    <tr><td><strong><?= e($attachment['original_name']) ?></strong><br>
        <small class="muted"><?= e($attachment['mime_type']) ?></small></td>
    <td><?= e(trim((string)($attachment['product_code'] ?? '') . ' · '
        . (string)($attachment['product_name'] ?? '—') . ' · '
        . (string)($attachment['partner_name'] ?? '—'))) ?></td>
    <td class="num"><?= $formatSize((int)$attachment['size_bytes']) ?></td>
    <td><?= e($attachment['uploaded_by']) ?></td>
    <td><?= $fmt->dateTime($attachment['created_at']) ?></td>
    <td><a href="/ppap-attachment.php?id=<?= (int)$attachment['id'] ?>"><?= t('autoext.ppap.download') ?></a></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <h3><?= t('autoext.links.title') ?></h3>
  <p class="muted"><?= t('autoext.links.help') ?></p>
  <?php if ($canWrite): ?>
  <details><summary><?= t('autoext.links.new') ?></summary>
    <form method="post" class="form-grid" novalidate><?= csrf_field() ?>
      <input type="hidden" name="action" value="ppap_link">
      <label><?= t('automotive.col.ppap_package') ?><select name="ppap_id" required>
        <?php foreach ($ppaps as $pp): ?>
        <option value="<?= (int)$pp['id'] ?>"><?= e($ppapLabel($pp)) ?></option>
        <?php endforeach; ?>
      </select></label>
      <label><?= t('autoext.links.col.type') ?><select name="link_type">
        <?php foreach (AutoExtensions::LINK_TYPES as $linkType): ?>
        <option value="<?= e($linkType) ?>"><?= t('autoext.links.type.' . $linkType) ?></option>
        <?php endforeach; ?>
      </select></label>
      <label><?= t('autoext.links.type.pfmea') ?><select name="pfmea_item_id">
        <option value="0">—</option>
        <?php foreach ($pfmeas as $pf): ?>
        <option value="<?= (int)$pf['id'] ?>"><?= e($pf['product_name'] ?? '—') ?> ·
          <?= e($pf['process_step']) ?> · <?= e($pf['failure_mode']) ?></option>
        <?php endforeach; ?>
      </select></label>
      <label><?= t('autoext.links.type.control_plan') ?><select name="control_plan_item_id">
        <option value="0">—</option>
        <?php foreach ($controlPlan as $cp): ?>
        <option value="<?= (int)$cp['id'] ?>"><?= e($cp['product_name'] ?? '—') ?> ·
          <?= e($cp['characteristic']) ?> · <?= e($cp['spec']) ?></option>
        <?php endforeach; ?>
      </select></label>
      <label><?= t('autoext.links.type.msa') ?><select name="msa_study_id">
        <option value="0">—</option>
        <?php foreach ($msas as $msa): ?>
        <option value="<?= (int)$msa['id'] ?>"><?= e($msa['gauge_name']) ?> ·
          <?= e($msa['characteristic']) ?></option>
        <?php endforeach; ?>
      </select></label>
      <label><?= t('autoext.col.note') ?><input type="text" name="note" maxlength="250"></label>
      <p class="muted"><?= t('autoext.links.select_target_help') ?></p>
      <div class="form-actions"><button class="btn primary" type="submit"><?= t('common.action.save') ?></button></div>
    </form>
  </details>
  <?php endif; ?>

  <h4><?= t('autoext.links.suggestions.title') ?></h4>
  <p class="muted"><?= t('autoext.links.suggestions.help') ?></p>
  <?php if ($linkSuggestions === []): ?>
  <p class="muted"><?= t('autoext.links.suggestions.empty') ?></p>
  <?php else: ?>
  <table>
    <thead><tr><th><?= t('automotive.col.product') ?></th><th><?= t('autoext.links.col.type') ?></th>
    <th><?= t('autoext.links.col.target') ?></th>
    <?php if ($canWrite): ?><th><?= t('automotive.col.actions') ?></th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($linkSuggestions as $suggestion): ?>
    <tr><td><?= e($suggestion['product_label']) ?></td>
    <td><?= t('autoext.links.type.' . $suggestion['type']) ?></td>
    <td><?= e($suggestion['label']) ?> <small class="muted"><?= e($suggestion['detail']) ?></small></td>
    <?php if ($canWrite): ?><td>
      <form method="post" class="inline-form" novalidate><?= csrf_field() ?>
        <input type="hidden" name="action" value="ppap_link">
        <input type="hidden" name="ppap_id" value="<?= (int)$suggestion['ppap_id'] ?>">
        <input type="hidden" name="link_type" value="<?= e($suggestion['type']) ?>">
        <input type="hidden" name="<?= $suggestion['type'] === 'pfmea' ? 'pfmea_item_id'
            : ($suggestion['type'] === 'control_plan' ? 'control_plan_item_id' : 'msa_study_id') ?>"
            value="<?= (int)$suggestion['target_id'] ?>">
        <button class="btn ghost" type="submit"><?= t('autoext.links.suggestions.link') ?></button>
      </form></td><?php endif; ?></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <h4><?= t('autoext.links.linked.title') ?></h4>
  <?php if ($ppapLinks === []): ?>
  <p class="muted"><?= t('autoext.links.empty') ?></p>
  <?php else: ?>
  <table>
    <thead><tr><th><?= t('automotive.col.ppap_package') ?></th><th><?= t('autoext.links.col.type') ?></th>
    <th><?= t('autoext.links.col.target') ?></th><th><?= t('autoext.col.note') ?></th>
    <th><?= t('autoext.col.created') ?></th>
    <?php if ($canWrite): ?><th><?= t('automotive.col.actions') ?></th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($ppapLinks as $link): ?>
    <tr><td><?= e(trim((string)($link['product_code'] ?? '') . ' · '
        . (string)($link['product_name'] ?? '—') . ' · '
        . (string)($link['partner_name'] ?? '—'))) ?></td>
    <td><?= t('autoext.links.type.' . $link['link_type']) ?></td>
    <td><?= e($link['target_label'] ?? '—') ?>
        <small class="muted"><?= e($link['target_detail'] ?? '') ?></small></td>
    <td><?= e($link['note']) ?></td>
    <td><?= $fmt->date($link['created_at']) ?><br>
        <small class="muted"><?= e($link['created_by']) ?></small></td>
    <?php if ($canWrite): ?><td>
      <form method="post" class="inline-form" novalidate><?= csrf_field() ?>
        <input type="hidden" name="action" value="ppap_unlink">
        <input type="hidden" name="id" value="<?= (int)$link['id'] ?>">
        <button class="btn ghost" type="submit"><?= t('autoext.links.unlink') ?></button>
      </form></td><?php endif; ?></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</section>

<section class="card table-card" id="supplier">
  <h2><?= t('autoext.supplier.title') ?></h2>

  <h3><?= t('autoext.supplier.ppap.title') ?></h3>
  <?php if ($supplierPpaps === []): ?>
  <p class="muted"><?= t('autoext.supplier.ppap.empty') ?></p>
  <?php else: ?>
  <table>
    <thead><tr><th><?= t('automotive.col.code') ?></th><th><?= t('automotive.col.supplier') ?></th>
    <th><?= t('automotive.col.product') ?></th><th><?= t('automotive.col.level') ?></th>
    <th><?= t('automotive.col.status') ?></th><th><?= t('automotive.col.due') ?></th>
    <th><?= t('automotive.col.owner') ?></th><th><?= t('autoext.col.note') ?></th>
    <?php if ($canWrite): ?><th><?= t('automotive.col.actions') ?></th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($supplierPpaps as $sp): ?>
    <tr><td><strong><?= e($sp['code']) ?></strong></td>
    <td><?= e($sp['partner_name'] ?? '—') ?> <small class="muted">(<?= e($sp['partner_code'] ?? '') ?>)</small></td>
    <td><?= e(trim((string)($sp['product_code'] ?? '') . ' ' . (string)($sp['product_name'] ?? '—'))) ?></td>
    <td><?= (int)$sp['level'] ?></td>
    <td><?= t('autoext.supplier.status.' . $sp['status']) ?></td>
    <td><?= $fmt->date($sp['due_date']) ?></td><td><?= e($sp['owner']) ?></td>
    <td><?= e($sp['note']) ?></td>
    <?php if ($canWrite): ?><td>
      <form method="post" class="inline-form" novalidate><?= csrf_field() ?>
        <input type="hidden" name="action" value="supplier_ppap_status">
        <input type="hidden" name="id" value="<?= (int)$sp['id'] ?>">
        <select name="status" aria-label="<?= t('automotive.col.status') ?>">
          <?php foreach (AutoExtensions::SUPPLIER_PPAP_STATUSES as $status): ?>
          <option value="<?= e($status) ?>"<?= $sp['status'] === $status ? ' selected' : '' ?>>
            <?= t('autoext.supplier.status.' . $status) ?></option>
          <?php endforeach; ?>
        </select>
        <input type="date" name="due_date" value="<?= e($sp['due_date'] ?? '') ?>"
               aria-label="<?= t('automotive.col.due') ?>">
        <input type="text" name="owner" value="<?= e($sp['owner']) ?>"
               aria-label="<?= t('automotive.col.owner') ?>">
        <button class="btn ghost" type="submit"><?= t('common.action.save') ?></button>
      </form></td><?php endif; ?></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <?php if ($canWrite): ?>
  <details><summary><?= t('autoext.supplier.ppap.new') ?></summary>
    <form method="post" class="form-grid" novalidate><?= csrf_field() ?>
      <input type="hidden" name="action" value="supplier_ppap_create">
      <label><?= t('automotive.col.supplier') ?><select name="partner_id" required>
        <?php foreach ($suppliers as $partner): ?>
        <option value="<?= (int)$partner['id'] ?>"><?= e($partner['name']) ?>
          (<?= e($partner['code']) ?>)</option>
        <?php endforeach; ?>
      </select></label>
      <label><?= t('automotive.col.product') ?><select name="product_id">
        <option value="0">—</option>
        <?php foreach ($products as $product): ?>
        <option value="<?= (int)$product['id'] ?>"><?= e($product['code']) ?> ·
          <?= e($product['name']) ?></option>
        <?php endforeach; ?>
      </select></label>
      <label><?= t('automotive.col.level') ?>
        <input type="number" name="level" min="1" max="5" value="3"></label>
      <label><?= t('automotive.col.status') ?><select name="status">
        <?php foreach (AutoExtensions::SUPPLIER_PPAP_STATUSES as $status): ?>
        <option value="<?= e($status) ?>"><?= t('autoext.supplier.status.' . $status) ?></option>
        <?php endforeach; ?>
      </select></label>
      <label><?= t('automotive.col.due') ?><input type="date" name="due_date"></label>
      <label><?= t('automotive.col.owner') ?><input type="text" name="owner" maxlength="100"></label>
      <label><?= t('autoext.col.note') ?><input type="text" name="note" maxlength="500"></label>
      <div class="form-actions"><button class="btn primary" type="submit"><?= t('common.action.save') ?></button></div>
    </form>
  </details>
  <?php endif; ?>

  <h3><?= t('autoext.scar.title') ?></h3>
  <p class="muted"><?= t('autoext.scar.gate.help') ?></p>
  <?php if ($scars === []): ?>
  <p class="muted"><?= t('autoext.scar.empty') ?></p>
  <?php else: ?>
  <table>
    <thead><tr><th><?= t('automotive.col.code') ?></th><th><?= t('automotive.col.supplier') ?></th>
    <th><?= t('automotive.col.title') ?></th><th><?= t('autoext.scar.col.severity') ?></th>
    <th><?= t('automotive.col.status') ?></th><th><?= t('autoext.scar.col.issued') ?></th>
    <th><?= t('automotive.col.due') ?></th><th><?= t('automotive.col.owner') ?></th>
    <th><?= t('autoext.scar.col.response') ?></th>
    <th><?= t('autoext.scar.col.corrective_action') ?></th>
    <?php if ($canWrite): ?><th><?= t('automotive.col.actions') ?></th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($scars as $scar): ?>
    <tr><td><strong><?= e($scar['code']) ?></strong>
      <?php if (!empty($scar['supplier_ppap_code'])): ?>
      <br><small class="muted"><?= e($scar['supplier_ppap_code']) ?></small><?php endif; ?></td>
    <td><?= e($scar['partner_name'] ?? '—') ?></td>
    <td><?= e($scar['title']) ?>
      <?php if (trim((string)$scar['description']) !== ''): ?>
      <br><small class="muted"><?= e($scar['description']) ?></small><?php endif; ?></td>
    <td><?= t('autoext.scar.severity.' . $scar['severity']) ?></td>
    <td><?= t('autoext.scar.status.' . $scar['status']) ?></td>
    <td><?= $fmt->date($scar['issued_date']) ?></td>
    <td><?= $fmt->date($scar['due_date']) ?></td>
    <td><?= e($scar['owner']) ?></td>
    <td><?= e($scar['response'] ?: '—') ?></td>
    <td><?= e($scar['corrective_action'] ?: '—') ?></td>
    <?php if ($canWrite): ?><td>
      <details><summary><?= t('common.action.edit') ?></summary>
      <form method="post" novalidate><?= csrf_field() ?>
        <input type="hidden" name="action" value="scar_update">
        <input type="hidden" name="id" value="<?= (int)$scar['id'] ?>">
        <label><?= t('automotive.col.status') ?><select name="status">
          <?php foreach (AutoExtensions::SCAR_STATUSES as $status): ?>
          <option value="<?= e($status) ?>"<?= $scar['status'] === $status ? ' selected' : '' ?>>
            <?= t('autoext.scar.status.' . $status) ?></option>
          <?php endforeach; ?>
        </select></label>
        <label><?= t('autoext.scar.col.response') ?>
          <textarea name="response" rows="3" maxlength="2000"><?= e($scar['response']) ?></textarea></label>
        <label><?= t('autoext.scar.col.corrective_action') ?>
          <textarea name="corrective_action" rows="3" maxlength="2000"><?= e($scar['corrective_action']) ?></textarea></label>
        <label><?= t('automotive.col.due') ?>
          <input type="date" name="due_date" value="<?= e($scar['due_date'] ?? '') ?>"></label>
        <label><?= t('automotive.col.owner') ?>
          <input type="text" name="owner" value="<?= e($scar['owner']) ?>" maxlength="100"></label>
        <button class="btn ghost" type="submit"><?= t('common.action.save') ?></button>
      </form>
      </details></td><?php endif; ?></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <?php if ($canWrite): ?>
  <details><summary><?= t('autoext.scar.new') ?></summary>
    <form method="post" class="form-grid" novalidate><?= csrf_field() ?>
      <input type="hidden" name="action" value="scar_create">
      <label><?= t('automotive.col.supplier') ?><select name="partner_id" required>
        <?php foreach ($suppliers as $partner): ?>
        <option value="<?= (int)$partner['id'] ?>"><?= e($partner['name']) ?>
          (<?= e($partner['code']) ?>)</option>
        <?php endforeach; ?>
      </select></label>
      <label><?= t('autoext.scar.col.supplier_ppap') ?><select name="supplier_ppap_id">
        <option value="0">—</option>
        <?php foreach ($supplierPpaps as $sp): ?>
        <option value="<?= (int)$sp['id'] ?>"><?= e($sp['code']) ?> ·
          <?= e($sp['partner_name'] ?? '—') ?></option>
        <?php endforeach; ?>
      </select></label>
      <label><?= t('automotive.col.title') ?>
        <input type="text" name="title" maxlength="200" required></label>
      <label><?= t('autoext.scar.col.description') ?>
        <input type="text" name="description" maxlength="2000"></label>
      <label><?= t('autoext.scar.col.severity') ?><select name="severity">
        <?php foreach (AutoExtensions::SCAR_SEVERITIES as $severity): ?>
        <option value="<?= e($severity) ?>"><?= t('autoext.scar.severity.' . $severity) ?></option>
        <?php endforeach; ?>
      </select></label>
      <label><?= t('automotive.col.due') ?><input type="date" name="due_date"></label>
      <label><?= t('automotive.col.owner') ?><input type="text" name="owner" maxlength="100"></label>
      <div class="form-actions"><button class="btn primary" type="submit"><?= t('common.action.save') ?></button></div>
    </form>
  </details>
  <?php endif; ?>
</section>

<section class="card table-card" id="csr">
  <h2><?= t('autoext.csr.title') ?></h2>
  <p class="muted"><?= t('autoext.csr.help') ?></p>
  <?php if ($csrRequirements === []): ?>
  <p class="muted"><?= t('autoext.csr.empty') ?></p>
  <?php else: ?>
  <table>
    <thead><tr><th><?= t('automotive.col.code') ?></th><th><?= t('automotive.col.customer') ?></th>
    <th><?= t('autoext.csr.col.requirement') ?></th><th><?= t('autoext.csr.col.source') ?></th>
    <th><?= t('autoext.csr.col.version') ?></th><th><?= t('autoext.csr.col.compliance') ?></th>
    <th><?= t('automotive.col.owner') ?></th><th><?= t('automotive.col.due') ?></th>
    <th><?= t('autoext.col.note') ?></th>
    <?php if ($canWrite): ?><th><?= t('automotive.col.actions') ?></th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($csrRequirements as $csr): ?>
    <tr><td><strong><?= e($csr['code']) ?></strong></td>
    <td><?= e($csr['partner_name'] ?: $csr['customer_name']) ?>
      <?php if (!empty($csr['partner_code'])): ?>
      <small class="muted">(<?= e($csr['partner_code']) ?>)</small><?php endif; ?></td>
    <td><?= e($csr['requirement']) ?></td>
    <td><?= e($csr['source'] ?: '—') ?></td>
    <td><?= e($csr['version'] ?: '—') ?></td>
    <td><?= t('autoext.csr.status.' . $csr['compliance_status']) ?></td>
    <td><?= e($csr['owner']) ?></td>
    <td><?= $fmt->date($csr['due_date']) ?></td>
    <td><?= e($csr['note']) ?></td>
    <?php if ($canWrite): ?><td>
      <form method="post" class="inline-form" novalidate><?= csrf_field() ?>
        <input type="hidden" name="action" value="csr_status">
        <input type="hidden" name="id" value="<?= (int)$csr['id'] ?>">
        <select name="compliance_status" aria-label="<?= t('autoext.csr.col.compliance') ?>">
          <?php foreach (AutoExtensions::CSR_STATUSES as $status): ?>
          <option value="<?= e($status) ?>"<?= $csr['compliance_status'] === $status ? ' selected' : '' ?>>
            <?= t('autoext.csr.status.' . $status) ?></option>
          <?php endforeach; ?>
        </select>
        <input type="date" name="due_date" value="<?= e($csr['due_date'] ?? '') ?>"
               aria-label="<?= t('automotive.col.due') ?>">
        <input type="text" name="owner" value="<?= e($csr['owner']) ?>"
               aria-label="<?= t('automotive.col.owner') ?>">
        <button class="btn ghost" type="submit"><?= t('common.action.save') ?></button>
      </form></td><?php endif; ?></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <?php if ($canWrite): ?>
  <details><summary><?= t('autoext.csr.new') ?></summary>
    <form method="post" class="form-grid" novalidate><?= csrf_field() ?>
      <input type="hidden" name="action" value="csr_create">
      <label><?= t('automotive.col.customer') ?><select name="partner_id">
        <option value="0">—</option>
        <?php foreach ($customers as $partner): ?>
        <option value="<?= (int)$partner['id'] ?>"><?= e($partner['name']) ?>
          (<?= e($partner['code']) ?>)</option>
        <?php endforeach; ?>
      </select></label>
      <label><?= t('autoext.csr.col.customer_name') ?>
        <input type="text" name="customer_name" maxlength="150"></label>
      <label><?= t('autoext.csr.col.requirement') ?>
        <input type="text" name="requirement" maxlength="500" required></label>
      <label><?= t('autoext.csr.col.source') ?>
        <input type="text" name="source" maxlength="200"></label>
      <label><?= t('autoext.csr.col.version') ?>
        <input type="text" name="version" maxlength="60"></label>
      <label><?= t('autoext.csr.col.compliance') ?><select name="compliance_status">
        <?php foreach (AutoExtensions::CSR_STATUSES as $status): ?>
        <option value="<?= e($status) ?>"><?= t('autoext.csr.status.' . $status) ?></option>
        <?php endforeach; ?>
      </select></label>
      <label><?= t('automotive.col.owner') ?><input type="text" name="owner" maxlength="100"></label>
      <label><?= t('automotive.col.due') ?><input type="date" name="due_date"></label>
      <label><?= t('autoext.col.note') ?><input type="text" name="note" maxlength="500"></label>
      <div class="form-actions"><button class="btn primary" type="submit"><?= t('common.action.save') ?></button></div>
    </form>
  </details>
  <?php endif; ?>
</section>
<?php View::footer(); ?>
