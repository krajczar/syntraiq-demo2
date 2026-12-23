<?php
// Nyelv: English — állapot: teljes — utolsó módosítás: 2026-12-21
return [
    'emails.title' => 'Notifications',
    'emails.note' => 'Preview of e-mail templates in the session language. Demo environment: no real sending takes place; sending is simulated and logged.',
    'emails.template.label' => 'Template',
    'emails.preview.title' => 'Preview',
    'emails.preview.recipient' => 'Recipient',
    'emails.preview.subject' => 'Subject',
    'emails.preview.body' => 'Body',
    'emails.action.send_demo' => 'Simulate sending (demo)',
    'emails.sent' => 'Simulated sending logged: {template} → {recipient}',
    'emails.log.title' => 'Simulated sending log',
    'emails.log.empty' => 'No simulated sending yet.',
    'emails.andon.name' => 'Andon escalation',
    'emails.andon.subject' => '[Andon] {machine}: {alert}',
    'emails.andon.body' => 'Dear {name},

An Andon escalation occurred on machine {machine}: {alert}.
Time: {datetime}
Please check the machine and the running order ({order}).

Best regards,
Syntraiq MES',
    'emails.maintenance.name' => 'Maintenance due',
    'emails.maintenance.subject' => '[Maintenance] Due: {task} ({machine})',
    'emails.maintenance.body' => 'Dear {name},

The following maintenance task is due: {task}
Machine: {machine}
Due date: {due}
Assignee: {assignee}

Please schedule the task.

Best regards,
Syntraiq MES',
    'emails.digest.name' => 'Daily summary',
    'emails.digest.subject' => '[Syntraiq] Daily summary — {date}',
    'emails.digest.body' => 'Dear {name},

Daily summary ({date}):
- Average OEE: {oee}
- Machines running: {running} / {total}
- Total scrap: {scrap} pcs
- Open CAPA tickets: {capa}

Details on the Syntraiq interface.

Best regards,
Syntraiq MES',
    'emails.note_live' => 'Preview of e-mail templates in the session language. Live mode: real e-mail sending is not connected; sending is still simulated and logged.',
    'emails.action.send_live' => 'Simulate sending',
    'emails.sent_live' => 'Simulated sending logged (no real e-mail was sent): {template} → {recipient}',
    'emails.log.title_live' => 'Simulated sending log',
    'emails.log.empty_live' => 'No simulated sending yet.',
];
