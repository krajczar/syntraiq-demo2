<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
requireLogin();
Auth::requirePage('automotive');

$errors = [];
$notice = null;
$lotStatuses = ['approved', 'quarantine', 'rejected', 'consumed'];
$finishedStatuses = ['in_stock', 'shipped', 'quarantine', 'scrapped'];
$ppapStatuses = ['in_progress', 'submitted', 'approved', 'conditional', 'rejected'];
$steps = ['D0', 'D1', 'D2', 'D3', 'D4', 'D5', 'D6', 'D7', 'D8'];
$num = fn(string $key): float => (float)str_replace(',', '.', (string)($_POST[$key] ?? '0'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    Auth::requireWrite('automotive');
    $action = (string)($_POST['action'] ?? '');
    try {
        if ($action === 'material_lot') {
            $code = trim((string)($_POST['code'] ?? ''));
            if ($code === '') {
                $errors[] = t('automotive.error.code');
            } else {
                Industry::createMaterialLot($db, $code,
                    (int)($_POST['item_id'] ?? 0) ?: null,
                    (int)($_POST['partner_id'] ?? 0) ?: null,
                    $num('qty'), (string)($_POST['received_date'] ?? date('Y-m-d')),
                    (string)($_POST['expiry_date'] ?? '') ?: null,
                    in_array($_POST['status'] ?? '', $lotStatuses, true) ? $_POST['status'] : 'approved');
                $notice = t('automotive.saved', ['code' => $code]);
            }
        } elseif ($action === 'finished_lot') {
            $code = trim((string)($_POST['code'] ?? ''));
            if ($code === '') {
                $errors[] = t('automotive.error.code');
            } else {
                Industry::createFinishedLot($db, $code,
                    (int)($_POST['product_id'] ?? 0) ?: null,
                    (int)($_POST['order_id'] ?? 0) ?: null,
                    (int)($_POST['partner_id'] ?? 0) ?: null,
                    (int)($_POST['qty'] ?? 0),
                    in_array($_POST['status'] ?? '', $finishedStatuses, true) ? $_POST['status'] : 'in_stock',
                    (int)($_POST['material_lot_id'] ?? 0) ?: null, $num('material_qty'));
                $notice = t('automotive.saved', ['code' => $code]);
            }
        } elseif ($action === 'ppap') {
            Industry::createPpap($db, (int)($_POST['product_id'] ?? 0) ?: null,
                (int)($_POST['partner_id'] ?? 0) ?: null,
                max(1, min(5, (int)($_POST['level'] ?? 3))),
                max(1, min(5, (int)($_POST['apqp_phase'] ?? 4))),
                in_array($_POST['status'] ?? '', $ppapStatuses, true) ? $_POST['status'] : 'in_progress',
                (string)($_POST['due_date'] ?? '') ?: null, (int)($_POST['elements_done'] ?? 0));
            $notice = t('automotive.ppap.saved');
        } elseif ($action === 'ppap_status') {
            $newStatus = in_array($_POST['status'] ?? '', $ppapStatuses, true) ? $_POST['status'] : 'in_progress';
            $elements = (int)($_POST['elements_done'] ?? 0);
            if (Industry::ppapEcnGate($db, (int)($_POST['id'] ?? 0), $newStatus, $elements)) {
                $errors[] = t('automotive.ppap.error.ecn_gate');
            } else {
                Industry::updatePpapStatus($db, (int)($_POST['id'] ?? 0), $newStatus, $elements);
                $notice = t('automotive.ppap.saved');
            }
        } elseif ($action === 'pfmea') {
            $mode = trim((string)($_POST['failure_mode'] ?? ''));
            if ($mode === '') {
                $errors[] = t('automotive.error.title');
            } else {
                Industry::createPfmea($db, (int)($_POST['product_id'] ?? 0) ?: null,
                    trim((string)($_POST['process_step'] ?? '')), $mode,
                    (int)($_POST['severity'] ?? 5), (int)($_POST['occurrence'] ?? 5),
                    (int)($_POST['detection'] ?? 5),
                    trim((string)($_POST['pfmea_action'] ?? '')),
                    trim((string)($_POST['owner'] ?? '')));
                $notice = t('automotive.pfmea.saved');
            }
        } elseif ($action === 'control_plan') {
            $char = trim((string)($_POST['characteristic'] ?? ''));
            if ($char === '') {
                $errors[] = t('automotive.error.title');
            } else {
                Industry::createControlPlanItem($db, (int)($_POST['product_id'] ?? 0) ?: null, $char,
                    trim((string)($_POST['spec'] ?? '')), trim((string)($_POST['method'] ?? '')),
                    trim((string)($_POST['frequency'] ?? '')), trim((string)($_POST['reaction_plan'] ?? '')),
                    !empty($_POST['special_char']));
                $notice = t('automotive.control.saved');
            }
        } elseif ($action === 'msa') {
            $gauge = trim((string)($_POST['gauge_name'] ?? ''));
            if ($gauge === '') {
                $errors[] = t('automotive.error.title');
            } else {
                $result = Industry::createMsa($db, $gauge,
                    trim((string)($_POST['characteristic'] ?? '')),
                    in_array($_POST['study_type'] ?? '', ['grr', 'bias', 'linearity', 'stability', 'attribute'], true)
                        ? $_POST['study_type'] : 'grr',
                    $num('grr_percent'), (int)($_POST['ndc'] ?? 0),
                    (string)($_POST['due_date'] ?? '') ?: null);
                $notice = t('automotive.msa.saved', ['result' => t('automotive.msa.result.' . $result)]);
            }
        } elseif ($action === 'claim') {
            $title = trim((string)($_POST['title'] ?? ''));
            if ($title === '') {
                $errors[] = t('automotive.error.title');
            } else {
                $code = Industry::createClaim($db, (int)($_POST['partner_id'] ?? 0) ?: null,
                    (int)($_POST['product_id'] ?? 0) ?: null, $title,
                    trim((string)($_POST['owner'] ?? '')),
                    (string)($_POST['due_date'] ?? '') ?: null);
                $notice = t('automotive.saved', ['code' => $code]);
            }
        } elseif ($action === 'claim_step') {
            Industry::updateClaimStep($db, (int)($_POST['id'] ?? 0),
                in_array($_POST['step'] ?? '', $steps, true) ? $_POST['step'] : 'D0');
            $notice = t('automotive.claim.saved');
        } elseif ($action === 'fai') {
            $code = Industry::createFai($db, (int)($_POST['product_id'] ?? 0) ?: null,
                trim((string)($_POST['inspector'] ?? '')) ?: ($_SESSION['user']['display_name'] ?? ''));
            $notice = t('automotive.fai.saved', ['code' => $code]);
        } elseif ($action === 'fai_item') {
            $measured = trim((string)($_POST['measured'] ?? ''));
            Industry::recordFaiMeasured($db, (int)($_POST['id'] ?? 0),
                $measured === '' ? null : (float)str_replace(',', '.', $measured),
                (string)($_POST['result'] ?? 'pending'));
            $notice = t('automotive.fai.item_saved');
        } elseif ($action === 'fai_status') {
            Industry::updateFaiStatus($db, (int)($_POST['id'] ?? 0),
                in_array($_POST['status'] ?? '', ['draft', 'approved', 'rejected'], true)
                    ? $_POST['status'] : 'draft');
            $notice = t('automotive.fai.item_saved');
        } elseif ($action === 'supplier_inspection') {
            $result = Industry::createSupplierInspection($db,
                (int)($_POST['partner_id'] ?? 0) ?: null,
                (int)($_POST['item_id'] ?? 0) ?: null,
                trim((string)($_POST['lot_code'] ?? '')),
                max(0, (int)($_POST['received_qty'] ?? 0)),
                max(0, (int)($_POST['inspected_qty'] ?? 0)),
                max(0, (int)($_POST['defective_qty'] ?? 0)),
                $_SESSION['user']['display_name'] ?? '');
            $notice = t('automotive.inspection.saved',
                ['result' => t('automotive.inspection.result.' . $result)]);
        } elseif ($action === 'competency') {
            $person = trim((string)($_POST['person'] ?? ''));
            $skill = trim((string)($_POST['skill'] ?? ''));
            if ($person === '' || $skill === '') {
                $errors[] = t('automotive.error.title');
            } else {
                Industry::createCompetency($db, $person, $skill,
                    (int)($_POST['machine_id'] ?? 0) ?: null,
                    (int)($_POST['level'] ?? 1),
                    (string)($_POST['expires_date'] ?? '') ?: null,
                    trim((string)($_POST['trainer'] ?? '')));
                $notice = t('automotive.competency.saved');
            }
        } elseif ($action === 'declaration') {
            $code = trim((string)($_POST['code'] ?? ''));
            $title = trim((string)($_POST['title'] ?? ''));
            if ($code === '' || $title === '') {
                $errors[] = t('automotive.error.code');
            } else {
                Industry::createDeclaration($db, $code, $title,
                    in_array($_POST['type'] ?? '', ['reach', 'rohs', 'imds', 'conflict', 'material'], true)
                        ? $_POST['type'] : 'material',
                    (int)($_POST['partner_id'] ?? 0) ?: null,
                    (int)($_POST['product_id'] ?? 0) ?: null,
                    (string)($_POST['issued_date'] ?? '') ?: null,
                    (string)($_POST['expires_date'] ?? '') ?: null);
                $notice = t('automotive.declaration.saved');
            }
        } elseif ($action === 'audit') {
            $area = trim((string)($_POST['area'] ?? ''));
            if ($area === '') { $errors[] = t('automotive.error.title'); } else {
                $code = Industry::createAudit($db,
                    in_array($_POST['type'] ?? '', ['internal', 'lpa'], true) ? $_POST['type'] : 'internal',
                    $area, (string)($_POST['planned_date'] ?? '') ?: null,
                    trim((string)($_POST['auditor'] ?? '')) ?: ($_SESSION['user']['display_name'] ?? ''));
                $notice = t('automotive.saved', ['code' => $code]);
            }
        } elseif ($action === 'audit_finding') {
            $checkpoint = trim((string)($_POST['checkpoint'] ?? ''));
            if ($checkpoint === '') { $errors[] = t('automotive.error.title'); } else {
                Industry::createAuditFinding($db, (int)($_POST['audit_id'] ?? 0), $checkpoint,
                    in_array($_POST['result'] ?? '', ['conform', 'minor', 'major', 'na'], true) ? $_POST['result'] : 'conform',
                    trim((string)($_POST['finding'] ?? '')), trim((string)($_POST['finding_action'] ?? '')),
                    trim((string)($_POST['owner'] ?? '')), (string)($_POST['due_date'] ?? '') ?: null);
                $notice = t('automotive.audit.finding.saved');
            }
        } elseif ($action === 'audit_finding_close') {
            Industry::closeAuditFinding($db, (int)($_POST['id'] ?? 0));
            $notice = t('automotive.audit.finding.saved');
        } elseif ($action === 'audit_close') {
            $error = Industry::closeAudit($db, (int)($_POST['id'] ?? 0));
            if ($error !== null) { $errors[] = t('automotive.audit.error.' . $error); }
            else { $notice = t('automotive.audit.closed'); }
        } elseif ($action === 'ecn') {
            $title = trim((string)($_POST['title'] ?? ''));
            if ($title === '') { $errors[] = t('automotive.error.title'); } else {
                $code = Industry::createEcn($db, $title,
                    (int)($_POST['product_id'] ?? 0) ?: null,
                    trim((string)($_POST['process_desc'] ?? '')),
                    in_array($_POST['risk_level'] ?? '', ['low', 'medium', 'high'], true) ? $_POST['risk_level'] : 'medium',
                    !empty($_POST['ppap_required']),
                    (int)($_POST['ppap_id'] ?? 0) ?: null,
                    in_array($_POST['customer_approval'] ?? '', ['not_required', 'pending', 'approved', 'rejected'], true)
                        ? $_POST['customer_approval'] : 'not_required',
                    trim((string)($_POST['owner'] ?? '')), (string)($_POST['due_date'] ?? '') ?: null);
                $notice = t('automotive.saved', ['code' => $code]);
            }
        } elseif ($action === 'ecn_status') {
            $error = Industry::updateEcnStatus($db, (int)($_POST['id'] ?? 0),
                in_array($_POST['status'] ?? '', ['draft', 'approved', 'implemented', 'closed'], true) ? $_POST['status'] : 'draft',
                in_array($_POST['customer_approval'] ?? '', ['not_required', 'pending', 'approved', 'rejected'], true)
                    ? $_POST['customer_approval'] : 'not_required');
            if ($error !== null) { $errors[] = t('automotive.ecn.error.' . $error); }
            else { $notice = t('automotive.ecn.saved'); }
        } elseif ($action === 'disposition') {
            $code = Industry::createDisposition($db,
                (int)($_POST['material_lot_id'] ?? 0) ?: null,
                (int)($_POST['finished_lot_id'] ?? 0) ?: null,
                trim((string)($_POST['location'] ?? '')), trim((string)($_POST['reason'] ?? '')),
                $num('qty'), trim((string)($_POST['owner'] ?? '')),
                (string)($_POST['due_date'] ?? '') ?: null);
            $notice = t('automotive.saved', ['code' => $code]);
        } elseif ($action === 'disposition_decide') {
            $error = Industry::decideDisposition($db, (int)($_POST['id'] ?? 0),
                in_array($_POST['decision'] ?? '', ['pending', 'use_as_is', 'sort', 'rework', 'scrap', 'return'], true)
                    ? $_POST['decision'] : 'pending',
                !empty($_POST['close']));
            if ($error !== null) { $errors[] = t('automotive.disp.error.' . $error); }
            else { $notice = t('automotive.disp.saved'); }
        } elseif ($action === 'edi') {
            $code = Industry::createEdiMessage($db,
                in_array($_POST['type'] ?? '', ['calloff', 'asn'], true) ? $_POST['type'] : 'calloff',
                (int)($_POST['partner_id'] ?? 0) ?: null,
                (int)($_POST['product_id'] ?? 0) ?: null,
                (int)($_POST['finished_lot_id'] ?? 0) ?: null,
                max(0, (int)($_POST['qty'] ?? 0)),
                (string)($_POST['due_date'] ?? '') ?: null,
                in_array($_POST['status'] ?? '', ['received', 'confirmed', 'shipped', 'cancelled'], true)
                    ? $_POST['status'] : 'received',
                trim((string)($_POST['reference'] ?? '')));
            $notice = t('automotive.edi.saved');
        }
    } catch (PDOException) {
        $errors[] = t('automotive.error.duplicate');
    }
}

if (($_GET['export'] ?? '') === 'edi_csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="edi-asn-nyilvantartas.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['code', 'type', 'partner', 'product', 'finished_lot', 'qty', 'due_date', 'status', 'reference'], ';');
    foreach (Industry::ediMessages($db, 500) as $row) {
        fputcsv($out, [$row['code'], $row['type'], $row['partner_name'] ?? '', $row['product_name'] ?? '',
                       $row['finished_code'] ?? '', $row['qty'], $row['due_date'] ?? '',
                       $row['status'], $row['reference']], ';');
    }
    fclose($out);
    exit;
}

$materialLots = Industry::materialLots($db);
$finishedLots = Industry::finishedLots($db);
$ppaps = Industry::ppapPackages($db);
$pfmeas = Industry::pfmeaItems($db);
$controlPlan = Industry::controlPlanItems($db);
$msas = Industry::msaStudies($db);
$claims = Industry::claims8d($db);
$products = Data::products($db);
$partners = Data::partners($db);
$items = Data::itemsWithStock($db);
$orders = Data::orders($db);
$traceQuery = trim((string)($_GET['trace'] ?? ''));
$trace = $traceQuery !== '' ? Industry::traceLot($db, $traceQuery) : [];
$openClaims = count(array_filter($claims, fn($c) => $c['status'] !== 'closed'));
$highAp = count(array_filter($pfmeas, fn($p) => Industry::actionPriority(
    (int)$p['severity'], (int)$p['occurrence'], (int)$p['detection']) === 'high'));
$quarantine = count(array_filter($materialLots, fn($l) => $l['status'] === 'quarantine'))
    + count(array_filter($finishedLots, fn($l) => $l['status'] === 'quarantine'));
$fais = Industry::faiReports($db);
$scorecard = Industry::supplierScorecard($db);
$inspections = Industry::supplierInspections($db);
$competencies = Industry::competencies($db);
$declarations = Industry::declarations($db);
$machines = Data::machines($db);
$expiring = count(array_filter($declarations, fn($d) => Industry::declarationStatus($d) !== 'valid'))
    + count(array_filter($competencies, fn($c) => Industry::competencyStatus($c) !== 'valid'));
$audits = Industry::audits($db);
$ecns = Industry::ecnChanges($db);
$dispositions = Industry::dispositions($db);
$ediMessages = Industry::ediMessages($db);
$openAudits = count(array_filter($audits, fn($a) => $a['status'] !== 'closed'));
$openEcns = count(array_filter($ecns, fn($a) => $a['status'] !== 'closed'));
$openDisps = count(array_filter($dispositions, fn($a) => $a['status'] !== 'closed'));
$canWrite = Auth::canWrite('automotive');

View::header('automotive.title', 'automotive');
?>
<?php if ($notice): ?><p class="notice success" data-toast="<?= e($notice) ?>"><?= e($notice) ?></p><?php endif; ?>
<?php foreach ($errors as $error): ?><p class="notice error"><?= e($error) ?></p><?php endforeach; ?>
<p class="muted"><?= t('automotive.intro') ?></p>
<p><a class="btn primary" href="/automotive-extensions.php"><?= t('autoext.title') ?></a></p>

<section class="kpi-grid">
  <article class="card kpi"><span class="kpi-label"><?= t('automotive.kpi.material_lots') ?></span>
    <span class="kpi-value"><?= $fmt->number(count($materialLots)) ?></span></article>
  <article class="card kpi"><span class="kpi-label"><?= t('automotive.kpi.finished_lots') ?></span>
    <span class="kpi-value"><?= $fmt->number(count($finishedLots)) ?></span></article>
  <article class="card kpi"><span class="kpi-label"><?= t('automotive.kpi.open_8d') ?></span>
    <span class="kpi-value"><?= $fmt->number($openClaims) ?></span></article>
  <article class="card kpi"><span class="kpi-label"><?= t('automotive.kpi.high_ap') ?></span>
    <span class="kpi-value"><?= $fmt->number($highAp) ?></span></article>
  <article class="card kpi"><span class="kpi-label"><?= t('automotive.kpi.quarantine') ?></span>
    <span class="kpi-value"><?= $fmt->number($quarantine) ?></span></article>
  <article class="card kpi"><span class="kpi-label"><?= t('automotive.kpi.expiring') ?></span>
    <span class="kpi-value"><?= $fmt->number($expiring) ?></span></article>
  <article class="card kpi"><span class="kpi-label"><?= t('automotive.kpi.open_audits') ?></span>
    <span class="kpi-value"><?= $fmt->number($openAudits) ?></span></article>
  <article class="card kpi"><span class="kpi-label"><?= t('automotive.kpi.open_ecn') ?></span>
    <span class="kpi-value"><?= $fmt->number($openEcns) ?></span></article>
  <article class="card kpi"><span class="kpi-label"><?= t('automotive.kpi.open_disp') ?></span>
    <span class="kpi-value"><?= $fmt->number($openDisps) ?></span></article>
</section>

<section class="card">
  <h2><?= t('automotive.trace.title') ?></h2>
  <p class="muted"><?= t('automotive.trace.help') ?></p>
  <form method="get" class="toolbar" role="search">
    <input type="search" name="trace" value="<?= e($traceQuery) ?>"
           placeholder="<?= t('automotive.trace.placeholder') ?>" aria-label="<?= t('automotive.trace.title') ?>">
    <button class="btn primary" type="submit"><?= t('common.action.search') ?></button>
  </form>
  <?php if ($traceQuery !== ''): ?>
    <?php if (!$trace): ?><p class="muted"><?= t('automotive.trace.empty') ?></p>
    <?php else: ?>
    <table>
      <thead><tr><th><?= t('automotive.col.finished_lot') ?></th><th><?= t('automotive.col.product') ?></th>
      <th><?= t('automotive.col.material_lot') ?></th><th class="num"><?= t('automotive.col.material_qty') ?></th>
      <th><?= t('automotive.col.customer') ?></th><th><?= t('automotive.col.label') ?></th>
      <th><?= t('automotive.col.status') ?></th></tr></thead>
      <tbody>
      <?php foreach ($trace as $row): ?>
      <tr><td><strong><?= e($row['finished_code']) ?></strong></td><td><?= e($row['product_name'] ?? '—') ?></td>
      <td><?= e($row['material_code']) ?></td><td class="num"><?= $fmt->number((float)$row['material_qty'], 1) ?></td>
      <td><?= e($row['partner_name'] ?? '—') ?></td><td><?= e($row['label_code']) ?></td>
      <td><?= t('automotive.status.' . $row['status']) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  <?php endif; ?>
</section>

<section class="card table-card">
  <h2><?= t('automotive.material.title') ?></h2>
  <p class="muted"><?= t('automotive.material.fifo_help') ?></p>
  <table>
    <thead><tr><th><?= t('automotive.col.lot') ?></th><th><?= t('automotive.col.item') ?></th>
    <th><?= t('automotive.col.supplier') ?></th><th class="num"><?= t('automotive.col.qty') ?></th>
    <th><?= t('automotive.col.received') ?></th><th><?= t('automotive.col.expiry') ?></th>
    <th><?= t('automotive.col.status') ?></th></tr></thead>
    <tbody>
    <?php $fifoSeen = [];
    foreach ($materialLots as $lot):
        $isFifo = $lot['status'] === 'approved' && !isset($fifoSeen[$lot['item_id']]);
        if ($lot['status'] === 'approved') { $fifoSeen[$lot['item_id']] = true; } ?>
    <tr><td><strong><?= e($lot['code']) ?></strong><?= $isFifo ? ' <span class="badge st-done">FIFO</span>' : '' ?></td>
    <td><?= e($lot['item_name'] ?? '—') ?></td><td><?= e($lot['partner_name'] ?? '—') ?></td>
    <td class="num"><?= $fmt->number((float)$lot['qty'], 0) ?></td>
    <td><?= $fmt->date($lot['received_date']) ?></td><td><?= $fmt->date($lot['expiry_date']) ?></td>
    <td><?= t('automotive.status.' . $lot['status']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>

<section class="card table-card">
  <h2><?= t('automotive.finished.title') ?></h2>
  <table>
    <thead><tr><th><?= t('automotive.col.finished_lot') ?></th><th><?= t('automotive.col.product') ?></th>
    <th><?= t('automotive.col.order') ?></th><th><?= t('automotive.col.customer') ?></th>
    <th class="num"><?= t('automotive.col.qty') ?></th><th><?= t('automotive.col.label') ?></th>
    <th><?= t('automotive.col.asn') ?></th><th><?= t('automotive.col.status') ?></th></tr></thead>
    <tbody>
    <?php foreach ($finishedLots as $lot): ?>
    <tr><td><strong><?= e($lot['code']) ?></strong></td><td><?= e($lot['product_name'] ?? '—') ?></td>
    <td><?= e($lot['order_code'] ?? '—') ?></td><td><?= e($lot['partner_name'] ?? '—') ?></td>
    <td class="num"><?= $fmt->number((int)$lot['qty']) ?></td>
    <td><?= e($lot['label_code']) ?><br><a href="/pdf.php?doc=vda&amp;id=<?= (int)$lot['id'] ?>"><?= t('automotive.label.pdf') ?></a></td>
    <td><?= t('automotive.asn.' . $lot['asn_status']) ?></td>
    <td><?= t('automotive.status.' . $lot['status']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>

<section class="card table-card">
  <h2><?= t('automotive.ppap.title') ?></h2>
  <table>
    <thead><tr><th><?= t('automotive.col.product') ?></th><th><?= t('automotive.col.customer') ?></th>
    <th><?= t('automotive.col.level') ?></th><th><?= t('automotive.col.apqp_phase') ?></th>
    <th><?= t('automotive.col.elements') ?></th><th><?= t('automotive.col.due') ?></th>
    <th><?= t('automotive.col.status') ?></th><?php if ($canWrite): ?><th><?= t('automotive.col.actions') ?></th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($ppaps as $pp): ?>
    <tr><td><?= e($pp['product_name'] ?? '—') ?> <small class="muted">(<?= e($pp['product_code'] ?? '') ?>)</small></td>
    <td><?= e($pp['partner_name'] ?? '—') ?></td><td><?= (int)$pp['level'] ?></td>
    <td><?= t('automotive.apqp.phase.' . (int)$pp['apqp_phase']) ?></td>
    <td><span class="progress"><span style="width:<?= (int)round($pp['elements_done'] / 18 * 100) ?>%"></span></span>
        <?= (int)$pp['elements_done'] ?>/18</td>
    <td><?= $fmt->date($pp['due_date']) ?></td><td><?= t('automotive.ppap.status.' . $pp['status']) ?></td>
    <?php if ($canWrite): ?><td>
      <form method="post" class="inline-form" novalidate><?= csrf_field() ?>
        <input type="hidden" name="action" value="ppap_status">
        <input type="hidden" name="id" value="<?= (int)$pp['id'] ?>">
        <select name="status" aria-label="<?= t('automotive.col.status') ?>">
          <?php foreach ($ppapStatuses as $st): ?>
          <option value="<?= e($st) ?>"<?= $pp['status'] === $st ? ' selected' : '' ?>><?= t('automotive.ppap.status.' . $st) ?></option>
          <?php endforeach; ?>
        </select>
        <input type="number" name="elements_done" min="0" max="18" value="<?= (int)$pp['elements_done'] ?>"
               aria-label="<?= t('automotive.col.elements') ?>" style="width:5rem">
        <button class="btn ghost" type="submit"><?= t('common.action.save') ?></button>
      </form></td><?php endif; ?></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>

<section class="card table-card">
  <h2><?= t('automotive.pfmea.title') ?></h2>
  <table>
    <thead><tr><th><?= t('automotive.col.product') ?></th><th><?= t('automotive.col.step') ?></th>
    <th><?= t('automotive.col.failure_mode') ?></th><th>S/O/D</th><th class="num">RPN</th>
    <th><?= t('automotive.col.ap') ?></th><th><?= t('automotive.col.action') ?></th>
    <th><?= t('automotive.col.owner') ?></th></tr></thead>
    <tbody>
    <?php foreach ($pfmeas as $pf):
        $ap = Industry::actionPriority((int)$pf['severity'], (int)$pf['occurrence'], (int)$pf['detection']); ?>
    <tr><td><?= e($pf['product_name'] ?? '—') ?></td><td><?= e($pf['process_step']) ?></td>
    <td><?= e($pf['failure_mode']) ?></td>
    <td><?= (int)$pf['severity'] ?>/<?= (int)$pf['occurrence'] ?>/<?= (int)$pf['detection'] ?></td>
    <td class="num"><?= $fmt->number((int)$pf['rpn']) ?></td>
    <td><span class="badge <?= $ap === 'high' ? 'st-maintenance' : ($ap === 'medium' ? 'st-setup' : 'st-done') ?>">
        <?= t('automotive.ap.' . $ap) ?></span></td>
    <td><?= e($pf['action']) ?></td><td><?= e($pf['owner']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>

<section class="grid-2">
  <article class="card table-card">
    <h2><?= t('automotive.control.title') ?></h2>
    <table>
      <thead><tr><th><?= t('automotive.col.characteristic') ?></th><th><?= t('automotive.col.spec') ?></th>
      <th><?= t('automotive.col.method') ?></th><th><?= t('automotive.col.frequency') ?></th>
      <th><?= t('automotive.col.reaction') ?></th></tr></thead>
      <tbody>
      <?php foreach ($controlPlan as $cp): ?>
      <tr><td><?= e($cp['characteristic']) ?><?= (int)$cp['special_char']
          ? ' <span class="badge st-maintenance">' . t('automotive.control.special') . '</span>' : '' ?>
          <br><small class="muted"><?= e($cp['product_name'] ?? '') ?></small></td>
      <td><?= e($cp['spec']) ?></td><td><?= e($cp['method']) ?></td>
      <td><?= e($cp['frequency']) ?></td><td><?= e($cp['reaction_plan']) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </article>

  <article class="card table-card">
    <h2><?= t('automotive.msa.title') ?></h2>
    <table>
      <thead><tr><th><?= t('automotive.col.gauge') ?></th><th><?= t('automotive.col.characteristic') ?></th>
      <th><?= t('automotive.col.study_type') ?></th><th class="num">%GRR</th><th class="num">ndc</th>
      <th><?= t('automotive.col.result') ?></th><th><?= t('automotive.col.due') ?></th></tr></thead>
      <tbody>
      <?php foreach ($msas as $msa): ?>
      <tr><td><?= e($msa['gauge_name']) ?></td><td><?= e($msa['characteristic']) ?></td>
      <td><?= t('automotive.msa.type.' . $msa['study_type']) ?></td>
      <td class="num"><?= $fmt->number((float)$msa['grr_percent'], 1) ?>%</td>
      <td class="num"><?= (int)$msa['ndc'] ?></td>
      <td><?= t('automotive.msa.result.' . $msa['result']) ?></td>
      <td><?= $fmt->date($msa['due_date']) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </article>
</section>

<section class="card table-card">
  <h2><?= t('automotive.claim.title') ?></h2>
  <table>
    <thead><tr><th><?= t('automotive.col.code') ?></th><th><?= t('automotive.col.title') ?></th>
    <th><?= t('automotive.col.customer') ?></th><th><?= t('automotive.col.product') ?></th>
    <th><?= t('automotive.col.step8d') ?></th><th><?= t('automotive.col.owner') ?></th>
    <th><?= t('automotive.col.due') ?></th><th><?= t('automotive.col.status') ?></th>
    <?php if ($canWrite): ?><th><?= t('automotive.col.actions') ?></th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($claims as $claim): ?>
    <tr><td><strong><?= e($claim['code']) ?></strong></td><td><?= e($claim['title']) ?></td>
    <td><?= e($claim['partner_name'] ?? '—') ?></td><td><?= e($claim['product_name'] ?? '—') ?></td>
    <td><strong><?= e($claim['step']) ?></strong> <?= t('automotive.step8d.' . $claim['step']) ?></td>
    <td><?= e($claim['owner']) ?></td><td><?= $fmt->date($claim['due_date']) ?></td>
    <td><?= View::statusBadge($claim['status']) ?></td>
    <?php if ($canWrite): ?><td>
      <form method="post" class="inline-form" novalidate><?= csrf_field() ?>
        <input type="hidden" name="action" value="claim_step">
        <input type="hidden" name="id" value="<?= (int)$claim['id'] ?>">
        <select name="step" aria-label="<?= t('automotive.col.step8d') ?>">
          <?php foreach ($steps as $step): ?>
          <option value="<?= e($step) ?>"<?= $claim['step'] === $step ? ' selected' : '' ?>><?= e($step) ?></option>
          <?php endforeach; ?>
        </select>
        <button class="btn ghost" type="submit"><?= t('common.action.save') ?></button>
      </form></td><?php endif; ?></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>


<section class="card table-card">
  <h2><?= t('automotive.fai.title') ?></h2>
  <p class="muted"><?= t('automotive.fai.help') ?></p>
  <?php foreach ($fais as $fai): ?>
  <h3><?= e($fai['code']) ?> · <?= e($fai['product_name'] ?? '—') ?>
    <small class="muted">(<?= e($fai['product_code'] ?? '') ?>)</small>
    <span class="badge <?= $fai['status'] === 'approved' ? 'st-done'
        : ($fai['status'] === 'rejected' ? 'st-maintenance' : 'st-setup') ?>">
      <?= t('automotive.fai.status.' . $fai['status']) ?></span>
    <small class="muted"><?= t('automotive.col.inspector') ?>: <?= e($fai['inspector']) ?> ·
      <?= (int)$fai['pass_count'] ?>/<?= (int)$fai['item_count'] ?> <?= t('automotive.result.pass') ?></small>
  </h3>
  <table>
    <thead><tr><th><?= t('automotive.col.characteristic') ?></th><th><?= t('automotive.col.spec') ?></th>
    <th class="num"><?= t('automotive.col.measured') ?></th><th class="num"><?= t('automotive.col.deviation') ?></th>
    <th><?= t('automotive.col.result') ?></th><?php if ($canWrite): ?><th><?= t('automotive.col.actions') ?></th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach (Industry::faiItems($db, (int)$fai['id']) as $fi): ?>
    <tr><td><?= e($fi['characteristic']) ?></td><td><?= e($fi['spec']) ?></td>
    <td class="num"><?= $fi['measured'] === null ? '—' : $fmt->number((float)$fi['measured'], 2) ?></td>
    <td class="num"><?= $fi['deviation'] === null ? '—' : $fmt->number((float)$fi['deviation'], 2) ?></td>
    <td><span class="badge <?= $fi['result'] === 'pass' ? 'st-done'
        : ($fi['result'] === 'fail' ? 'st-maintenance' : 'st-setup') ?>">
        <?= t('automotive.result.' . $fi['result']) ?></span></td>
    <?php if ($canWrite): ?><td>
      <form method="post" class="inline-form" novalidate><?= csrf_field() ?>
        <input type="hidden" name="action" value="fai_item">
        <input type="hidden" name="id" value="<?= (int)$fi['id'] ?>">
        <input type="number" name="measured" step="0.01" style="width:7rem"
               value="<?= $fi['measured'] === null ? '' : e((string)$fi['measured']) ?>"
               aria-label="<?= t('automotive.col.measured') ?>">
        <select name="result" aria-label="<?= t('automotive.col.result') ?>">
          <?php foreach (['pending', 'pass', 'fail', 'na'] as $res): ?>
          <option value="<?= e($res) ?>"<?= $fi['result'] === $res ? ' selected' : '' ?>><?= t('automotive.result.' . $res) ?></option>
          <?php endforeach; ?>
        </select>
        <button class="btn ghost" type="submit"><?= t('common.action.save') ?></button>
      </form></td><?php endif; ?></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php if ($canWrite): ?>
  <form method="post" class="inline-form" novalidate><?= csrf_field() ?>
    <input type="hidden" name="action" value="fai_status">
    <input type="hidden" name="id" value="<?= (int)$fai['id'] ?>">
    <select name="status" aria-label="<?= t('automotive.col.status') ?>">
      <?php foreach (['draft', 'approved', 'rejected'] as $st): ?>
      <option value="<?= e($st) ?>"<?= $fai['status'] === $st ? ' selected' : '' ?>><?= t('automotive.fai.status.' . $st) ?></option>
      <?php endforeach; ?>
    </select>
    <button class="btn ghost" type="submit"><?= t('common.action.save') ?></button>
  </form>
  <?php endif; ?>
  <?php endforeach; ?>
</section>

<section class="grid-2">
  <article class="card table-card">
    <h2><?= t('automotive.scorecard.title') ?></h2>
    <p class="muted"><?= t('automotive.scorecard.help') ?></p>
    <table>
      <thead><tr><th><?= t('automotive.col.supplier') ?></th><th class="num"><?= t('automotive.col.inspections') ?></th>
      <th class="num"><?= t('automotive.col.received_qty') ?></th><th class="num"><?= t('automotive.col.defective_qty') ?></th>
      <th class="num">PPM</th><th class="num"><?= t('automotive.col.rejected_lots') ?></th>
      <th><?= t('automotive.col.grade') ?></th></tr></thead>
      <tbody>
      <?php foreach ($scorecard as $row): ?>
      <tr><td><?= e($row['name']) ?> <small class="muted">(<?= e($row['code']) ?>)</small></td>
      <td class="num"><?= $fmt->number((int)$row['inspections']) ?></td>
      <td class="num"><?= $fmt->number((int)$row['received']) ?></td>
      <td class="num"><?= $fmt->number((int)$row['defective']) ?></td>
      <td class="num"><?= $row['ppm'] === null ? '—' : $fmt->number((int)$row['ppm']) ?></td>
      <td class="num"><?= $fmt->number((int)$row['rejected_lots']) ?></td>
      <td><span class="badge <?= $row['grade'] === 'A' ? 'st-done'
          : ($row['grade'] === 'B' ? 'st-setup' : ($row['grade'] === 'C' ? 'st-maintenance' : '')) ?>">
          <?= $row['grade'] === 'none' ? t('automotive.grade.none') : e($row['grade']) ?></span></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </article>

  <article class="card table-card">
    <h2><?= t('automotive.inspection.title') ?></h2>
    <table>
      <thead><tr><th><?= t('automotive.col.supplier') ?></th><th><?= t('automotive.col.item') ?></th>
      <th><?= t('automotive.col.lot') ?></th><th class="num"><?= t('automotive.col.inspected_qty') ?></th>
      <th class="num"><?= t('automotive.col.defective_qty') ?></th><th><?= t('automotive.col.result') ?></th></tr></thead>
      <tbody>
      <?php foreach ($inspections as $insp): ?>
      <tr><td><?= e($insp['partner_name'] ?? '—') ?></td><td><?= e($insp['item_name'] ?? '—') ?></td>
      <td><?= e($insp['lot_code']) ?></td>
      <td class="num"><?= $fmt->number((int)$insp['inspected_qty']) ?></td>
      <td class="num"><?= $fmt->number((int)$insp['defective_qty']) ?></td>
      <td><?= t('automotive.inspection.result.' . $insp['result']) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </article>
</section>

<section class="card table-card">
  <h2><?= t('automotive.competency.title') ?></h2>
  <p class="muted"><?= t('automotive.competency.help') ?></p>
  <table>
    <thead><tr><th><?= t('automotive.col.person') ?></th><th><?= t('automotive.col.skill') ?></th>
    <th><?= t('automotive.col.machine') ?></th><th class="num"><?= t('automotive.col.level2') ?></th>
    <th><?= t('automotive.col.expiry') ?></th><th><?= t('automotive.col.validity') ?></th>
    <th><?= t('automotive.col.trainer') ?></th></tr></thead>
    <tbody>
    <?php foreach ($competencies as $comp):
        $status = Industry::competencyStatus($comp);
        $gateOk = (int)$comp['level'] >= 3 && $status !== 'expired'; ?>
    <tr><td><?= e($comp['person']) ?></td><td><?= e($comp['skill']) ?></td>
    <td><?= e($comp['machine_name'] ?? '—') ?></td>
    <td class="num"><?= (int)$comp['level'] ?></td>
    <td><?= $fmt->date($comp['expires_date']) ?></td>
    <td><span class="badge <?= $status === 'valid' ? 'st-done'
        : ($status === 'expiring' ? 'st-setup' : 'st-maintenance') ?>">
        <?= t('automotive.validity.' . $status) ?></span>
      <br><small class="muted"><?= t($gateOk ? 'automotive.competency.gate.ok' : 'automotive.competency.gate.blocked') ?></small></td>
    <td><?= e($comp['trainer']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>

<section class="card table-card">
  <h2><?= t('automotive.declaration.title') ?></h2>
  <p class="muted"><?= t('automotive.declaration.help') ?></p>
  <table>
    <thead><tr><th><?= t('automotive.col.code') ?></th><th><?= t('automotive.col.title') ?></th>
    <th><?= t('automotive.col.type') ?></th><th><?= t('automotive.col.supplier') ?></th>
    <th><?= t('automotive.col.product') ?></th><th><?= t('automotive.col.issued') ?></th>
    <th><?= t('automotive.col.expiry') ?></th><th><?= t('automotive.col.validity') ?></th></tr></thead>
    <tbody>
    <?php foreach ($declarations as $decl):
        $status = Industry::declarationStatus($decl); ?>
    <tr><td><strong><?= e($decl['code']) ?></strong></td><td><?= e($decl['title']) ?></td>
    <td><?= t('automotive.declaration.type.' . $decl['type']) ?></td>
    <td><?= e($decl['partner_name'] ?? '—') ?></td><td><?= e($decl['product_name'] ?? '—') ?></td>
    <td><?= $fmt->date($decl['issued_date']) ?></td><td><?= $fmt->date($decl['expires_date']) ?></td>
    <td><span class="badge <?= $status === 'valid' ? 'st-done'
        : ($status === 'expiring' ? 'st-setup' : 'st-maintenance') ?>">
        <?= t('automotive.validity.' . $status) ?></span></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>

<section class="card table-card">
  <h2><?= t('automotive.audit.title') ?></h2>
  <p class="muted"><?= t('automotive.audit.help') ?></p>
  <?php foreach ($audits as $audit): ?>
  <h3><?= e($audit['code']) ?> · <?= t('automotive.audit.type.' . $audit['type']) ?> · <?= e($audit['area']) ?>
    <span class="badge <?= $audit['status'] === 'closed' ? 'st-done' : 'st-setup' ?>"><?= t('automotive.audit.status.' . $audit['status']) ?></span>
    <small class="muted"><?= t('automotive.col.auditor') ?>: <?= e($audit['auditor']) ?> ·
      <?= $fmt->date($audit['planned_date']) ?> ·
      <?= t('automotive.col.score') ?>: <?= $audit['score_percent'] === null ? '—' : $fmt->number((float)$audit['score_percent'], 1) . '%' ?> ·
      <?= (int)$audit['open_count'] ?>/<?= (int)$audit['finding_count'] ?> <?= t('automotive.audit.finding.status.open') ?></small>
    <?php if ($canWrite && $audit['status'] !== 'closed'): ?>
    <form method="post" class="inline-form" novalidate><?= csrf_field() ?>
      <input type="hidden" name="action" value="audit_close">
      <input type="hidden" name="id" value="<?= (int)$audit['id'] ?>">
      <button class="btn ghost" type="submit"><?= t('automotive.close_audit') ?></button>
    </form>
    <?php endif; ?>
  </h3>
  <table>
    <thead><tr><th><?= t('automotive.col.checkpoint') ?></th><th><?= t('automotive.col.result') ?></th>
    <th><?= t('automotive.col.finding') ?></th><th><?= t('automotive.col.action') ?></th>
    <th><?= t('automotive.col.owner') ?></th><th><?= t('automotive.col.due') ?></th>
    <th><?= t('automotive.col.status') ?></th><?php if ($canWrite): ?><th><?= t('automotive.col.actions') ?></th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach (Industry::auditFindings($db, (int)$audit['id']) as $finding): ?>
    <tr><td><?= e($finding['checkpoint']) ?></td>
    <td><span class="badge <?= $finding['result'] === 'conform' ? 'st-done'
        : ($finding['result'] === 'major' ? 'st-maintenance' : 'st-setup') ?>">
        <?= t('automotive.audit.result.' . $finding['result']) ?></span></td>
    <td><?= e($finding['finding']) ?></td><td><?= e($finding['action']) ?></td>
    <td><?= e($finding['owner']) ?></td><td><?= $fmt->date($finding['due_date']) ?></td>
    <td><?= t('automotive.audit.finding.status.' . $finding['status']) ?></td>
    <?php if ($canWrite): ?><td>
      <?php if ($finding['status'] === 'open'): ?>
      <form method="post" class="inline-form" novalidate><?= csrf_field() ?>
        <input type="hidden" name="action" value="audit_finding_close">
        <input type="hidden" name="id" value="<?= (int)$finding['id'] ?>">
        <button class="btn ghost" type="submit"><?= t('automotive.close_finding') ?></button>
      </form>
      <?php endif; ?></td><?php endif; ?></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endforeach; ?>
</section>

<section class="card table-card">
  <h2><?= t('automotive.ecn.title') ?></h2>
  <p class="muted"><?= t('automotive.ecn.help') ?></p>
  <table>
    <thead><tr><th><?= t('automotive.col.code') ?></th><th><?= t('automotive.col.title') ?></th>
    <th><?= t('automotive.col.product') ?></th><th><?= t('automotive.col.process') ?></th>
    <th><?= t('automotive.col.risk') ?></th><th><?= t('automotive.col.ppap_required') ?></th>
    <th><?= t('automotive.col.ppap_package') ?></th><th><?= t('automotive.col.customer_approval') ?></th>
    <th><?= t('automotive.col.owner') ?></th><th><?= t('automotive.col.due') ?></th>
    <th><?= t('automotive.col.status') ?></th><?php if ($canWrite): ?><th><?= t('automotive.col.actions') ?></th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($ecns as $ecn): ?>
    <tr><td><strong><?= e($ecn['code']) ?></strong></td><td><?= e($ecn['title']) ?></td>
    <td><?= e($ecn['product_name'] ?? '—') ?></td><td><?= e($ecn['process_desc']) ?></td>
    <td><?= t('automotive.ecn.risk.' . $ecn['risk_level']) ?></td>
    <td><?= (int)$ecn['ppap_required'] ? '✓' : '—' ?></td>
    <td><?= $ecn['ppap_id'] ? t('automotive.ppap.status.' . $ecn['ppap_status']) . ' (' . (int)$ecn['ppap_elements'] . '/18)' : '—' ?></td>
    <td><?= t('automotive.ecn.customer.' . $ecn['customer_approval']) ?></td>
    <td><?= e($ecn['owner']) ?></td><td><?= $fmt->date($ecn['due_date']) ?></td>
    <td><?= t('automotive.ecn.status.' . $ecn['status']) ?></td>
    <?php if ($canWrite): ?><td>
      <form method="post" class="inline-form" novalidate><?= csrf_field() ?>
        <input type="hidden" name="action" value="ecn_status">
        <input type="hidden" name="id" value="<?= (int)$ecn['id'] ?>">
        <select name="status" aria-label="<?= t('automotive.col.status') ?>">
          <?php foreach (['draft', 'approved', 'implemented', 'closed'] as $st): ?>
          <option value="<?= e($st) ?>"<?= $ecn['status'] === $st ? ' selected' : '' ?>><?= t('automotive.ecn.status.' . $st) ?></option>
          <?php endforeach; ?>
        </select>
        <select name="customer_approval" aria-label="<?= t('automotive.col.customer_approval') ?>">
          <?php foreach (['not_required', 'pending', 'approved', 'rejected'] as $ca): ?>
          <option value="<?= e($ca) ?>"<?= $ecn['customer_approval'] === $ca ? ' selected' : '' ?>><?= t('automotive.ecn.customer.' . $ca) ?></option>
          <?php endforeach; ?>
        </select>
        <button class="btn ghost" type="submit"><?= t('common.action.save') ?></button>
      </form></td><?php endif; ?></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>

<section class="card table-card">
  <h2><?= t('automotive.disp.title') ?></h2>
  <p class="muted"><?= t('automotive.disp.help') ?></p>
  <table>
    <thead><tr><th><?= t('automotive.col.code') ?></th><th><?= t('automotive.col.lot') ?></th>
    <th><?= t('automotive.col.location') ?></th><th><?= t('automotive.col.reason') ?></th>
    <th class="num"><?= t('automotive.col.qty') ?></th><th><?= t('automotive.col.decision') ?></th>
    <th><?= t('automotive.col.owner') ?></th><th><?= t('automotive.col.due') ?></th>
    <th><?= t('automotive.col.status') ?></th><?php if ($canWrite): ?><th><?= t('automotive.col.actions') ?></th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($dispositions as $disp): ?>
    <tr><td><strong><?= e($disp['code']) ?></strong></td>
    <td><?= e($disp['material_code'] ?? $disp['finished_code'] ?? '—') ?></td>
    <td><?= e($disp['location']) ?></td><td><?= e($disp['reason']) ?></td>
    <td class="num"><?= $fmt->number((float)$disp['qty'], 0) ?></td>
    <td><?= t('automotive.disp.decision.' . $disp['decision']) ?></td>
    <td><?= e($disp['owner']) ?></td><td><?= $fmt->date($disp['due_date']) ?></td>
    <td><?= t('automotive.disp.status.' . $disp['status']) ?></td>
    <?php if ($canWrite): ?><td>
      <?php if ($disp['status'] !== 'closed'): ?>
      <form method="post" class="inline-form" novalidate><?= csrf_field() ?>
        <input type="hidden" name="action" value="disposition_decide">
        <input type="hidden" name="id" value="<?= (int)$disp['id'] ?>">
        <select name="decision" aria-label="<?= t('automotive.col.decision') ?>">
          <?php foreach (['pending', 'use_as_is', 'sort', 'rework', 'scrap', 'return'] as $dec): ?>
          <option value="<?= e($dec) ?>"<?= $disp['decision'] === $dec ? ' selected' : '' ?>><?= t('automotive.disp.decision.' . $dec) ?></option>
          <?php endforeach; ?>
        </select>
        <label class="check"><input type="checkbox" name="close" value="1"> <?= t('automotive.disp.status.closed') ?></label>
        <button class="btn ghost" type="submit"><?= t('common.action.save') ?></button>
      </form>
      <?php endif; ?></td><?php endif; ?></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>

<section class="card table-card">
  <h2><?= t('automotive.edi.title') ?></h2>
  <p class="muted"><?= t('automotive.edi.help') ?></p>
  <p><a class="btn ghost" href="/automotive.php?export=edi_csv"><?= t('automotive.edi.export') ?></a></p>
  <table>
    <thead><tr><th><?= t('automotive.col.code') ?></th><th><?= t('automotive.col.type') ?></th>
    <th><?= t('automotive.col.customer') ?></th><th><?= t('automotive.col.product') ?></th>
    <th><?= t('automotive.col.finished_lot') ?></th><th class="num"><?= t('automotive.col.qty') ?></th>
    <th><?= t('automotive.col.due') ?></th><th><?= t('automotive.col.status') ?></th>
    <th><?= t('automotive.col.reference') ?></th></tr></thead>
    <tbody>
    <?php foreach ($ediMessages as $edi): ?>
    <tr><td><strong><?= e($edi['code']) ?></strong></td><td><?= t('automotive.edi.type.' . $edi['type']) ?></td>
    <td><?= e($edi['partner_name'] ?? '—') ?></td><td><?= e($edi['product_name'] ?? '—') ?></td>
    <td><?= e($edi['finished_code'] ?? '—') ?></td>
    <td class="num"><?= $fmt->number((int)$edi['qty']) ?></td>
    <td><?= $fmt->date($edi['due_date']) ?></td>
    <td><?= t('automotive.edi.status.' . $edi['status']) ?></td><td><?= e($edi['reference']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>

<?php if ($canWrite): ?>
<section class="card">
  <h2><?= t('automotive.new.title') ?></h2>
  <details><summary><?= t('automotive.material.new') ?></summary>
    <form method="post" class="form-grid" novalidate><?= csrf_field() ?>
      <input type="hidden" name="action" value="material_lot">
      <label><?= t('automotive.col.lot') ?><input type="text" name="code" required></label>
      <label><?= t('automotive.col.item') ?><select name="item_id">
        <?php foreach ($items as $item): ?><option value="<?= (int)$item['id'] ?>"><?= e($item['name']) ?></option><?php endforeach; ?>
      </select></label>
      <label><?= t('automotive.col.supplier') ?><select name="partner_id">
        <?php foreach ($partners as $partner): ?><option value="<?= (int)$partner['id'] ?>"><?= e($partner['name']) ?></option><?php endforeach; ?>
      </select></label>
      <label><?= t('automotive.col.qty') ?><input type="number" name="qty" step="0.01" min="0" value="0"></label>
      <label><?= t('automotive.col.received') ?><input type="date" name="received_date" value="<?= date('Y-m-d') ?>"></label>
      <label><?= t('automotive.col.expiry') ?><input type="date" name="expiry_date"></label>
      <label><?= t('automotive.col.status') ?><select name="status">
        <?php foreach ($lotStatuses as $st): ?><option value="<?= e($st) ?>"><?= t('automotive.status.' . $st) ?></option><?php endforeach; ?>
      </select></label>
      <div class="form-actions"><button class="btn primary" type="submit"><?= t('common.action.save') ?></button></div>
    </form>
  </details>
  <details><summary><?= t('automotive.finished.new') ?></summary>
    <form method="post" class="form-grid" novalidate><?= csrf_field() ?>
      <input type="hidden" name="action" value="finished_lot">
      <label><?= t('automotive.col.finished_lot') ?><input type="text" name="code" required></label>
      <label><?= t('automotive.col.product') ?><select name="product_id">
        <?php foreach ($products as $product): ?><option value="<?= (int)$product['id'] ?>"><?= e($product['name']) ?></option><?php endforeach; ?>
      </select></label>
      <label><?= t('automotive.col.order') ?><select name="order_id">
        <option value="0">—</option>
        <?php foreach ($orders as $order): ?><option value="<?= (int)$order['id'] ?>"><?= e($order['code']) ?></option><?php endforeach; ?>
      </select></label>
      <label><?= t('automotive.col.customer') ?><select name="partner_id">
        <?php foreach ($partners as $partner): ?><option value="<?= (int)$partner['id'] ?>"><?= e($partner['name']) ?></option><?php endforeach; ?>
      </select></label>
      <label><?= t('automotive.col.qty') ?><input type="number" name="qty" min="0" value="0"></label>
      <label><?= t('automotive.col.material_lot') ?><select name="material_lot_id">
        <option value="0">—</option>
        <?php foreach ($materialLots as $lot): ?><option value="<?= (int)$lot['id'] ?>"><?= e($lot['code']) ?></option><?php endforeach; ?>
      </select></label>
      <label><?= t('automotive.col.material_qty') ?><input type="number" name="material_qty" step="0.01" min="0" value="0"></label>
      <label><?= t('automotive.col.status') ?><select name="status">
        <?php foreach ($finishedStatuses as $st): ?><option value="<?= e($st) ?>"><?= t('automotive.status.' . $st) ?></option><?php endforeach; ?>
      </select></label>
      <div class="form-actions"><button class="btn primary" type="submit"><?= t('common.action.save') ?></button></div>
    </form>
  </details>
  <details><summary><?= t('automotive.ppap.new') ?></summary>
    <form method="post" class="form-grid" novalidate><?= csrf_field() ?>
      <input type="hidden" name="action" value="ppap">
      <label><?= t('automotive.col.product') ?><select name="product_id">
        <?php foreach ($products as $product): ?><option value="<?= (int)$product['id'] ?>"><?= e($product['name']) ?></option><?php endforeach; ?>
      </select></label>
      <label><?= t('automotive.col.customer') ?><select name="partner_id">
        <?php foreach ($partners as $partner): ?><option value="<?= (int)$partner['id'] ?>"><?= e($partner['name']) ?></option><?php endforeach; ?>
      </select></label>
      <label><?= t('automotive.col.level') ?><input type="number" name="level" min="1" max="5" value="3"></label>
      <label><?= t('automotive.col.apqp_phase') ?><select name="apqp_phase">
        <?php for ($phase = 1; $phase <= 5; $phase++): ?>
        <option value="<?= $phase ?>"<?= $phase === 4 ? ' selected' : '' ?>><?= t('automotive.apqp.phase.' . $phase) ?></option>
        <?php endfor; ?>
      </select></label>
      <label><?= t('automotive.col.elements') ?><input type="number" name="elements_done" min="0" max="18" value="0"></label>
      <label><?= t('automotive.col.due') ?><input type="date" name="due_date"></label>
      <label><?= t('automotive.col.status') ?><select name="status">
        <?php foreach ($ppapStatuses as $st): ?><option value="<?= e($st) ?>"><?= t('automotive.ppap.status.' . $st) ?></option><?php endforeach; ?>
      </select></label>
      <div class="form-actions"><button class="btn primary" type="submit"><?= t('common.action.save') ?></button></div>
    </form>
  </details>
  <details><summary><?= t('automotive.pfmea.new') ?></summary>
    <form method="post" class="form-grid" novalidate><?= csrf_field() ?>
      <input type="hidden" name="action" value="pfmea">
      <label><?= t('automotive.col.product') ?><select name="product_id">
        <?php foreach ($products as $product): ?><option value="<?= (int)$product['id'] ?>"><?= e($product['name']) ?></option><?php endforeach; ?>
      </select></label>
      <label><?= t('automotive.col.step') ?><input type="text" name="process_step"></label>
      <label><?= t('automotive.col.failure_mode') ?><input type="text" name="failure_mode" required></label>
      <label>S<input type="number" name="severity" min="1" max="10" value="5"></label>
      <label>O<input type="number" name="occurrence" min="1" max="10" value="5"></label>
      <label>D<input type="number" name="detection" min="1" max="10" value="5"></label>
      <label><?= t('automotive.col.action') ?><input type="text" name="pfmea_action"></label>
      <label><?= t('automotive.col.owner') ?><input type="text" name="owner"></label>
      <div class="form-actions"><button class="btn primary" type="submit"><?= t('common.action.save') ?></button></div>
    </form>
  </details>
  <details><summary><?= t('automotive.control.new') ?></summary>
    <form method="post" class="form-grid" novalidate><?= csrf_field() ?>
      <input type="hidden" name="action" value="control_plan">
      <label><?= t('automotive.col.product') ?><select name="product_id">
        <?php foreach ($products as $product): ?><option value="<?= (int)$product['id'] ?>"><?= e($product['name']) ?></option><?php endforeach; ?>
      </select></label>
      <label><?= t('automotive.col.characteristic') ?><input type="text" name="characteristic" required></label>
      <label><?= t('automotive.col.spec') ?><input type="text" name="spec"></label>
      <label><?= t('automotive.col.method') ?><input type="text" name="method"></label>
      <label><?= t('automotive.col.frequency') ?><input type="text" name="frequency"></label>
      <label><?= t('automotive.col.reaction') ?><input type="text" name="reaction_plan"></label>
      <label class="check"><input type="checkbox" name="special_char" value="1"> <?= t('automotive.control.special') ?></label>
      <div class="form-actions"><button class="btn primary" type="submit"><?= t('common.action.save') ?></button></div>
    </form>
  </details>
  <details><summary><?= t('automotive.msa.new') ?></summary>
    <form method="post" class="form-grid" novalidate><?= csrf_field() ?>
      <input type="hidden" name="action" value="msa">
      <label><?= t('automotive.col.gauge') ?><input type="text" name="gauge_name" required></label>
      <label><?= t('automotive.col.characteristic') ?><input type="text" name="characteristic"></label>
      <label><?= t('automotive.col.study_type') ?><select name="study_type">
        <?php foreach (['grr', 'bias', 'linearity', 'stability', 'attribute'] as $type): ?>
        <option value="<?= e($type) ?>"><?= t('automotive.msa.type.' . $type) ?></option><?php endforeach; ?>
      </select></label>
      <label>%GRR<input type="number" name="grr_percent" step="0.1" min="0" value="0"></label>
      <label>ndc<input type="number" name="ndc" min="0" value="0"></label>
      <label><?= t('automotive.col.due') ?><input type="date" name="due_date"></label>
      <div class="form-actions"><button class="btn primary" type="submit"><?= t('common.action.save') ?></button></div>
    </form>
  </details>
  <details><summary><?= t('automotive.claim.new') ?></summary>
    <form method="post" class="form-grid" novalidate><?= csrf_field() ?>
      <input type="hidden" name="action" value="claim">
      <label><?= t('automotive.col.title') ?><input type="text" name="title" required></label>
      <label><?= t('automotive.col.customer') ?><select name="partner_id">
        <?php foreach ($partners as $partner): ?><option value="<?= (int)$partner['id'] ?>"><?= e($partner['name']) ?></option><?php endforeach; ?>
      </select></label>
      <label><?= t('automotive.col.product') ?><select name="product_id">
        <?php foreach ($products as $product): ?><option value="<?= (int)$product['id'] ?>"><?= e($product['name']) ?></option><?php endforeach; ?>
      </select></label>
      <label><?= t('automotive.col.owner') ?><input type="text" name="owner"></label>
      <label><?= t('automotive.col.due') ?><input type="date" name="due_date"></label>
      <div class="form-actions"><button class="btn primary" type="submit"><?= t('common.action.save') ?></button></div>
    </form>
  </details>
  <details><summary><?= t('automotive.fai.new') ?></summary>
    <form method="post" class="form-grid" novalidate><?= csrf_field() ?>
      <input type="hidden" name="action" value="fai">
      <label><?= t('automotive.col.product') ?><select name="product_id">
        <?php foreach ($products as $product): ?><option value="<?= (int)$product['id'] ?>"><?= e($product['name']) ?></option><?php endforeach; ?>
      </select></label>
      <label><?= t('automotive.col.inspector') ?><input type="text" name="inspector"></label>
      <div class="form-actions"><button class="btn primary" type="submit"><?= t('common.action.save') ?></button></div>
    </form>
  </details>
  <details><summary><?= t('automotive.inspection.new') ?></summary>
    <form method="post" class="form-grid" novalidate><?= csrf_field() ?>
      <input type="hidden" name="action" value="supplier_inspection">
      <label><?= t('automotive.col.supplier') ?><select name="partner_id">
        <?php foreach ($partners as $partner): ?><option value="<?= (int)$partner['id'] ?>"><?= e($partner['name']) ?></option><?php endforeach; ?>
      </select></label>
      <label><?= t('automotive.col.item') ?><select name="item_id">
        <?php foreach ($items as $item): ?><option value="<?= (int)$item['id'] ?>"><?= e($item['name']) ?></option><?php endforeach; ?>
      </select></label>
      <label><?= t('automotive.col.lot') ?><input type="text" name="lot_code"></label>
      <label><?= t('automotive.col.received_qty') ?><input type="number" name="received_qty" min="0" value="0"></label>
      <label><?= t('automotive.col.inspected_qty') ?><input type="number" name="inspected_qty" min="0" value="0"></label>
      <label><?= t('automotive.col.defective_qty') ?><input type="number" name="defective_qty" min="0" value="0"></label>
      <div class="form-actions"><button class="btn primary" type="submit"><?= t('common.action.save') ?></button></div>
    </form>
  </details>
  <details><summary><?= t('automotive.competency.new') ?></summary>
    <form method="post" class="form-grid" novalidate><?= csrf_field() ?>
      <input type="hidden" name="action" value="competency">
      <label><?= t('automotive.col.person') ?><input type="text" name="person" required></label>
      <label><?= t('automotive.col.skill') ?><input type="text" name="skill" required></label>
      <label><?= t('automotive.col.machine') ?><select name="machine_id">
        <option value="0">—</option>
        <?php foreach ($machines as $machine): ?><option value="<?= (int)$machine['id'] ?>"><?= e($machine['name']) ?></option><?php endforeach; ?>
      </select></label>
      <label><?= t('automotive.col.level2') ?><input type="number" name="level" min="1" max="4" value="2"></label>
      <label><?= t('automotive.col.expiry') ?><input type="date" name="expires_date"></label>
      <label><?= t('automotive.col.trainer') ?><input type="text" name="trainer"></label>
      <div class="form-actions"><button class="btn primary" type="submit"><?= t('common.action.save') ?></button></div>
    </form>
  </details>
  <details><summary><?= t('automotive.declaration.new') ?></summary>
    <form method="post" class="form-grid" novalidate><?= csrf_field() ?>
      <input type="hidden" name="action" value="declaration">
      <label><?= t('automotive.col.code') ?><input type="text" name="code" required></label>
      <label><?= t('automotive.col.title') ?><input type="text" name="title" required></label>
      <label><?= t('automotive.col.type') ?><select name="type">
        <?php foreach (['reach', 'rohs', 'imds', 'conflict', 'material'] as $type): ?>
        <option value="<?= e($type) ?>"><?= t('automotive.declaration.type.' . $type) ?></option><?php endforeach; ?>
      </select></label>
      <label><?= t('automotive.col.supplier') ?><select name="partner_id">
        <option value="0">—</option>
        <?php foreach ($partners as $partner): ?><option value="<?= (int)$partner['id'] ?>"><?= e($partner['name']) ?></option><?php endforeach; ?>
      </select></label>
      <label><?= t('automotive.col.product') ?><select name="product_id">
        <option value="0">—</option>
        <?php foreach ($products as $product): ?><option value="<?= (int)$product['id'] ?>"><?= e($product['name']) ?></option><?php endforeach; ?>
      </select></label>
      <label><?= t('automotive.col.issued') ?><input type="date" name="issued_date"></label>
      <label><?= t('automotive.col.expiry') ?><input type="date" name="expires_date"></label>
      <div class="form-actions"><button class="btn primary" type="submit"><?= t('common.action.save') ?></button></div>
    </form>
  </details>
  <details><summary><?= t('automotive.audit.new') ?></summary>
    <form method="post" class="form-grid" novalidate><?= csrf_field() ?>
      <input type="hidden" name="action" value="audit">
      <label><?= t('automotive.col.type') ?><select name="type">
        <option value="internal"><?= t('automotive.audit.type.internal') ?></option>
        <option value="lpa"><?= t('automotive.audit.type.lpa') ?></option>
      </select></label>
      <label><?= t('automotive.col.area') ?><input type="text" name="area" required></label>
      <label><?= t('automotive.col.planned_date') ?><input type="date" name="planned_date"></label>
      <label><?= t('automotive.col.auditor') ?><input type="text" name="auditor"></label>
      <div class="form-actions"><button class="btn primary" type="submit"><?= t('common.action.save') ?></button></div>
    </form>
  </details>
  <details><summary><?= t('automotive.audit.finding.new') ?></summary>
    <form method="post" class="form-grid" novalidate><?= csrf_field() ?>
      <input type="hidden" name="action" value="audit_finding">
      <label><?= t('automotive.audit.title') ?><select name="audit_id">
        <?php foreach ($audits as $audit): ?><option value="<?= (int)$audit['id'] ?>"><?= e($audit['code']) ?> · <?= e($audit['area']) ?></option><?php endforeach; ?>
      </select></label>
      <label><?= t('automotive.col.checkpoint') ?><input type="text" name="checkpoint" required></label>
      <label><?= t('automotive.col.result') ?><select name="result">
        <?php foreach (['conform', 'minor', 'major', 'na'] as $res): ?>
        <option value="<?= e($res) ?>"><?= t('automotive.audit.result.' . $res) ?></option><?php endforeach; ?>
      </select></label>
      <label><?= t('automotive.col.finding') ?><input type="text" name="finding"></label>
      <label><?= t('automotive.col.action') ?><input type="text" name="finding_action"></label>
      <label><?= t('automotive.col.owner') ?><input type="text" name="owner"></label>
      <label><?= t('automotive.col.due') ?><input type="date" name="due_date"></label>
      <div class="form-actions"><button class="btn primary" type="submit"><?= t('common.action.save') ?></button></div>
    </form>
  </details>
  <details><summary><?= t('automotive.ecn.new') ?></summary>
    <form method="post" class="form-grid" novalidate><?= csrf_field() ?>
      <input type="hidden" name="action" value="ecn">
      <label><?= t('automotive.col.title') ?><input type="text" name="title" required></label>
      <label><?= t('automotive.col.product') ?><select name="product_id">
        <option value="0">—</option>
        <?php foreach ($products as $product): ?><option value="<?= (int)$product['id'] ?>"><?= e($product['name']) ?></option><?php endforeach; ?>
      </select></label>
      <label><?= t('automotive.col.process') ?><input type="text" name="process_desc"></label>
      <label><?= t('automotive.col.risk') ?><select name="risk_level">
        <?php foreach (['low', 'medium', 'high'] as $risk): ?>
        <option value="<?= e($risk) ?>"><?= t('automotive.ecn.risk.' . $risk) ?></option><?php endforeach; ?>
      </select></label>
      <label class="check"><input type="checkbox" name="ppap_required" value="1"> <?= t('automotive.col.ppap_required') ?></label>
      <label><?= t('automotive.col.ppap_package') ?><select name="ppap_id">
        <option value="0">—</option>
        <?php foreach ($ppaps as $pp): ?><option value="<?= (int)$pp['id'] ?>"><?= e($pp['product_name'] ?? '') ?> · <?= t('automotive.ppap.status.' . $pp['status']) ?></option><?php endforeach; ?>
      </select></label>
      <label><?= t('automotive.col.customer_approval') ?><select name="customer_approval">
        <?php foreach (['not_required', 'pending', 'approved', 'rejected'] as $ca): ?>
        <option value="<?= e($ca) ?>"><?= t('automotive.ecn.customer.' . $ca) ?></option><?php endforeach; ?>
      </select></label>
      <label><?= t('automotive.col.owner') ?><input type="text" name="owner"></label>
      <label><?= t('automotive.col.due') ?><input type="date" name="due_date"></label>
      <div class="form-actions"><button class="btn primary" type="submit"><?= t('common.action.save') ?></button></div>
    </form>
  </details>
  <details><summary><?= t('automotive.disp.new') ?></summary>
    <form method="post" class="form-grid" novalidate><?= csrf_field() ?>
      <input type="hidden" name="action" value="disposition">
      <label><?= t('automotive.col.material_lot') ?><select name="material_lot_id">
        <option value="0">—</option>
        <?php foreach ($materialLots as $lot): ?><option value="<?= (int)$lot['id'] ?>"><?= e($lot['code']) ?></option><?php endforeach; ?>
      </select></label>
      <label><?= t('automotive.col.finished_lot') ?><select name="finished_lot_id">
        <option value="0">—</option>
        <?php foreach ($finishedLots as $lot): ?><option value="<?= (int)$lot['id'] ?>"><?= e($lot['code']) ?></option><?php endforeach; ?>
      </select></label>
      <label><?= t('automotive.col.location') ?><input type="text" name="location"></label>
      <label><?= t('automotive.col.reason') ?><input type="text" name="reason"></label>
      <label><?= t('automotive.col.qty') ?><input type="number" name="qty" step="0.01" min="0" value="0"></label>
      <label><?= t('automotive.col.owner') ?><input type="text" name="owner"></label>
      <label><?= t('automotive.col.due') ?><input type="date" name="due_date"></label>
      <div class="form-actions"><button class="btn primary" type="submit"><?= t('common.action.save') ?></button></div>
    </form>
  </details>
  <details><summary><?= t('automotive.edi.new') ?></summary>
    <form method="post" class="form-grid" novalidate><?= csrf_field() ?>
      <input type="hidden" name="action" value="edi">
      <label><?= t('automotive.col.type') ?><select name="type">
        <option value="calloff"><?= t('automotive.edi.type.calloff') ?></option>
        <option value="asn"><?= t('automotive.edi.type.asn') ?></option>
      </select></label>
      <label><?= t('automotive.col.customer') ?><select name="partner_id">
        <option value="0">—</option>
        <?php foreach ($partners as $partner): ?><option value="<?= (int)$partner['id'] ?>"><?= e($partner['name']) ?></option><?php endforeach; ?>
      </select></label>
      <label><?= t('automotive.col.product') ?><select name="product_id">
        <option value="0">—</option>
        <?php foreach ($products as $product): ?><option value="<?= (int)$product['id'] ?>"><?= e($product['name']) ?></option><?php endforeach; ?>
      </select></label>
      <label><?= t('automotive.col.finished_lot') ?><select name="finished_lot_id">
        <option value="0">—</option>
        <?php foreach ($finishedLots as $lot): ?><option value="<?= (int)$lot['id'] ?>"><?= e($lot['code']) ?></option><?php endforeach; ?>
      </select></label>
      <label><?= t('automotive.col.qty') ?><input type="number" name="qty" min="0" value="0"></label>
      <label><?= t('automotive.col.due') ?><input type="date" name="due_date"></label>
      <label><?= t('automotive.col.status') ?><select name="status">
        <?php foreach (['received', 'confirmed', 'shipped', 'cancelled'] as $st): ?>
        <option value="<?= e($st) ?>"><?= t('automotive.edi.status.' . $st) ?></option><?php endforeach; ?>
      </select></label>
      <label><?= t('automotive.col.reference') ?><input type="text" name="reference"></label>
      <div class="form-actions"><button class="btn primary" type="submit"><?= t('common.action.save') ?></button></div>
    </form>
  </details>
</section>
<?php endif; ?>
<?php View::footer(); ?>
