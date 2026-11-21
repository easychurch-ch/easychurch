# easychurch – Leitplanken

## Listen-Standard (verbindlich für jede Ansicht/Liste)
Jede Liste wird wie Personen (Referenz: myChurchPortal `/people`) gebaut – nie eine eigene Tabelle mit Handsortierung:

1. `ListDefinition` in `app/Modules/<Modul>/<Modul>Lists.php` (Spalten als SQL, ID nie umbenennen, Spalten mit `permission:` für sensible Daten).
2. Seite mit `<x-list-view :list :result :action />` – das liefert automatisch: Suche, **Filter-Symbol** (blendet die Filterzeile ein/aus), **Spalten ein-/ausblenden**, Sortierung, Seiten, **Ansichten** (privat speichern, «für alle» vorschlagen → Bewilligung durch Systemadministration, Namenskonzept «Gegenstand – Zweck»; gespeichert werden Spalten, Filter, Sortierung, Suche, Export-Spalten) und **Export** (Excel/CSV, «Alle angezeigten Spalten» oder «Export-Spalten anpassen», protokolliert).
3. `exportRoute` an der Definition setzen; die Route ruft `ListQuery::export($format, $dateiname)`.
4. Liste in `config/lists.php` anmelden (Recht zum Ansehen; `[]` = jede angemeldete Person) – ein Test (`ViewsTest::test_every_list_is_registered`) prüft die Vollständigkeit.
5. Bei Modul-Listen: Route + Eintrag in `ListPageController` (Termine, Reservationen, Dienstplan als Beispiel).

Spalten-Beschriftungen stehen in `lang/de/*.php` (UI deutsch, Technisches englisch).

## Ampel für offene Aufgaben
Alles, was jemand erledigen muss (Abweichungen, offene Anfragen, Freigaben …), wird zentral in `App\Support\Todos::tasks()` angemeldet (Routenname, Recht, Stufe orange/rot, Text, Zähler). Die Anzeige ist automatisch: Zahl im Menüpunkt, Summe am Zahnrad (ausserhalb der Administration) und `<x-todo-banner route="…" />` oben auf der Seite; Detailkarten mit Klasse `todo-card todo-orange`. Nie eigene Zähler im Menü bauen.
