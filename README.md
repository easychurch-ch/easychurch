# easychurch

Gemeindeverwaltung als Ablösung von kOOL – Laravel 12, PHP ab 8.2, MySQL/MariaDB.
Konzept und Entscheide stammen aus dem Vorgänger myChurchPortal (Next.js, Repo `zimmerlis/myChurchPortal`, bleibt als Referenz).

## Konfiguration
- `.env` – alle Einstellungen der Instanz: Datenbank (`DB_*`), Administrator, Update-Quelle (`EASYCHURCH_*`), Mail (Vorlage `.env.example`). Ältere Installationen hatten zusätzlich `easychurch.cnf`; sie wird weiter gelesen.
- `.kooldb.cnf` – kOOL-Datenbank, nur lesen (Vorlage `.kooldb.cnf.example`)
- Diese Dateien liegen im Projektordner, nie im Repository, nie in `public/`. Umgebungsvariablen (`DB_*`, `KOOL_DB_*`, `EASYCHURCH_*`) haben Vorrang.

## Befehle
- `php artisan migrate` – Datenbank anlegen/aktualisieren
- `php artisan kool:migrate [--dry-run] [--reset]` – Personen und Haushalte direkt aus kOOL übernehmen (wiederholbar; `--reset` leert vorher die Fachdaten)
- `php artisan test` – Tests

## Installation, Update, Release
- Installation mit `index.php` (Bootstrap, lädt den Installer) oder `easychurch-installer.php`, Update mit `easychurch-updater.php`, Release-Ablauf: `docs/installation.md` (Quellen in `installer/`)
- Version steht in `VERSION`; ein Tag `vX.Y.Z` löst die GitHub-Action «Release» aus (Zip mit `vendor/`)
- Update-Prüfung: `EASYCHURCH_UPDATE_REPO` in der `.env`, `php artisan easychurch:update-check`, Anzeige unter Administration → System

## Sicherheit
- Nach der Installation: Administration → System → **Sicherheitsprüfung**. easychurch prüft dort Server, PHP, Datenbank, Webseite und Synology selbst und führt durch die Punkte zum Bestätigen. Dort steht auch, welche PHP-Funktionen gebraucht werden und welche man sperren kann.
- Lücke gefunden? Bitte direkt an info@easychurch.ch melden, nicht öffentlich.

## Aufruf lokal (Laragon)
- http://localhost/easychurch (die `.htaccess` im Projektordner leitet nach `public/`) oder http://easychurch.test

## Regeln
- Jede Tabelle hat eine Klasse in `config/tables.php` (`config` / `identity` / `system` / `data`); nur `data` wird beim Zurücksetzen geleert.
- Technisches englisch (Tabellen, Spalten, gespeicherte Werte), Texte für Menschen deutsch.
- Fachliche Entscheide (Stufen, Zugang, Datenschutz, Betrieb): `docs/entscheide.md`; offene Punkte: `docs/todo-phase2.md`.
- Der alte Craft-Prototyp liegt in `legacy/` (nicht im Repository), ebenso der Dump seiner Datenbank.

## Lizenz
easychurch steht unter der [PolyForm Noncommercial License 1.0.0](LICENSE). Erlaubt ist jede nicht-kommerzielle Nutzung, ausdrücklich auch durch Kirchen, Vereine und andere gemeinnützige Organisationen. Kommerzielle Nutzung (z. B. als bezahlter Dienst für Dritte) braucht eine eigene Lizenz – Anfrage an info@easychurch.ch.
