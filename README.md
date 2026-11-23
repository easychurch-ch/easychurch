# easychurch

Gemeindeverwaltung als Ablösung von kOOL – Laravel 12, PHP ab 8.2, MySQL/MariaDB.
Konzept und Entscheide stammen aus dem Vorgänger myChurchPortal (Next.js, Repo `zimmerlis/myChurchPortal`, bleibt als Referenz).

## Konfiguration
- `easychurch.cnf` – eigene Datenbank `[database]`, Name der Instanz `[site]`, Deployment `[deploy]` (Vorlage `easychurch.cnf.example`)
- `.kooldb.cnf` – kOOL-Datenbank, nur lesen (Vorlage `.kooldb.cnf.example`)
- Beide liegen im Projektordner, nie im Repository, nie in `public/`. Umgebungsvariablen (`DB_*`, `KOOL_DB_*`, `EASYCHURCH_*`) haben Vorrang.

## Befehle
- `php artisan migrate` – Datenbank anlegen/aktualisieren
- `php artisan kool:migrate [--dry-run] [--reset]` – Personen und Haushalte direkt aus kOOL übernehmen (wiederholbar; `--reset` leert vorher die Fachdaten)
- `php artisan test` – Tests

## Installation, Update, Release
- Installation mit `index.php` (Bootstrap, lädt den Installer) oder `easychurch-installer.php`, Update mit `easychurch-updater.php`, Release-Ablauf: `docs/installation.md` (Quellen in `installer/`)
- Version steht in `VERSION`; ein Tag `vX.Y.Z` löst die GitHub-Action «Release» aus (Zip mit `vendor/`)
- Update-Prüfung: `[update] repo` in `easychurch.cnf`, `php artisan easychurch:update-check`, Anzeige unter Administration → System

## Aufruf lokal (Laragon)
- http://localhost/easychurch (die `.htaccess` im Projektordner leitet nach `public/`) oder http://easychurch.test

## Regeln
- Jede Tabelle hat eine Klasse in `config/tables.php` (`config` / `identity` / `system` / `data`); nur `data` wird beim Zurücksetzen geleert.
- Technisches englisch (Tabellen, Spalten, gespeicherte Werte), Texte für Menschen deutsch.
- Der alte Craft-Prototyp liegt in `legacy/` (nicht im Repository), ebenso der Dump seiner Datenbank.
