<?php
// Language: Deutsch — status: complete — last modified: 2026-12-21
return [
    'help.toggle' => 'Hilfe zu dieser Ansicht',
    'help.dashboard.title' => 'Dashboard — Hilfe',
    'help.dashboard.text' => 'Das Dashboard zeigt den Anlagenstatus auf einen Blick: durchschnittliche OEE, produzierende Maschinen, Aufträge in Produktion und Ausschussquote. Maschinenzustände und Meldungen heben dringende Punkte hervor; die Diagramme zeigen die OEE der letzten 7 Tage und den Ausschuss nach Ursache.',
    'help.machines.title' => 'Maschinen — Hilfe',
    'help.machines.text' => 'Die Maschinenliste zeigt jede Spritzgießmaschine mit Status, aktuellem Produkt und Auftrag, OEE, Zykluszeit und Schüssen heute. Mit Suche und Statusfilter lässt sich die Liste eingrenzen. Neue Maschinen werden über das Formular oben angelegt (Admin), auf Wunsch mit sofortigem API-Token für das Edge-Gerät; über Bearbeiten lassen sich die Maschinendaten ändern.',
    'help.orders.title' => 'Aufträge — Hilfe',
    'help.orders.text' => 'Einen neuen Fertigungsauftrag legen Sie mit Produkt, Menge, Liefertermin und Priorität an. Die Liste zeigt Auftragsfortschritt, zugeordnete Maschine und Restmenge.',
    'help.production.title' => 'Produktionsbereich — Hilfe',
    'help.production.text' => 'Der Produktionsbereich zeigt je Maschine den laufenden Auftrag, das Produkt, das Werkzeug und den Fortschritt. Über das Erfassungsformular melden Sie Gutteile und Ausschuss; Auftragsfortschritt und Ausschuss-Pareto aktualisieren sich sofort.',
    'help.setup.title' => 'Einstellassistent — Hilfe',
    'help.setup.text' => 'Mit Material, Schussgewicht, Wanddicke, Fließweglänge, Schneckendurchmesser und Schließkraft erhalten Sie T1-Startparameter: Dosierweg, Polster, V/P-Umschaltung, Temperaturen, Kühlzeit und Schließkraftprüfung. Der Fehlerberater gibt schrittweise Empfehlungen mit kanonischen Fehlercodes; Berechnungen lassen sich im Browser speichern und als Einstellblatt drucken.',
    'help.andon.title' => 'Andon-Tafel — Hilfe',
    'help.andon.text' => 'Die Andon-Tafel zeigt den Live-Anlagenstatus für große Bildschirme: Status je Maschine, OEE, Zykluszeit-Abweichung vom Soll und Datenaktualität. Hilferufe an Schichtleiter, Material, Qualität oder Instandhaltung lassen sich starten, bestätigen und abschließen; nach 15 Minuten warnt ein Ruf, nach 30 Minuten wird er kritisch. Die Seite aktualisiert sich alle 30 Sekunden.',
    'help.oee.title' => 'OEE-Verlustanalyse und Live-Cpk — Hilfe',
    'help.oee.text' => 'Diese Seite rechnet aus vorhandenen Daten: OEE nach Maschine und gesamt für Schicht, Tag oder Woche, aufgeschlüsselt nach den Six Big Losses (Störung, Umrüsten, Kurzstillstände, Geschwindigkeitsverlust, Prozessausschuss, Anlaufausschuss) mit Verlust-Pareto. Stillstandsereignisse lassen sich hier erfassen. Der Live-Cpk berechnet die Prozessfähigkeit aus Messungen und Maschinenzykluszeit, mit Fähigkeitsbereichen und Trend; Berechnungsgrundlagen und Grenzen werden auf der Seite ehrlich angegeben.',
];
