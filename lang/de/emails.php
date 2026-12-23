<?php
// Nyelv: Deutsch — állapot: teljes — utolsó módosítás: 2026-12-21
return [
    'emails.title' => 'Benachrichtigungen',
    'emails.note' => 'Vorschau der E-Mail-Vorlagen in der Sitzungssprache. Demo-Umgebung: Es erfolgt kein echter Versand; der Versand wird simuliert und protokolliert.',
    'emails.template.label' => 'Vorlage',
    'emails.preview.title' => 'Vorschau',
    'emails.preview.recipient' => 'Empfänger',
    'emails.preview.subject' => 'Betreff',
    'emails.preview.body' => 'Text',
    'emails.action.send_demo' => 'Versand simulieren (Demo)',
    'emails.sent' => 'Simulierter Versand protokolliert: {template} → {recipient}',
    'emails.log.title' => 'Protokoll der simulierten Versendungen',
    'emails.log.empty' => 'Noch kein simulierter Versand.',
    'emails.andon.name' => 'Andon-Eskalation',
    'emails.andon.subject' => '[Andon] {machine}: {alert}',
    'emails.andon.body' => 'Sehr geehrte/r {name},

An der Maschine {machine} ist eine Andon-Eskalation aufgetreten: {alert}.
Zeitpunkt: {datetime}
Bitte prüfen Sie die Maschine und den laufenden Auftrag ({order}).

Mit freundlichen Grüßen
Syntraiq MES',
    'emails.maintenance.name' => 'Fällige Instandhaltung',
    'emails.maintenance.subject' => '[Instandhaltung] Fällig: {task} ({machine})',
    'emails.maintenance.body' => 'Sehr geehrte/r {name},

Die folgende Instandhaltungsaufgabe ist fällig: {task}
Maschine: {machine}
Fälligkeitsdatum: {due}
Verantwortlich: {assignee}

Bitte planen Sie die Aufgabe ein.

Mit freundlichen Grüßen
Syntraiq MES',
    'emails.digest.name' => 'Tageszusammenfassung',
    'emails.digest.subject' => '[Syntraiq] Tageszusammenfassung — {date}',
    'emails.digest.body' => 'Sehr geehrte/r {name},

Tageszusammenfassung ({date}):
- Durchschnittliche OEE: {oee}
- Produzierende Maschinen: {running} / {total}
- Ausschuss gesamt: {scrap} Stk.
- Offene CAPA-Tickets: {capa}

Details in der Syntraiq-Oberfläche.

Mit freundlichen Grüßen
Syntraiq MES',
    'emails.note_live' => 'Vorschau der E-Mail-Vorlagen in der Sitzungssprache. Live-Modus: Echter E-Mail-Versand ist nicht angebunden; der Versand wird weiterhin simuliert und protokolliert.',
    'emails.action.send_live' => 'Versand simulieren',
    'emails.sent_live' => 'Simulierter Versand protokolliert (keine echte E-Mail gesendet): {template} → {recipient}',
    'emails.log.title_live' => 'Protokoll der simulierten Versendungen',
    'emails.log.empty_live' => 'Noch kein simulierter Versand.',
];
