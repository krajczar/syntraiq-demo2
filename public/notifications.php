<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
$user = requireLogin();
Auth::requirePage('notifications');

$templates = ['andon', 'maintenance', 'digest'];
$selected = in_array($_GET['template'] ?? '', $templates, true) ? $_GET['template'] : 'andon';
$notice = null;

// Mintaadatok a sablonokhoz az élő demó-adatbázisból.
$machines = Data::machines($db);
$alerts = Data::alerts($db);
$tasks = Data::maintenanceTasks($db);
$scrap = Data::scrapPareto($db);
$capa = Data::capaTickets($db);
$running = count(array_filter($machines, fn($m) => $m['status'] === 'running'));
$avgOee = $machines ? array_sum(array_column($machines, 'oee')) / count($machines) : 0;
$alert = $alerts[0] ?? null;
$task = null;
foreach ($tasks as $row) {
    if ($row['status'] !== 'done' && $row['machine_name']) {
        $task = $row;
        break;
    }
}
$task ??= $tasks[0] ?? null;
$isDemo = SystemMode::isDemo($db);
$recipient = $isDemo
    ? $user['display_name'] . ' (' . $user['username'] . '@demo.syntraiq.eu)'
    : $user['display_name'] . ' (' . $user['username'] . ')';

$params = [
    'andon' => [
        'name' => $user['display_name'],
        'machine' => $alert['machine_name'] ?? ($machines[0]['name'] ?? '—'),
        'alert' => $alert ? t($alert['message_key'], ['machine' => $alert['machine_name'] ?? '—']) : '—',
        'datetime' => $fmt->dateTime($alert['created_at'] ?? date('Y-m-d H:i:s')),
        'order' => $machines[0]['order_code'] ?? '—',
    ],
    'maintenance' => [
        'name' => $user['display_name'],
        'task' => $task['title'] ?? '—',
        'machine' => $task['machine_name'] ?? '—',
        'due' => $fmt->date($task['due_date'] ?? null),
        'assignee' => $task['assignee'] ?? '—',
    ],
    'digest' => [
        'name' => $user['display_name'],
        'date' => $fmt->date(date('Y-m-d')),
        'oee' => $fmt->percent((float)$avgOee),
        'running' => $running,
        'total' => count($machines),
        'scrap' => $fmt->number((int)array_sum(array_column($scrap, 'qty'))),
        'capa' => count(array_filter($capa, fn($c) => $c['status'] !== 'closed')),
    ],
];
$subject = t('emails.' . $selected . '.subject', $params[$selected]);
$body = t('emails.' . $selected . '.body', $params[$selected]);

$logFile = APP_ROOT . '/storage/logs/mail.log';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    Auth::requireWrite('notifications');
    // Valódi e-mail küldés egyik módban sincs bekötve: csak naplózás
    // (storage/logs/mail.log). A feliratok ezt mindkét módban jelzik.
    $dir = dirname($logFile);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    @file_put_contents(
        $logFile,
        date('c') . "\tSIMULATED\t{$lang}\t{$selected}\t{$recipient}\t{$subject}\n",
        FILE_APPEND | LOCK_EX
    );
    $notice = t($isDemo ? 'emails.sent' : 'emails.sent_live', ['template' => t('emails.' . $selected . '.name'), 'recipient' => $recipient]);
}
$logLines = is_file($logFile)
    ? array_slice(array_filter(explode("\n", (string)file_get_contents($logFile))), -10)
    : [];

View::header('emails.title', 'notifications');
?>
<p class="muted"><?= t($isDemo ? 'emails.note' : 'emails.note_live') ?></p>
<?php if ($notice): ?>
<p class="notice success" data-toast="<?= e(html_entity_decode($notice, ENT_QUOTES, 'UTF-8')) ?>"><?= $notice ?></p>
<?php endif; ?>

<section class="card">
  <form method="get">
    <label><?= t('emails.template.label') ?>
      <select name="template" onchange="this.form.submit()">
        <?php foreach ($templates as $tpl): ?>
        <option value="<?= e($tpl) ?>"<?= $selected === $tpl ? ' selected' : '' ?>><?= t('emails.' . $tpl . '.name') ?></option>
        <?php endforeach; ?>
      </select>
    </label>
  </form>
</section>

<section class="card">
  <h2><?= t('emails.preview.title') ?> — <?= t('emails.' . $selected . '.name') ?></h2>
  <p><strong><?= t('emails.preview.recipient') ?>:</strong> <?= e($recipient) ?></p>
  <p><strong><?= t('emails.preview.subject') ?>:</strong> <?= $subject ?></p>
  <p><strong><?= t('emails.preview.body') ?>:</strong></p>
  <pre style="white-space:pre-wrap;font-family:inherit;background:var(--surface-muted,#f8fafc);border:1px solid var(--border,#e2e8f0);border-radius:8px;padding:12px;"><?= $body ?></pre>
  <?php if (Auth::canWrite('notifications')): ?>
<form method="post" action="/notifications.php?template=<?= e($selected) ?>">
    <?= csrf_field() ?>
    <button class="btn primary" type="submit"><?= t($isDemo ? 'emails.action.send_demo' : 'emails.action.send_live') ?></button>
  </form>
<?php endif; ?>
</section>

<section class="card">
  <h2><?= t($isDemo ? 'emails.log.title' : 'emails.log.title_live') ?></h2>
  <?php if (!$logLines): ?>
  <p class="muted"><?= t($isDemo ? 'emails.log.empty' : 'emails.log.empty_live') ?></p>
  <?php else: ?>
  <ul>
    <?php foreach (array_reverse($logLines) as $line): ?>
    <li><code><?= e($line) ?></code></li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>
<?php View::footer(); ?>
