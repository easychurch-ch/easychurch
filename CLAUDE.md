# easychurch – Leitplanken

## Listen-Standard (verbindlich für jede Ansicht/Liste)
Jede Liste wird wie Personen (Referenz: myChurchPortal `/people`) gebaut – nie eine eigene Tabelle mit Handsortierung:

1. `ListDefinition` in `app/Modules/<Modul>/<Modul>Lists.php` (Spalten als SQL, ID nie umbenennen, Spalten mit `permission:` für sensible Daten).
2. Seite mit `<x-list-view :list :result :action />` – das liefert automatisch: Suche, **Filter-Symbol** (blendet die Filterzeile ein/aus), **rotes X «Alle Filter entfernen»** rechts am Filter-Knopf, sobald ein Filter aktiv ist (Suche, Sortierung und Spalten bleiben), **Spalten ein-/ausblenden**, Sortierung, Seiten, **Ansichten** (privat speichern, «für alle» vorschlagen → Bewilligung durch Systemadministration, Namenskonzept «Gegenstand – Zweck»; gespeichert werden Spalten, Filter, Sortierung, Suche, Export-Spalten) und **Export** (Excel/CSV, «Alle angezeigten Spalten» oder «Export-Spalten anpassen», protokolliert).
3. `exportRoute` an der Definition setzen; die Route ruft `ListQuery::export($format, $dateiname)`.
4. Liste in `config/lists.php` anmelden (Recht zum Ansehen; `[]` = jede angemeldete Person) – ein Test (`ViewsTest::test_every_list_is_registered`) prüft die Vollständigkeit.
5. Bei Modul-Listen: Route + Eintrag in `ListPageController` (Termine, Reservationen, Dienstplan als Beispiel).

Spalten-Beschriftungen stehen in `lang/de/*.php` (UI deutsch, Technisches englisch).

## Ampel für offene Aufgaben
Alles, was jemand erledigen muss (Abweichungen, offene Anfragen, Freigaben …), wird zentral in `App\Support\Todos::tasks()` angemeldet (Routenname, Recht, Stufe orange/rot, Text, Zähler). Die Anzeige ist automatisch: Zahl im Menüpunkt, Summe am Zahnrad (ausserhalb der Administration) und `<x-todo-banner route="…" />` oben auf der Seite; Detailkarten mit Klasse `todo-card todo-orange`. Nie eigene Zähler im Menü bauen.

## Hilfe für Anwender
Jede neue Seite bekommt ein Hilfethema in `lang/de/help.php` (Route unter `routes`, Fragen aus Sicht der Anwender, «du»). Das blaue (i) beim Titel erscheint dann automatisch; für einzelne Abschnitte `<x-help topic="…" />`. Ändert sich ein Ablauf, die Antwort mitändern. `HelpTest` prüft Routen und Rechte der Themen.

## Zusammenarbeit mit René
- Antworten in einfachem, klarem Deutsch. «Mitarbeiter», nicht «Mitarbeitende».
- «Migration» heisst nur das Einlesen der kOOL-Datenbank (Administration → System → Danger Zone → Migration). Datenbank-Migrationen von Laravel ihm gegenüber «Datenbank-Anpassung beim Update» nennen.
- Seiten über die volle Bildschirmbreite, keine zentrierte Spalte mit `max-w-*`; Raster mit `auto-fill`/`minmax`. Ausnahme höchstens schmale Formulare oder Fliesstext, dann nachfragen.
- Nach jeder fertigen Änderung die betroffene Seite zeigen (lokal: http://localhost/easychurch) und fragen, wie es weitergeht. Nicht ungefragt weiterbauen.
- Bewusst Zurückgestelltes in `docs/todo-phase2.md` eintragen, Erledigtes abhaken. Entscheide stehen in `docs/entscheide.md`.

## Sicherheit
- Nie Passwörter eingeben, anzeigen oder ins Protokoll bzw. in Logs schreiben. Keine echten Passwörter zum Testen.
- Testdaten und der kOOL-Dump (echte Personendaten) kommen nie ins Repository.
- Datenbank-Anpassungen nur vorwärts: bestehende Dateien nie ändern. Jede Tabelle in `config/tables.php` einstufen.

## Tests und Release
- Tests laufen gegen die lokale Datenbank: immer `DatabaseTransactions`, nie `RefreshDatabase`.
- Committen und pushen nur auf Wunsch. Release nur nach ausdrücklichem «Ja, x.y.z»: alle Tests grün und `php installer/build.php --check`, Feature committen, `VERSION` setzen, Commit «Release x.y.z: …», `main` pushen (bzw. per PR mergen) – der Release-Workflow setzt den Tag `vx.y.z` selbst und baut das Release.

## Verwandtes Projekt: Kontaktkarten
Plugin zum Drucken und Einlösen der Kontaktkarten (eigenes Repository `easychurch-ch/easychurch-contactcards`, Plugin-ID `contactcards`, läuft auch eigenständig). Den früheren internen Projektnamen nie öffentlich verwenden. Daten lokal in `C:\laragon\contactcards-data`, Unterlagen in `C:\Users\rene\Projekte\kommunikation`. Logos und Hertine-Schriftzug der Gemeinde sind nicht im Repository (Datenordner `brand/`). Offen: Lizenz für die Schrift Hertine, öffentliche Adresse (steht fest in den gedruckten QR-Codes), echte Fotos, geprüfte Bibelverse und Übersetzungen.
