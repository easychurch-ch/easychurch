<?php

/*
 * Rechte-Schlüssel (`<modul>.<objekt>.<aktion>`), wie in myChurchPortal. Module ergänzen ihre Schlüssel hier.
 * sensitive = nur Admins dürfen das Recht in Rollen vergeben.
 */

return [
    // Kern
    'admin.users' => ['module' => 'core', 'label' => 'Benutzer verwalten und freischalten', 'sensitive' => true],
    'admin.roles' => ['module' => 'core', 'label' => 'Rollen und Rechte verwalten', 'sensitive' => true],
    'admin.settings' => ['module' => 'core', 'label' => 'Einstellungen ändern', 'sensitive' => true],
    'admin.audit' => ['module' => 'core', 'label' => 'Protokoll einsehen (nur lesen)', 'sensitive' => true],
    'admin.system' => ['module' => 'core', 'label' => 'System: Wartung, Updates, Backups, Jobs, Protokoll-Aufbewahrung', 'sensitive' => true],
    'admin.auth' => ['module' => 'core', 'label' => 'Anmeldung und SSO einrichten', 'sensitive' => true],
    'admin.design' => ['module' => 'core', 'label' => 'Design und Farbschema ändern'],
    'admin.views' => ['module' => 'core', 'label' => 'Vorgeschlagene Listen-Ansichten für alle bewilligen, zurückziehen und löschen (Systemadministration)'],
    'admin.import' => ['module' => 'core', 'label' => 'Import und Migration ausführen (zusätzlich das Import-Recht des Moduls)', 'sensitive' => true],
    'admin.fields' => ['module' => 'core', 'label' => 'Zusatzfelder verwalten', 'sensitive' => true],
    'admin.plugins' => ['module' => 'core', 'label' => 'Plugins installieren, konfigurieren, aktualisieren und entfernen, Datenzugriff (Scopes) freigeben', 'sensitive' => true],

    // Personen
    'people.search' => ['module' => 'people', 'label' => 'Personen suchen (stark eingeschränkt: nur Name, ab zwei Buchstaben)'],
    'people.directory.address' => ['module' => 'people', 'label' => 'Personensuche: Adresse anzeigen'],
    'people.directory.phone' => ['module' => 'people', 'label' => 'Personensuche: Telefon (Festnetz, privat) anzeigen'],
    'people.contact.request' => ['module' => 'people', 'label' => 'E-Mail und Handy einer Person anfragen (die Person gibt sie selbst frei)'],
    'people.contact.approve' => ['module' => 'people', 'label' => 'Kontaktanfragen für Personen ohne Konto beantworten (Sekretariat)'],
    'people.read' => ['module' => 'people', 'label' => 'Personen, Haushalte und Kontakte ansehen'],
    'people.write' => ['module' => 'people', 'label' => 'Personen erfassen, bearbeiten und löschen'],
    'people.groups' => ['module' => 'people', 'label' => 'Gruppen anlegen, bearbeiten und Mitglieder verwalten'],
    'people.changes.approve' => ['module' => 'people', 'label' => 'Änderungen von Personen an ihren eigenen Daten bestätigen'],
    'people.groups.roles' => ['module' => 'people', 'label' => 'Gruppen: «Ist eine Rolle», «Ist ein Team» und Basisrolle festlegen, Änderungswünsche freigeben (Systemadministration)', 'sensitive' => true],
    'people.groups.approve' => ['module' => 'people', 'label' => 'Aufnahmen in Gruppen bestätigen (Vorschläge der Leitung)'],
    'people.restore' => ['module' => 'people', 'label' => 'Papierkorb: gelöschte Personen ansehen und wiederherstellen'],
    'people.import' => ['module' => 'people', 'label' => 'Personendaten importieren (Haushalte, Personen, Kontakte, Adressen, Beziehungen)', 'sensitive' => true],
    'people.export' => ['module' => 'people', 'label' => 'Personenlisten exportieren (CSV/Excel)'],
    'people.fields.sensitive' => ['module' => 'people', 'label' => 'Sensible Felder sehen und bearbeiten (Geburtsdatum, Bemerkungen, als sensibel markierte Kontakte)', 'sensitive' => true],

    // Termine
    'events.write' => ['module' => 'events', 'label' => 'Termine erfassen, bearbeiten und löschen (auch unpublizierte sehen)'],
    'events.groups' => ['module' => 'events', 'label' => 'Termingruppen verwalten'],
    'chat.use' => ['module' => 'chat', 'label' => 'Austausch nutzen: Kanäle lesen und schreiben'],
    'chat.manage' => ['module' => 'chat', 'label' => 'Austausch: Kanäle einrichten und fremde Beiträge löschen', 'sensitive' => true],

    // Reservationen
    'reservations.manage' => ['module' => 'reservations', 'label' => 'Reservationen bestätigen, ablehnen und direkt eintragen, Kontaktangaben sehen'],
    'reservations.behalf' => ['module' => 'reservations', 'label' => 'Reservationen für andere Personen buchen («Gebucht von» ändern)'],
    'reservations.resources' => ['module' => 'reservations', 'label' => 'Infrastruktur verwalten: Räume, Material, Schlüssel und Schliessgruppen (wer welche Türen öffnet) erfassen, ändern und entfernen (schliesst Ausgeben und Zurücknehmen von Schlüsseln ein)'],

    // Schlüsselverwaltung
    'keys.view' => ['module' => 'keys', 'label' => 'Schlüssel ansehen: wer welchen Schlüssel hat', 'sensitive' => true],
    'keys.assign' => ['module' => 'keys', 'label' => 'Schlüssel ausgeben und zurücknehmen', 'sensitive' => true],

    // Dienstplan
    'rota.write' => ['module' => 'rota', 'label' => 'Dienstplan einteilen und Dienste verwalten'],
    'rota.names' => ['module' => 'rota', 'label' => 'Namen in der Dienstplan-Liste und im Export sehen'],

    // Portal
    'portal.pages.manage' => ['module' => 'portal', 'label' => 'Infoseiten (News auf der Übersicht) bearbeiten'],
];
