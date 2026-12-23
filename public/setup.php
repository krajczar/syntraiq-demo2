<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
require APP_ROOT . '/src/SetupCalc.php';
requireLogin();
Auth::requirePage('setup');

// A számítás nem ír szerveroldali állapotot, ezért minden olvasási joggal
// rendelkező szerepkör használhatja; a POST-ot CSRF-token védi.
$input = [
    'material' => 'ABS', 'shot_weight' => '', 'part_weight' => '',
    'cavities' => 1, 'runner_weight' => '', 'wall' => '',
    'flow_length' => '', 'screw' => '', 'clamp' => '',
    'projected_area' => '', 'defect' => 'SHORTSHOT', 'severity' => 'medium',
];
$result = null;
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    foreach (array_keys($input) as $key) {
        $input[$key] = $_POST[$key] ?? $input[$key];
    }
    if (($_POST['action'] ?? '') === 'sample') {
        $input = SetupCalc::SAMPLE;
    }
    $input['defect'] = in_array($input['defect'], SetupCalc::DEFECTS, true) ? $input['defect'] : 'SHORTSHOT';
    $input['severity'] = in_array($input['severity'], SetupCalc::SEVERITIES, true) ? $input['severity'] : 'medium';
    $calc = SetupCalc::calculate($input);
    $errors = $calc['errors'];
    if (!$errors) {
        $result = $calc;
    }
}

$escalation = $result !== null && SetupCalc::needsEscalation(
    $result['utilization'], (string)$input['defect'], (string)$input['severity']
);

View::header('setup.title', 'setup');
View::help('setup');
?>
<p class="muted"><?= t('setup.intro') ?></p>
<?php foreach ($errors as $error): ?>
<p class="notice error"><?= t($error) ?></p>
<?php endforeach; ?>

<section class="card no-print">
  <h2><?= t('setup.form.title') ?></h2>
  <form method="post" id="setupForm">
    <?= csrf_field() ?>
    <div class="form-grid">
      <label><?= t('setup.form.material') ?>
        <select name="material">
          <?php foreach (array_keys(SetupCalc::MATERIALS) as $code): ?>
          <option value="<?= e($code) ?>"<?= $input['material'] === $code ? ' selected' : '' ?>><?= e($code) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label><?= t('setup.form.shot_weight') ?>
        <input type="number" step="any" min="0" name="shot_weight" value="<?= e((string)$input['shot_weight']) ?>">
      </label>
      <label><?= t('setup.form.wall') ?>
        <input type="number" step="any" min="0" name="wall" value="<?= e((string)$input['wall']) ?>" required>
      </label>
      <label><?= t('setup.form.flow_length') ?>
        <input type="number" step="any" min="0" name="flow_length" value="<?= e((string)$input['flow_length']) ?>" required>
      </label>
      <label><?= t('setup.form.screw') ?>
        <input type="number" step="any" min="0" name="screw" value="<?= e((string)$input['screw']) ?>" required>
      </label>
      <label><?= t('setup.form.clamp') ?>
        <input type="number" step="any" min="0" name="clamp" value="<?= e((string)$input['clamp']) ?>" required>
      </label>
      <label><?= t('setup.form.projected_area') ?>
        <input type="number" step="any" min="0" name="projected_area" value="<?= e((string)$input['projected_area']) ?>">
      </label>
    </div>
    <p class="muted small"><?= t('setup.form.shot_weight_hint') ?></p>
    <div class="form-grid">
      <label><?= t('setup.form.part_weight') ?>
        <input type="number" step="any" min="0" name="part_weight" value="<?= e((string)$input['part_weight']) ?>">
      </label>
      <label><?= t('setup.form.cavities') ?>
        <input type="number" step="1" min="1" name="cavities" value="<?= e((string)$input['cavities']) ?>">
      </label>
      <label><?= t('setup.form.runner_weight') ?>
        <input type="number" step="any" min="0" name="runner_weight" value="<?= e((string)$input['runner_weight']) ?>">
      </label>
    </div>
    <h2><?= t('setup.defect.title') ?></h2>
    <div class="form-grid">
      <label><?= t('setup.defect.select') ?>
        <select name="defect">
          <?php foreach (SetupCalc::DEFECTS as $code): ?>
          <option value="<?= e($code) ?>"<?= $input['defect'] === $code ? ' selected' : '' ?>><?= t('setup.defect.' . $code . '.name') ?> (<?= e($code) ?>)</option>
          <?php endforeach; ?>
        </select>
      </label>
      <label><?= t('setup.defect.severity') ?>
        <select name="severity">
          <?php foreach (SetupCalc::SEVERITIES as $sev): ?>
          <option value="<?= e($sev) ?>"<?= $input['severity'] === $sev ? ' selected' : '' ?>><?= t('setup.severity.' . $sev) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
    </div>
    <div class="form-actions">
      <button class="btn primary" type="submit" name="action" value="calculate"><?= t('setup.calculate') ?></button>
      <button class="btn" type="submit" name="action" value="sample" formnovalidate><?= t('setup.sample') ?></button>
      <?php if ($result): ?>
      <button class="btn" type="button" id="printBtn"><?= t('setup.print') ?></button>
      <?php endif; ?>
    </div>
  </form>
  <p class="muted small"><?= t('setup.disclaimer') ?></p>
</section>

<?php if ($result): $mat = $result['mat']; ?>
<section class="card print-sheet" id="setupSheet">
  <h2><?= t('setup.sheet.title') ?> — <?= e($result['material']) ?></h2>
  <p class="muted small"><?= t('setup.sheet.generated') ?>: <?= e($fmt->dateTime(date('Y-m-d H:i:s'))) ?></p>
  <div class="grid-2">
    <div>
      <h3><?= t('setup.material.title') ?></h3>
      <table>
        <tr><td><?= t('setup.material.melt') ?></td><td class="num"><?= $fmt->number($mat['melt'][0]) ?>–<?= $fmt->number($mat['melt'][1]) ?> °C</td></tr>
        <tr><td><?= t('setup.material.mold') ?></td><td class="num"><?= $fmt->number($mat['mold'][0]) ?>–<?= $fmt->number($mat['mold'][1]) ?> °C</td></tr>
        <tr><td><?= t('setup.material.density') ?></td><td class="num"><?= $fmt->number($mat['density'], 2) ?> g/cm³</td></tr>
        <tr><td><?= t('setup.material.shrink') ?></td><td class="num"><?= $fmt->percent($mat['shrink'], 1) ?></td></tr>
      </table>
      <h3><?= t('setup.result.temps') ?></h3>
      <table>
        <?php foreach ($result['temps'] as $zone => $temp): ?>
        <tr><td><?= t('setup.temp.' . $zone) ?></td><td class="num"><?= $fmt->number($temp) ?> °C</td></tr>
        <?php endforeach; ?>
      </table>
    </div>
    <div>
      <h3><?= t('setup.result.title') ?></h3>
      <table>
        <tr><td><?= t('setup.result.shot_weight') ?></td><td class="num"><?= $fmt->number($result['shot_weight'], 1) ?> g</td></tr>
        <tr><td><?= t('setup.result.volume') ?></td><td class="num"><?= $fmt->number($result['volume'], 1) ?> cm³</td></tr>
        <tr><td><?= t('setup.result.stroke') ?></td><td class="num"><?= $fmt->number($result['stroke'], 1) ?> mm</td></tr>
        <tr><td><?= t('setup.result.cushion') ?></td><td class="num"><?= $fmt->number($result['cushion'], 1) ?> mm</td></tr>
        <tr><td><?= t('setup.result.dose_position') ?></td><td class="num"><?= $fmt->number($result['dose_position'], 1) ?> mm</td></tr>
        <tr><td><?= t('setup.result.vp_position') ?></td><td class="num"><?= $fmt->number($result['vp_position'], 1) ?> mm</td></tr>
        <tr><td><?= t('setup.result.flow_ratio') ?></td><td class="num"><?= $fmt->number($result['flow_ratio']) ?></td></tr>
        <tr><td><?= t('setup.result.fill_time') ?></td><td class="num"><?= $fmt->number($result['fill_time'], 2) ?> s</td></tr>
        <tr><td><?= t('setup.result.screw_speed') ?></td><td class="num"><?= $fmt->number($result['screw_speed']) ?> mm/s</td></tr>
        <tr><td><?= t('setup.result.speed_profile') ?></td><td class="num"><?= implode(' – ', array_map(fn($v) => $fmt->number($v), $result['speed_profile'])) ?> mm/s</td></tr>
        <tr><td><?= t('setup.result.pack_time') ?></td><td class="num"><?= $fmt->number($result['pack_time'], 1) ?> s</td></tr>
        <tr><td><?= t('setup.result.cooling') ?></td><td class="num"><?= $fmt->number($result['cooling'], 1) ?> s</td></tr>
        <tr><td><?= t('setup.result.cycle') ?></td><td class="num"><?= $fmt->number($result['cycle'], 1) ?> s</td></tr>
        <?php if ($result['required_clamp'] !== null): ?>
        <tr><td><?= t('setup.result.required_clamp') ?></td><td class="num"><?= $fmt->number($result['required_clamp']) ?> t</td></tr>
        <tr><td><?= t('setup.result.utilization') ?></td><td class="num"><?= $fmt->percent($result['utilization']) ?></td></tr>
        <?php else: ?>
        <tr><td colspan="2" class="muted"><?= t('setup.result.no_area') ?></td></tr>
        <?php endif; ?>
        <tr><td><?= t('setup.window.title') ?></td><td class="num"><strong><?= t('setup.window.' . $result['window']) ?></strong></td></tr>
      </table>
    </div>
  </div>
  <?php foreach ($result['warnings'] as $warning): ?>
  <p class="notice error"><?= t($warning) ?></p>
  <?php endforeach; ?>

  <h3><?= t('setup.defect.title') ?>: <?= t('setup.defect.' . $input['defect'] . '.name') ?>
    (<?= e((string)$input['defect']) ?>, <?= t('setup.severity.' . $input['severity']) ?>)</h3>
  <p><?= t('setup.defect.' . $input['defect'] . '.desc') ?></p>
  <?php if ($escalation): ?>
  <p class="notice error"><strong><?= t('setup.escalation.title') ?></strong></p>
  <p><?= t('setup.escalation.text') ?></p>
  <ul>
    <?php foreach (explode('|', t('setup.escalation.checklist')) as $item): ?>
    <li><?= e($item) ?></li>
    <?php endforeach; ?>
  </ul>
  <?php else: ?>
  <p><strong><?= t('setup.defect.advice') ?></strong></p>
  <ul>
    <?php foreach (explode('|', t('setup.defect.' . $input['defect'] . '.advice')) as $item): ?>
    <li><?= e($item) ?></li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
  <p class="muted small"><?= t('setup.disclaimer') ?></p>
</section>
<?php endif; ?>

<section class="card no-print" id="savedCard"
  data-msg-saved="<?= t('setup.saved.done') ?>"
  data-msg-loaded="<?= t('setup.saved.loaded') ?>"
  data-msg-deleted="<?= t('setup.saved.deleted') ?>"
  data-msg-imported="<?= t('setup.saved.imported') ?>"
  data-msg-import-error="<?= t('setup.saved.import_error') ?>"
  data-msg-name-required="<?= t('setup.saved.name_required') ?>"
  data-msg-empty="<?= t('setup.saved.empty') ?>"
  data-label-load="<?= t('setup.saved.load') ?>"
  data-label-delete="<?= t('setup.saved.delete') ?>">
  <h2><?= t('setup.saved.title') ?></h2>
  <div class="toolbar">
    <input type="text" id="saveName" placeholder="<?= t('setup.saved.name') ?>" aria-label="<?= t('setup.saved.name') ?>">
    <button class="btn primary" type="button" id="saveBtn"><?= t('setup.saved.save') ?></button>
    <button class="btn" type="button" id="exportBtn"><?= t('setup.saved.export') ?></button>
    <label class="btn" for="importFile"><?= t('setup.saved.import') ?></label>
    <input type="file" id="importFile" accept="application/json,.json" hidden>
  </div>
  <p class="muted small" id="savedMsg" role="status"></p>
  <ul class="machine-list" id="savedList"></ul>
</section>
<script src="/assets/setup.js"></script>
<?php View::footer(); ?>
