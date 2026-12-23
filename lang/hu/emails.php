<?php
// Nyelv: Magyar — állapot: teljes — utolsó módosítás: 2026-12-21
return [
    'emails.title' => 'Értesítések',
    'emails.note' => 'E-mail sablonok előnézete a munkamenet nyelvén. Demó környezet: valódi küldés nem történik, a küldés szimulált és naplózott.',
    'emails.template.label' => 'Sablon',
    'emails.preview.title' => 'Előnézet',
    'emails.preview.recipient' => 'Címzett',
    'emails.preview.subject' => 'Tárgy',
    'emails.preview.body' => 'Törzs',
    'emails.action.send_demo' => 'Küldés szimulálása (demó)',
    'emails.sent' => 'Szimulált küldés naplózva: {template} → {recipient}',
    'emails.log.title' => 'Szimulált küldések naplója',
    'emails.log.empty' => 'Még nincs szimulált küldés.',
    'emails.andon.name' => 'Andon-eszkaláció',
    'emails.andon.subject' => '[Andon] {machine}: {alert}',
    'emails.andon.body' => 'Tisztelt {name}!

A(z) {machine} gépen Andon-eszkaláció történt: {alert}.
Időpont: {datetime}
Kérjük, ellenőrizze a gépet és a futó rendelést ({order}).

Üdvözlettel:
Syntraiq MES',
    'emails.maintenance.name' => 'Karbantartási esedékesség',
    'emails.maintenance.subject' => '[Karbantartás] Esedékes: {task} ({machine})',
    'emails.maintenance.body' => 'Tisztelt {name}!

A következő karbantartási feladat esedékessé vált: {task}
Gép: {machine}
Határidő: {due}
Felelős: {assignee}

Kérjük, ütemezze be a feladatot.

Üdvözlettel:
Syntraiq MES',
    'emails.digest.name' => 'Napi összefoglaló',
    'emails.digest.subject' => '[Syntraiq] Napi összefoglaló — {date}',
    'emails.digest.body' => 'Tisztelt {name}!

Napi összefoglaló ({date}):
- Átlagos OEE: {oee}
- Termelő gépek: {running} / {total}
- Selejt összesen: {scrap} db
- Nyitott CAPA hibajegyek: {capa}

Részletek a Syntraiq felületén.

Üdvözlettel:
Syntraiq MES',
    'emails.note_live' => 'E-mail sablonok előnézete a munkamenet nyelvén. Éles mód: valódi e-mail küldés nincs bekötve, a küldés továbbra is szimulált és naplózott.',
    'emails.action.send_live' => 'Küldés szimulálása',
    'emails.sent_live' => 'Szimulált küldés naplózva (valódi e-mail nem ment ki): {template} → {recipient}',
    'emails.log.title_live' => 'Szimulált küldések naplója',
    'emails.log.empty_live' => 'Még nincs szimulált küldés.',
];
