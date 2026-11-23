# Installation und Update

Installiert wird mit **einer einzigen Datei**: `easychurch-installer.php`. Sie lädt das neueste Release von GitHub, richtet die Datenbank ein und führt durch die Konfiguration. Auf dem Server sind weder `git`, `composer` noch SSH nötig.

## Voraussetzungen

- Webserver mit **PHP 8.2 oder neuer** (Synology: Web Station mit PHP-Profil 8.2). Erweiterungen: `pdo_mysql`, `mbstring`, `openssl`, `ctype`, `tokenizer`, `json`, `fileinfo`, `dom`, `curl`, `zip`, `iconv`; empfohlen `intl`, `gd`. Der Installer prüft das und zeigt, was fehlt.
- **MariaDB/MySQL** mit einem Administrator-Konto (meist `root`). Der Installer legt damit die Datenbank und einen eigenen Datenbank-Benutzer an.
- Der Web-Benutzer (Synology: `http`) braucht **Schreibrechte** auf den Ordner, in dem easychurch liegen soll.
- Bei einem **privaten** GitHub-Repository ein **Token**: GitHub → Settings → Developer settings → Fine-grained tokens, nur dieses Repository, Berechtigung «Contents: Read-only».

## Installieren

Am einfachsten mit der Datei `index.php` (Bootstrap). Sie lädt den Installer selbst herunter.

1. Auf GitHub (Repository `installer/index.php` oder unter *Releases* die Datei `index.php`) herunterladen.
2. **Nur bei privatem Repository:** die Datei in einem Texteditor öffnen und beim Eintrag `EC_TOKEN` das GitHub-Token einsetzen, **in deiner lokalen Kopie, nie im Repository**. Ohne Eintrag fragt die Seite nach dem Token.
3. Einen leeren Ordner im Webbereich anlegen, zum Beispiel `/volume1/web/easychurch/`, und die Datei dort als `index.php` ablegen.
4. Den Ordner im Browser aufrufen, z. B. `https://nas.beispiel.ch/easychurch/`. Die Seite prüft kurz die Voraussetzungen und lädt auf Knopfdruck den Installer vom neuesten Release. Token und Repository werden an den Installer weitergegeben.
5. **Schlüssel:** Der Installer legt die Datei `easychurch-installer.key.php` im Ordner an. Den Schlüssel darin (File Station → Datei ansehen) auf der Seite eingeben. So kann niemand sonst die Installation übernehmen.
6. Die Schritte nacheinander:
   1. **Datenbank:** Voraussetzungen werden geprüft. Dann Datenbank-Server (`127.0.0.1`, Port `3306`), Administrator-Zugang und die Namen für die neue Datenbank und den Benutzer eingeben. Das Administrator-Passwort wird nur für diesen Schritt verwendet und nicht gespeichert. Auf Wunsch kann auch eine bestehende leere Datenbank verwendet werden.
   2. **Dateien:** Der Installer lädt das Release, prüft die Prüfsumme und legt die Dateien aus.
   3. **Konfiguration:** Name der Gemeinde, Administrator (Benutzername und Passwort) und die Adresse, unter der easychurch erreichbar ist. Der Installer schreibt `.env` und `easychurch.cnf`, baut die Datenbank auf und legt den Administrator an.
   4. **Fertig:** Der Installer prüft die fertige Installation nach und zeigt jeden Punkt einzeln an: `.env` vorhanden und lesbar mit Schlüssel, `easychurch.cnf` vorhanden, Datenbank mit Tabellen und Administrator, die Webseite (`<Adresse>/login`) wird tatsächlich aufgerufen, und `.env`/`easychurch.cnf` sind aus dem Web nicht abrufbar. Bei einem Fehler steht die Fehlerzeile aus `storage/logs/laravel.log` direkt auf der Seite; nach der Korrektur auf «Erneut prüfen» klicken. Mit «Installer löschen» entfernt er sich und die `index.php`.

   Die Konfigurationsdateien werden erst geschrieben, wenn die Datenbank erfolgreich aufgebaut ist. Bricht ein Schritt ab, bleibt nichts Halbfertiges zurück, und der Installer lässt sich wiederholen.
7. Anmelden unter `<Adresse>/login` über die «System-Anmeldung» mit dem Administrator. Danach unter Administration → Anmeldung & SSO die Synology-Anmeldung einrichten.

Statt `index.php` kann auch direkt `easychurch-installer.php` (ebenfalls am Release) in den Ordner gelegt und aufgerufen werden.

**Hinweis zum Token in `index.php`:** Das Token liegt im Klartext in der Datei auf dem Server, bis die Installation fertig ist und sich die Datei löscht. Verwende ein Token nur mit Leserecht auf dieses eine Repository und mit kurzer Laufzeit; nach der Installation steht es noch in `easychurch.cnf` (für die Update-Prüfung).

### Neu installieren mit vorhandener Konfiguration

Liegen im Ordner schon `easychurch.cnf` und `.env` (und gegebenenfalls `.kooldb.cnf`), startet der Installer trotzdem. Diese Dateien werden **nie überschrieben**, der Installer übernimmt ihre Werte:

- **Schritt 1:** Statt Datenbank-Administrator und Zugangsdaten zeigt er die Datenbank aus `easychurch.cnf` und prüft die Verbindung (ohne Root-Passwort). Enthält die Datenbank schon Tabellen, kannst du wählen:
  - **Behalten:** Vorhandene Tabellen und Daten bleiben, es werden nur fehlende Tabellen und Änderungen ergänzt.
  - **Alle Tabellen löschen und neu aufbauen:** Die Datenbank selbst bleibt bestehen, nur ihre Tabellen werden gelöscht. Dafür braucht es kein Root-Recht. Zur Sicherheit muss `LÖSCHEN` eingetippt werden. Alle Daten gehen verloren.
- **Schritt 2:** Repository und Token kommen aus `easychurch.cnf` (`[update]`).
- **Schritt 3:** Name, Administrator und Adresse stehen schon in den Dateien. Gefragt wird nur nach einem Administrator-Passwort, und nur, wenn in `easychurch.cnf` keines steht und noch kein Administrator in der Datenbank existiert (zum Beispiel nach dem Löschen der Tabellen).

Liegt nur eine der beiden Dateien vor, schreibt der Installer die fehlende neu und lässt die vorhandene unverändert.

### Lange Schritte und Zeitlimits

Download, Auslegen der Dateien und Datenbankaufbau laufen nicht in einer einzigen Anfrage, sondern in vielen kurzen von je etwa 15 Sekunden, mit Balken und Konsole. Bricht eine Anfrage ab (zum Beispiel «Gateway Timeout» eines Proxys), wiederholt die Seite sie automatisch und macht an derselben Stelle weiter; beim Download mit einem Teilabruf (HTTP Range). Das gilt auch für den Updater. Nach einem Fehler führt «Erneut versuchen» (oder das Neuladen der Seite) an der Stelle weiter.
### Webserver

- **Apache** (Web Station mit Apache, Laragon): Die mitgelieferte `.htaccess` im Projektordner leitet auf `public/` und sperrt Konfigurationsdateien. Es ist nichts weiter einzustellen, easychurch läuft im Unterverzeichnis (`/easychurch`) oder auf einer eigenen Domain.
- **Nginx:** `.htaccess` wird ignoriert. Dann muss der Dokumentenstamm auf `<Ordner>/public` zeigen, sonst wären `.env` und `easychurch.cnf` abrufbar. Der Installer warnt in Schritt 4, falls das so ist.

### Geplante Aufgaben (nach der Installation)

Systemsteuerung → Aufgabenplaner → Geplante Aufgabe → Benutzerdefiniertes Skript, **jede Minute**, als Web-Benutzer (`http`), **nicht `root`** (sonst gehören neue Dateien in `storage/` `root` und der Webserver kann sie nicht schreiben):

```sh
cd /volume1/web/easychurch && php82 artisan schedule:run >> /dev/null 2>&1
```

Damit laufen das nächtliche Backup (2:30), das Aufräumen des Protokolls und die tägliche Update-Prüfung (4:00). Der Aufruf von PHP heisst je nach Version `php82` oder ähnlich.

## Update

Die Update-Prüfung steht unter Administration → System und erscheint als orange Zahl am Zahnrad, sobald eine neuere Version freigegeben ist (nur mit dem Recht «System»). Sie braucht in `easychurch.cnf` den Abschnitt `[update]` mit `repo` (und bei privatem Repository `token`); der Installer trägt beides ein.

1. Die Datei `easychurch-updater.php` vom Release herunterladen und in den Ordner von easychurch legen (dorthin, wo `artisan` liegt).
2. Im Browser aufrufen, z. B. `https://nas.beispiel.ch/easychurch/easychurch-updater.php`, und den Schlüssel aus `easychurch-updater.key.php` eingeben.
3. «Aktualisieren» klicken. Der Updater
   - schaltet den Wartungsmodus ein,
   - erstellt ein Datenbank-Backup (`pre-update-…`),
   - lädt das Release, prüft die Prüfsumme und tauscht die Dateien aus (die alte Version bleibt in `storage/app/update-backup/`, die letzten zwei werden behalten),
   - aktualisiert die Datenbank (`migrate`), leert die Zwischenspeicher und schaltet den Wartungsmodus aus,
   - löscht sich am Ende selbst.

Nicht angetastet werden `.env`, `easychurch.cnf`, `.kooldb.cnf`, `storage/` und `public/uploads/`. Schlägt das Austauschen der Dateien fehl, stellt der Updater die alte Version selbst wieder her.

**Zurück zur alten Version** (wenn nach dem Austausch etwas nicht stimmt): Ordner aus `storage/app/update-backup/<version>-<zeit>/` zurück in den Projektordner verschieben und das Backup `pre-update-…` aus `storage/app/backups/` einspielen. Migrationen laufen nur vorwärts, ein Zurückdrehen der Datenbank ist nur über das Backup möglich.

## Neues Release veröffentlichen (Entwickler)

1. `VERSION` auf die neue Nummer setzen (z. B. `0.4.0`), committen.
2. `git tag v0.4.0 && git push --follow-tags`
3. Die GitHub-Action `Release` prüft, dass Tag und `VERSION` übereinstimmen, führt die Tests aus, baut `easychurch-0.4.0.zip` samt Prüfsumme und veröffentlicht das Release zusammen mit `easychurch-installer.php` und `easychurch-updater.php` (aus `installer/`). Alle Installationen erkennen die neue Version innerhalb eines Tages (oder sofort mit «Jetzt prüfen»).
