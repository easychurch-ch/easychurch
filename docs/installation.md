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
   3. **Konfiguration:** Name der Gemeinde, Administrator (Benutzername und Passwort) und die Adresse, unter der easychurch erreichbar ist. Der Installer baut die Datenbank auf, legt den Administrator an, speichert den Namen der Gemeinde in den Einstellungen und schreibt zuletzt die `.env` (die einzige Konfigurationsdatei).
   4. **Fertig:** Der Installer prüft die fertige Installation nach und zeigt jeden Punkt einzeln an: `.env` vorhanden und lesbar mit Schlüssel, Datenbank-Zugang eingetragen, Datenbank mit Tabellen und Administrator, die Webseite (`<Adresse>/login`) wird tatsächlich aufgerufen, und die `.env` ist aus dem Web nicht abrufbar. Bei einem Fehler steht die Fehlerzeile aus `storage/logs/laravel.log` direkt auf der Seite; nach der Korrektur auf «Erneut prüfen» klicken. Mit «Installer löschen» entfernt er sich und die `index.php`.

   Die `.env` wird erst geschrieben, wenn die Datenbank erfolgreich aufgebaut ist. Bricht ein Schritt ab, bleibt nichts Halbfertiges zurück, und der Installer lässt sich wiederholen.
7. Anmelden unter `<Adresse>/login` über die «System-Anmeldung» mit dem Administrator. Danach unter Administration → System → Danger Zone → Anmeldung & SSO die Synology-Anmeldung einrichten.

Statt `index.php` kann auch direkt `easychurch-installer.php` (ebenfalls am Release) in den Ordner gelegt und aufgerufen werden.

**Hinweis zum Token in `index.php`:** Das Token liegt im Klartext in der Datei auf dem Server, bis die Installation fertig ist und sich die Datei löscht. Verwende ein Token nur mit Leserecht auf dieses eine Repository und mit kurzer Laufzeit; nach der Installation steht es noch in der `.env` (`EASYCHURCH_UPDATE_TOKEN`, für die Update-Prüfung).

### Neu installieren mit vorhandener Konfiguration

Liegt im Ordner schon eine eingerichtete `.env` (mit Anwendungsschlüssel oder Datenbank-Passwort; bei älteren Installationen auch `easychurch.cnf`, dazu gegebenenfalls `.kooldb.cnf`), startet der Installer trotzdem. Diese Dateien werden **nie überschrieben**, der Installer übernimmt ihre Werte:

- **Schritt 1:** Statt Datenbank-Administrator und Zugangsdaten zeigt er die Datenbank aus der `.env` (`DB_*`) und prüft die Verbindung (ohne Root-Passwort). Enthält die Datenbank schon Tabellen, kannst du wählen:
  - **Behalten:** Vorhandene Tabellen und Daten bleiben, es werden nur fehlende Tabellen und Änderungen ergänzt.
  - **Alle Tabellen löschen und neu aufbauen:** Die Datenbank selbst bleibt bestehen, nur ihre Tabellen werden gelöscht. Dafür braucht es kein Root-Recht. Zur Sicherheit muss `LÖSCHEN` eingetippt werden. Alle Daten gehen verloren.
- **Schritt 2:** Repository und Token kommen aus der `.env` (`EASYCHURCH_UPDATE_REPO`, `EASYCHURCH_UPDATE_TOKEN`).
- **Schritt 3:** Name, Administrator und Adresse stehen schon in den Dateien. Gefragt wird nur nach einem Administrator-Passwort, und nur, wenn in der `.env` keines steht (`EASYCHURCH_ADMIN_PASSWORD`) und noch kein Administrator in der Datenbank existiert (zum Beispiel nach dem Löschen der Tabellen).

Eine `.env` ohne Schlüssel und ohne Datenbank-Passwort (zum Beispiel eine Kopie von `.env.example`) gilt als nicht eingerichtet: Der Installer füllt sie aus und lässt alle anderen Zeilen unverändert. Fehlt in einer eingerichteten `.env` nur der Schlüssel `APP_KEY`, ergänzt er ihn und meldet das in der Konsole.

### Lange Schritte und Zeitlimits

Download, Auslegen der Dateien und Datenbankaufbau laufen nicht in einer einzigen Anfrage, sondern in vielen kurzen von je etwa 15 Sekunden, mit Balken und Konsole. Bricht eine Anfrage ab (zum Beispiel «Gateway Timeout» eines Proxys), wiederholt die Seite sie automatisch und macht an derselben Stelle weiter; beim Download mit einem Teilabruf (HTTP Range). Das gilt auch für den Updater. Nach einem Fehler führt «Erneut versuchen» (oder das Neuladen der Seite) an der Stelle weiter.
### Konfiguration: eine Datei, die `.env`

Alle Einstellungen der Instanz stehen in der `.env` im Projektordner (nie im Web abrufbar, nie im Repository):

| Eintrag | Bedeutung |
|---|---|
| `APP_URL`, `APP_KEY`, `APP_ENV`, `APP_DEBUG` | Adresse, Anwendungsschlüssel (nie ändern: Sitzungen und gespeicherte Geheimnisse hängen daran), Betriebsart |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | eigene Datenbank |
| `EASYCHURCH_ADMIN_USER`, `EASYCHURCH_ADMIN_PASSWORD` | eingebauter Administrator (Passwort-Reset siehe unten) |
| `TRUSTED_PROXIES` | IP-Adresse des Reverse Proxys, wenn er auf einem anderen Gerät läuft als easychurch (mehrere mit Komma). Standard: derselbe Server. Ohne richtigen Eintrag sieht easychurch bei allen Besuchern die Adresse des Proxys |
| `EASYCHURCH_HSTS` | Browser rufen den Servernamen nur noch über https auf (Sekunden, z. B. `15552000`). Gilt für alle Ports des Namens, auch für DSM; Standard: aus |
| `EASYCHURCH_UPDATE_REPO`, `EASYCHURCH_UPDATE_TOKEN` | Quelle der Update-Prüfung |
| `EASYCHURCH_SITE_NAME` | optional: Standardname; der Name der Gemeinde steht sonst unter Administration → Einstellungen |
| `EASYCHURCH_RESET_ON_DEPLOY` | nur Testumgebung |
| `MAIL_*` | E-Mail-Versand (SMTP) |
| `EASYCHURCH_MAIL_DIR` | E-Mail-Testmodus: Ordner für die `.eml`-Dateien (Standard `/temp/easychurch/mail`) |

Werte mit Leerzeichen, `#` oder `$` gehören in einfache Anführungszeichen (`EASYCHURCH_ADMIN_PASSWORD='Mein Passwort #1'`).

**Administrator-Passwort zurücksetzen** (zum Beispiel auf einer Synology ohne SSH): In der `.env` bei `EASYCHURCH_ADMIN_PASSWORD=` ein neues Passwort eintragen (mind. 12 Zeichen). Beim nächsten Login des Administrators wird es übernommen (gehasht in der Datenbank gespeichert) und der Eintrag in der `.env` geleert. Ein zweiter Faktor dieses Kontos wird dabei ausgeschaltet; richte ihn danach im Profil neu ein.

**Ältere Installationen** (bis 0.3.3) hatten zusätzlich `easychurch.cnf`. Diese Datei wird weiter gelesen. Der Updater übernimmt ihre Werte beim nächsten Update in die `.env` und legt sie als `easychurch-alt.cnf` beiseite (kann gelöscht werden). Die kOOL-Datenbank für die Migration steht weiterhin getrennt in `.kooldb.cnf`.
### Webserver

- **Reverse Proxy mit https:** In der `.env` muss `APP_URL` mit `https://` beginnen und den Namen enthalten, den die Besucher aufrufen. Dann beginnen alle Links mit https, und die Anmeldung wird nur verschlüsselt übertragen.
- **Apache** (Web Station mit Apache, Laragon): Die mitgelieferte `.htaccess` im Projektordner leitet auf `public/` und sperrt Konfigurationsdateien. Es ist nichts weiter einzustellen, easychurch läuft im Unterverzeichnis (`/easychurch`) oder auf einer eigenen Domain.
- **Nginx:** `.htaccess` wird ignoriert. Dann muss der Dokumentenstamm auf `<Ordner>/public` zeigen, sonst wäre die `.env` abrufbar. Der Installer warnt in Schritt 4, falls das so ist.

### Anderer Ordner oder direkt auf der Hauptadresse

Der Ordner darf heissen, wie er will. easychurch leitet alle Pfade und Links davon ab und läuft auch ohne Ordner in der Adresse. Zwei Wege zur Hauptadresse, beide ohne Weiterleitung (die Adresse im Browser bleibt `https://portal.beispiel.ch/`):

1. **Eigener Servername:** Virtueller Host bzw. Webportal (Synology: Web Station, mit Apache), Dokumentenstamm ist der Projektordner. Nicht `public/`: Sonst sind Plugins und Updater nicht erreichbar.
2. **Gleicher Servername wie bisher:** Diese Datei als `.htaccess` in den Web-Ordner legen, **über** dem Projektordner (`easychurch` durch den Namen des Ordners ersetzen; gibt es dort schon eine `.htaccess`, zusammenführen). Die alte Adresse mit Ordner geht weiter, ebenso alles andere, was im Web-Ordner liegt:

```apache
RewriteEngine On
RewriteRule ^$ easychurch/ [L]
RewriteCond %{DOCUMENT_ROOT}/$1 !-d
RewriteCond %{DOCUMENT_ROOT}/$1 !-f
RewriteRule ^([^/]+)(/.*)?$ easychurch/$1$2 [L]
```

Danach anpassen, bei einem umbenannten Ordner genauso:

- `.env`: `APP_URL` auf die neue Adresse (ohne Schrägstrich am Ende). Davon hängen die Links in E-Mails aus geplanten Aufgaben ab.
- Anmeldung & SSO: Beim SSO-Anbieter die neue Rücksprungadresse eintragen (sie steht auf der Seite).
- Geplante Aufgabe: neuer Pfad bzw. neue Adresse eintragen (beides steht unter Administration → System → Geplante Aufgaben).
- Fällt die alte Adresse weg, gelten alte Links in E-Mails, abonnierte Kalender und gedruckte QR-Codes nicht mehr. Dann die alte Adresse im Webserver auf die neue umleiten.
- Plugins übernehmen die neue Adresse beim nächsten Öffnen selbst.

### Sicherheitsprüfung (nach der Installation)

Administration → System → **Sicherheitsprüfung** (Recht «System»):

1. Wählen, wo easychurch läuft (Synology, Provider, eigener Server).
2. «Jetzt prüfen»: PHP, easychurch, Datenbank, Webseite und, mit einem DSM-Konto unter Anmeldung & SSO, die Synology. easychurch liest nur und ändert nichts.
3. «Von aussen prüfen»: welche Ports aus dem Internet offen sind. Dafür erfahren die Dienste portchecker.io und Shodan die Adresse des Servers, darum läuft das nur auf Knopfdruck.
4. Die übrigen Punkte von Hand bestätigen. Manche werden nach einiger Zeit wieder fällig.

**PHP-Funktionen sperren:** Die Seite zeigt eine Zeile für `disable_functions` zum Kopieren. Sie gehört ins PHP-Profil des Webservers.

### Geplante Aufgaben (nach der Installation)

easychurch startet nicht von selbst, der Server muss es **jede Minute** anstossen. Was läuft und ob der Anstoss kommt, zeigt Administration → System → **Geplante Aufgaben**. Bleibt er über eine Stunde aus, erscheint eine rote Aufgabe am Zahnrad. Es gibt zwei Wege, einer genügt (beide zusammen schaden nicht):

**1. Mit der Adresse (empfohlen).** Auf der Seite steht unter «Anstoss einrichten» die geheime Adresse und die fertige Zeile zum Kopieren:

```sh
curl -fsS -o /dev/null 'https://…/api/cron/<geheimer Teil>'
```

Synology: Systemsteuerung → Aufgabenplaner → Erstellen → Geplante Aufgabe → Benutzerdefiniertes Skript, Benutzer: das eigene Konto (`root` braucht es nicht), täglich, jede Minute wiederholen. Bei einem Provider die Adresse als Cronjob eintragen. Die Synology muss sich selbst unter dieser Adresse erreichen. Wer die Adresse kennt, kann nur fällige Aufgaben auslösen; «Neue Adresse erstellen» macht die alte ungültig.

**2. Mit dem Befehl.** easychurch muss dabei als Web-Benutzer laufen. Auf der Synology heisst er `http` und fehlt in der Auswahl des Aufgabenplaners. Darum dort den Benutzer `root` wählen, `sudo -u http` wechselt dann zum Web-Benutzer:

```sh
cd /volume1/web/easychurch && sudo -u http php82 artisan schedule:run >> /dev/null 2>&1
```

`sudo -u http` nie weglassen: Sonst gehören neue Dateien in `storage/` `root`, und der Webserver kann sie nicht schreiben. Auf anderen Servern den Eintrag direkt beim Web-Benutzer anlegen (z. B. `www-data`), ohne `sudo -u http`.

Der Aufruf von PHP heisst je nach Version `php82` oder ähnlich. Sinnvoll, wenn der Webserver lange Aufgaben abbricht, zum Beispiel das Backup einer grossen Datenbank.

## Update

Die Update-Prüfung steht unter Administration → System und erscheint als orange Zahl am Zahnrad, sobald eine neuere Version freigegeben ist (nur mit dem Recht «System»). Sie braucht in der `.env` `EASYCHURCH_UPDATE_REPO` (und bei privatem Repository `EASYCHURCH_UPDATE_TOKEN`); der Installer trägt beides ein.

Das Repository liegt seit 20.12.2026 unter `easychurch-ch/easychurch` (vorher `zimmerlis/easychurch`; GitHub leitet die alte Adresse weiter). Der Token braucht Leserecht auf Inhalte bzw. Releases dieses Repositorys: Ein Fine-grained Token muss als «Resource owner» `easychurch-ch` haben, ein Token eines anderen Kontos sieht das Repository nicht.

**Einfach:** Administration → System → «Jetzt aktualisieren» (Recht «System»). Die Anwendung lädt den Updater des neuesten Releases von GitHub in den Projektordner, legt ein Einmal-Token ab (5 Minuten gültig, wird beim ersten Gebrauch gelöscht) und leitet direkt in den Updater; die Schlüsseleingabe entfällt. Voraussetzung: Der Webserver darf im Projektordner schreiben. Sonst, oder wenn das nicht klappt: von Hand, wie folgt.**Von Hand:**

**Von Hand:**

1. Die Datei `easychurch-updater.php` vom Release herunterladen und in den Ordner von easychurch legen (dorthin, wo `artisan` liegt).
2. Im Browser aufrufen, z. B. `https://nas.beispiel.ch/easychurch/easychurch-updater.php`, und den Schlüssel aus `easychurch-updater.key.php` eingeben.
3. «Aktualisieren» klicken. Der Updater
   - schaltet den Wartungsmodus ein,
   - erstellt ein Datenbank-Backup (`pre-update-…`),
   - lädt das Release, prüft die Prüfsumme und tauscht die Dateien aus (die alte Version bleibt in `storage/app/update-backup/`, die letzten zwei werden behalten),
   - aktualisiert die Datenbank (`migrate`), leert die Zwischenspeicher und schaltet den Wartungsmodus aus,
   - löscht sich am Ende selbst.

Nicht angetastet werden `.env`, `.kooldb.cnf`, `storage/` und `public/uploads/`. Schlägt das Austauschen der Dateien fehl, stellt der Updater die alte Version selbst wieder her.

**Zurück zur alten Version** (wenn nach dem Austausch etwas nicht stimmt): Ordner aus `storage/app/update-backup/<version>-<zeit>/` zurück in den Projektordner verschieben und das Backup `pre-update-…` aus `storage/app/backups/` einspielen. Migrationen laufen nur vorwärts, ein Zurückdrehen der Datenbank ist nur über das Backup möglich.

## Neues Release veröffentlichen (Entwickler)

1. `VERSION` auf die neue Nummer setzen (z. B. `0.4.0`), committen.
2. `git tag v0.4.0 && git push --follow-tags`
3. Die GitHub-Action `Release` prüft, dass Tag und `VERSION` übereinstimmen, führt die Tests aus, baut `easychurch-0.4.0.zip` samt Prüfsumme und veröffentlicht das Release zusammen mit `easychurch-installer.php` und `easychurch-updater.php` (aus `installer/`). Alle Installationen erkennen die neue Version innerhalb eines Tages (oder sofort mit «Jetzt prüfen»).
