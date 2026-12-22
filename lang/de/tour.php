<?php

/*
 * Tutorial durch das Portal beim ersten Login (App\Support\Tour).
 *   steps    – Schlüssel => [Titel, Text]; bei Menüpunkten kommt der Titel aus dem Menü
 *   children – kurze Erklärung je Unterpunkt des Menüs (Schlüssel aus Navigation); ohne Text wird der Unterpunkt im Tutorial nicht erwähnt
 * Schreibweise wie in der Hilfe: «du», einfaches Deutsch, reiner Text ohne HTML.
 */

return [
    'start' => 'Tutorial nochmals ausführen',
    'go' => 'Los geht’s',
    'next' => 'Weiter',
    'back' => 'Zurück',
    'skip' => 'Überspringen',
    'done' => 'Fertig',
    'progress' => 'Schritt :n von :total',

    'steps' => [
        'welcome' => ['Willkommen, :name!', 'Schön, dass du da bist. Dieses kurze Tutorial zeigt dir, wo du was findest. Du kannst es jederzeit überspringen und später nochmals ansehen.'],
        'tiles' => ['Die Kacheln', 'Das Portal ist deine Startseite. Jede Kachel öffnet einen Bereich. Die kleinen Knöpfe darin führen direkt zu einer bestimmten Seite.'],
        'menu' => ['Das Hauptmenü', 'Links findest du dieselben Bereiche als Menü, und zwar auf jeder Seite. Öffnest du einen Bereich, erscheinen darunter seine Unterpunkte.'],
        'menuMobile' => ['Die Leiste unten', 'Hier wechselst du auf jeder Seite schnell zwischen den wichtigsten Bereichen. Steht ganz rechts «Mehr», findest du dort alle übrigen Menüpunkte. Zurück zum Portal kommst du mit einem Tipp auf den Namen oben links.'],

        'overview' => ['', 'Was läuft in den nächsten zwei Wochen? Hier siehst du Termine, reservierte Räume und News auf einen Blick.'],
        'people' => ['', 'Hier findest du die Personen der Gemeinde mit Adressen und Haushalten. Du kannst suchen, filtern und eigene Ansichten speichern.'],
        'peopleLimited' => ['', 'Hier suchst du Personen der Gemeinde und nimmst Kontakt mit ihnen auf.'],
        'groups' => ['', 'Hier siehst du alle Gruppen mit ihren Leitern und Mitgliedern.'],
        'groupsLimited' => ['', 'Hier siehst du die Gruppen, die du leitest, mit ihren Mitgliedern.'],
        'events' => ['', 'Alle Anlässe der Gemeinde. Ein Klick auf einen Termin zeigt dir Zeit, Ort und Beschreibung.'],
        'reservations' => ['', 'Hier siehst du, welche Räume und welches Material wann belegt sind.'],
        'rota' => ['', 'Hier siehst du, wer wann welchen Dienst hat.'],
        'chat' => ['', 'Schreib mit anderen in Kanälen, bring Ideen ein oder stell eine Frage im Kanal «Support».'],

        'sections' => ['Weitere Bereiche', 'Diese Kacheln enthalten zusätzliche Seiten und Apps deiner Gemeinde.'],
        'news' => ['News', 'Farbige Kacheln mit «News» sind Mitteilungen der Gemeinde. Ein Klick zeigt die ganze Meldung.'],
        'mode' => ['Hell oder dunkel', 'Hier wechselst du zwischen hellem und dunklem Design.'],
        'bell' => ['Private Nachrichten', 'Die Glocke führt zu deinen privaten Unterhaltungen. Eine rote Zahl heisst: Es gibt Neues für dich.'],
        'help' => ['Hilfe', 'Das Fragezeichen öffnet die Hilfe mit Antworten auf häufige Fragen. Auf den einzelnen Seiten findest du beim Titel zudem ein blaues (i) mit der passenden Erklärung.'],
        'user' => ['Dein Konto', 'Unter deinem Namen findest du «Mein Profil» mit deinen Angaben und Einstellungen. Hier meldest du dich auch ab.'],
        'admin' => ['Administration', 'Das Zahnrad öffnet die Verwaltung. Eine farbige Zahl zeigt, wie viele Aufgaben dort offen sind.'],
        'end' => ['Das war’s schon!', 'Du kannst loslegen. Du kannst das Tutorial jederzeit wiederholen: Fragezeichen oben rechts, dann «Tutorial nochmals ausführen».'],
        'endVisitor' => ['Das war’s schon!', 'Sobald das Sekretariat dein Konto mit deiner Person verknüpft hat, siehst du mehr Bereiche. Dann zeigen wir dir das Tutorial nochmals. Wiederholen kannst du es jederzeit: Fragezeichen oben rechts, dann «Tutorial nochmals ausführen».'],
    ],

    'children' => [
        'people' => [
            'changes' => 'gemeldete neue Adressen und Kontaktdaten prüfen',
            'contacts' => 'Anfragen nach Kontaktangaben bearbeiten',
            'trash' => 'gelöschte Personen wiederherstellen',
        ],
        'groups' => [
            'mine' => 'die Gruppen, die du leitest',
            'teams' => 'alle Teams für die Dienste',
            'small' => 'alle Kleingruppen',
            'requests' => 'neue Mitglieder bestätigen',
            'changes' => 'Änderungen an Rollen und Teams prüfen',
        ],
        'events' => [
            'list' => 'alle Termine zum Suchen und Filtern',
            'month' => 'der Monat auf einen Blick',
            'polls' => 'gemeinsam ein Datum finden',
            'absences' => 'eintragen, wann du weg bist',
        ],
        'reservations' => [
            'month' => 'die Belegung im Monat',
            'plan' => 'alle Räume nebeneinander',
            'rooms' => 'alle Räume im Haus, mit Plan und Raumordnung',
            'list' => 'alle Reservationen zum Suchen und Filtern',
            'new' => 'einen Raum oder Material buchen',
        ],
        'rota' => [
            'public' => 'wer wann im Einsatz ist',
            'edit' => 'Personen für Dienste einteilen',
            'overview' => 'offene Dienste erkennen',
            'mine' => 'deine nächsten Einsätze',
            'consensus' => 'angeben, wann du kannst',
        ],
    ],
];
