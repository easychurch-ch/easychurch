# Installation und Update (Synology, Web Station)

Gilt für den Standard-Webserver der Synology (Web Station mit Apache oder Nginx und PHP). Das Release-Archiv enthält alles ausser Konfiguration und Daten, auf der Synology sind weder `git` noch `composer` nötig.

## 1. Voraussetzungen

- **Web Station** mit einem PHP-Profil **8.2 oder neuer**. Im Profil unter «Erweiterungen» aktivieren: `pdo_mysql`, `mbstring`, `intl`, `zip`, `curl`, `fileinfo`, `gd`. Dazu `allow_url_fopen` und `max_execution_time` mindestens 120.
- **MariaDB 10** (Paketzentrum). Eine eigene Datenbank und einen eigenen Datenbank-Benutzer anlegen, nicht `root` verwenden:
  ```sql
  CREATE DATABASE easychurch CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
  CREATE USER 'easychurch'@'localhost' IDENTIFIED BY '<langes Passwort>';
  GRANT ALL ON easychurch.* TO 'easychurch'@'localhost';
  ```
- SSH-Zugang zur Synology (Systemsteuerung → Terminal), um `php artisan` auszuführen. Der PHP-Aufruf heisst je nach Version `php82` oder ähnlich (`ls /usr/local/bin/php*`).

## 2. Dateien einspielen

1. Auf GitHub unter *Releases* das Archiv `easychurch-X.Y.Z.zip` herunterladen (und die Datei `.sha256` zur Kontrolle: `sha256sum -c easychurch-X.Y.Z.zip.sha256`).
2. Auf die Synology kopieren und im Webordner entpacken, zum Beispiel nach `/volume1/web/easychurch/`.
3. Dem Web-Benutzer die Schreibrechte auf `storage/`, `bootstrap/cache/` und `public/uploads/` geben (der Benutzer heisst meist `http`):
   ```sh
   sudo chown -R http:http storage bootstrap/cache public/uploads
   ```
   Der übrige Ordner darf dem Web-Benutzer nur lesbar sein.

## 3. Konfiguration

1. `.env.example` nach `.env` kopieren und anpassen: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` (siehe unten), `SESSION_DRIVER=database`; für E-Mails `MAIL_*`.
2. `php artisan key:generate`
3. `easychurch.cnf.example` nach `easychurch.cnf` kopieren und ausfüllen:
   - `[database]` Datenbank, Benutzer, Passwort
   - `[site]` Name der Gemeinde, `admin_user` (Standard `root`), `admin_password` (mindestens 12 Zeichen)
   - `[update]` `repo = besitzer/easychurch`; bei einem privaten Repository zusätzlich `token =` (fine-grained Token, nur dieses Repo, nur Leserecht auf «Contents»)
4. Beide Dateien gehören **nicht** in `public/` und werden nie veröffentlicht. Rechte einschränken: `chmod 640 .env easychurch.cnf`.

## 4. Datenbank einrichten

```sh
php artisan migrate --force
php artisan easychurch:setup
```

`easychurch:setup` legt den eingebauten Administrator aus `easychurch.cnf` an. Beim ersten Login wird das Passwort gehasht in die Datenbank übernommen und in der cnf geleert.

## 5. Web Station

- **Eigene Domain / Subdomain** (empfohlen): einen virtuellen Host anlegen, **Dokumentenstamm = `/volume1/web/easychurch/public`**. `APP_URL=https://gemeinde.beispiel.ch`.
- **Unterverzeichnis** (`/easychurch`): Der Dokumentenstamm bleibt der Webordner, `APP_URL=https://nas.beispiel.ch/easychurch`. Die mitgelieferte `.htaccess` im Projektordner leitet nach `public/`. Das funktioniert nur mit Apache.
- HTTPS über das Zertifikat der Synology erzwingen.

## 6. Geplante Aufgaben

Systemsteuerung → Aufgabenplaner → Erstellen → Geplante Aufgabe → Benutzerdefiniertes Skript:

- Benutzer: **der Web-Benutzer** (`http`) bzw. ein Benutzer mit gleichen Rechten – **nicht `root`**, sonst gehören neue Dateien in `storage/` `root` und der Webserver kann sie nicht schreiben.
- Zeitplan: **jede Minute**.
- Befehl: `cd /volume1/web/easychurch && php82 artisan schedule:run >> /dev/null 2>&1`

Damit laufen das nächtliche Backup (2:30), das Aufräumen des Protokolls und die tägliche Update-Prüfung (4:00).

## 7. SSO und erster Start

1. Mit dem eingebauten Administrator anmelden (Anmeldeseite → «System-Anmeldung»).
2. Administration → Anmeldung & SSO: Synology-SSO eintragen. Die Rücksprungadresse lautet `<APP_URL>/auth/callback`.
3. Administration → Einstellungen: Name, Adresse und Logo.

## Update

Wenn eine neuere Version freigegeben ist, erscheint unter Administration → System (und als orange Zahl am Zahnrad) eine Meldung. Nur Benutzer mit dem Recht «System» sehen sie.

1. Administration → System: **Backup erstellen** und den **Wartungsmodus** einschalten.
2. Neues Archiv herunterladen, Prüfsumme kontrollieren.
3. Archiv im Projektordner entpacken und Dateien ersetzen. `.env`, `easychurch.cnf`, `.kooldb.cnf`, `storage/` und `public/uploads/` sind nicht im Archiv und bleiben unverändert.
4. ```sh
   php artisan migrate --force
   php artisan optimize:clear
   ```
5. Wartungsmodus ausschalten, die Version unter Administration → System prüfen.

**Zurück zur alten Version:** Dateien der alten Version wieder einspielen und das Datenbank-Backup von vorher zurückspielen. Migrationen laufen nur vorwärts, ein Zurückdrehen ohne Backup ist nicht vorgesehen.

## Neues Release veröffentlichen (Entwickler)

1. `VERSION` auf die neue Nummer setzen (z. B. `0.3.0`), committen.
2. `git tag v0.3.0 && git push --follow-tags`
3. Die GitHub-Action `Release` prüft, dass Tag und `VERSION` übereinstimmen, führt die Tests aus, baut `easychurch-0.3.0.zip` samt Prüfsumme und veröffentlicht das Release. Danach erkennen alle Installationen die neue Version innerhalb eines Tages (oder sofort mit «Jetzt prüfen»).
