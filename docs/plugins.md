# Plugins – Schnittstelle für Entwickler

Ein Plugin ist eine eigene kleine PHP-App mit eigenem Repository, eigenem Ordner und eigener Datenbank bzw. eigenem Datenordner.
easychurch installiert es, zeigt es im Portal an, meldet die Person an und gibt Basisdaten nur über die **Plugin-API v1** heraus.
Ein Plugin greift nie direkt auf die Datenbank von easychurch zu.

Verwaltung: Administration → Systemadministration → **Plugins** (Recht `admin.plugins`, sensibel).

## Überblick

| Teil | Wo |
|---|---|
| Manifest | `plugin.json` im Wurzelordner des Plugins |
| Ablage auf dem Server | `<easychurch>/plugins/<id>/` (änderbar: `EASYCHURCH_PLUGIN_DIR`, Adresse: `EASYCHURCH_PLUGIN_URL`) |
| Im Portal | `/easychurch/apps/<id>/<pfad>` – Kopf und Menü von easychurch, darin das Plugin (iframe, gleiche Domain) |
| Zugangsdaten | `plugins/<id>/easychurch.key.php` (legt easychurch an, nie ins Repository) |
| Plugin-API | `/easychurch/api/plugin/v1/…`, Anmeldung mit `Authorization: Bearer <api_key>` |
| Rechte | `plugin.<id>.<recht>`, vergeben unter Rollen & Rechte im Block «Plugins» |

## Installation

Unter Systemadministration → Plugins:

0. **Offizielle Plugins**: Die Box listet die Repositories des Kontos `easychurch-ch` mit dem Topic `easychurch-plugin`
   (neuestes Release und dessen `plugin.json`). «Installieren» lädt das neueste Release wie unter 1. Anderes Konto oder ausschalten:
   `EASYCHURCH_PLUGIN_CATALOG` in der `.env` (leer = aus). Ein neues offizielles Plugin braucht also nur das Topic und ein Release.
   Repositories `easychurch-…` mit gültiger `plugin.json` zählen auch ohne Topic. Private erscheinen mit dem Vermerk «nicht veröffentlicht», sobald der Token aus der `.env` sie lesen darf.

1. **Aus GitHub**: Repository `besitzer/name` (oder die Adresse), optional Tag oder Branch.
   - Ohne Angabe: neuestes Release. Hat das Release eine `.zip`-Datei, wird diese genommen, sonst der Quellcode des Tags.
   - Ohne Release: der Standard-Branch.
   - Private Repositories: `EASYCHURCH_PLUGIN_TOKEN` in der `.env` (Fine-grained Token, Resource owner = Organisation, «Contents: Read-only»). Ohne Eintrag gilt `EASYCHURCH_UPDATE_TOKEN`.
2. **Aus einer ZIP-Datei** (höchstens 50 MB). `plugin.json` liegt im Wurzelordner des ZIP oder im einzigen Unterordner (so sehen GitHub-Archive aus).

Ablauf: Paket laden → easychurch prüft das Manifest → Anzeige von Name, Version, Rechten und verlangtem Datenzugriff → die Systemadministration
bestätigt jeden Scope einzeln → Installation. Nicht bestätigte Scopes verweigert die API mit 403.

Bei der Installation passiert:

1. Ordner nach `plugins/<id>/` verschieben.
2. API-Schlüssel und Geheimnis erzeugen und in `plugins/<id>/easychurch.key.php` ablegen (in der Datenbank nur Hash bzw. verschlüsselt).
3. Hook `install` aufrufen. Meldet er einen Fehler, wird alles zurückgenommen.

Das Plugin muss **ohne Build-Schritt** lauffähig sein: `vendor/` (falls Composer gebraucht wird) gehört ins Release-ZIP.

**Aktualisieren**: auf der Seite des Plugins aus dem Repository laden (neuestes Release oder Tag/Branch) oder ein neues ZIP hochladen.
Die alte Version wird nach `storage/app/plugin-backup/` gesichert; `easychurch.key.php` und die Pfade aus `preserve` werden übernommen.
Neue Scopes müssen bestätigt werden. Meldet der Hook `update` einen Fehler, kommt die alte Version zurück.
«Jetzt prüfen» sieht auf GitHub nach einem neueren Release; eine neue Version erscheint in der Ampel und oben auf der Plugin-Seite
mit dem Knopf «Update». Täglich um 04:10 prüft `php artisan easychurch:plugin-check` alle Plugins und liest die offiziellen neu.
Ein aus einer ZIP-Datei installiertes Plugin, dessen ID es offiziell gibt, erhält Updates aus der offiziellen Quelle; nach dem Update
gilt diese als Quelle. Plugins aus einem anderen Repository (eigene Abwandlung) bleiben bei ihrer Quelle.

**Ausschalten**: Menüpunkt, Link im Portal und API sind sofort gesperrt, alles andere bleibt.

**Entfernen**: Hook `uninstall` (mit `keep_data`), danach löscht easychurch Rechte in Rollen und Matrix, Einstellungen, Aufgaben und Schlüssel.
Mit «Daten behalten» wird der Ordner nach `storage/app/plugin-backup/` verschoben statt gelöscht. Die eigene Datenbank des Plugins räumt
der Hook `uninstall` auf (bei `keep_data: false`).

## Manifest `plugin.json`

```json
{
  "id": "contactcards",
  "name": "Kontaktkarten",
  "version": "1.0.0",
  "description": "Karten drucken und mit PIN einlösen",
  "api": "1",
  "entry": "index.php",
  "scopes": ["user:self", "users:read", "mail:send"],
  "permissions": {
    "view": "Kontaktkarten nutzen",
    "admin": "Kontaktkarten einrichten"
  },
  "menu": { "label": "Kontaktkarten", "icon": "card", "permission": "view", "tile": "Karten drucken und einlösen" },
  "config": [
    { "key": "public_url", "label": "Öffentliche Adresse (QR-Code)", "type": "url", "required": true },
    { "key": "print_format", "label": "Druckformat", "type": "select", "options": ["A4", "A6"], "default": "A4" },
    { "key": "smtp_password", "label": "Passwort", "type": "secret" }
  ],
  "hooks": {
    "install": "easychurch/hook.php",
    "update": "easychurch/hook.php",
    "uninstall": "easychurch/hook.php"
  },
  "preserve": ["data", "config.local.php"]
}
```

| Feld | Pflicht | Bedeutung |
|---|---|---|
| `id` | ja | Kleinbuchstaben, Ziffern, Bindestrich, 2–40 Zeichen. Nie ändern (Ordner, Rechte, Einstellungen hängen daran). |
| `name`, `version` | ja | Version als `1.2.3` |
| `description` | nein | Kurzbeschreibung |
| `api` | nein | Version der Plugin-API, Standard `"1"` |
| `entry` | nein | Einstiegspunkt, relativ zum Plugin-Ordner, Standard `index.php` |
| `scopes` | nein | Verlangter Datenzugriff (siehe unten) |
| `permissions` | ja | Rechte im Plugin, Kurzname → Beschreibung. `view` ist Pflicht (wer das Plugin sieht). `admin` gilt als sensibel. Daraus wird `plugin.<id>.<kurzname>`. |
| `menu` | nein | `label` (Menü), `icon` (Name aus `App\Support\Icon`, z. B. `card`, `printer`, `users`), `permission` (Standard `view`), `tile` (kurzer Beschrieb im Portal) |
| `config` | nein | Einstellungen, die easychurch als Formular zeigt. Typen: `text`, `textarea`, `url`, `email`, `number`, `bool`, `select` (mit `options`), `secret` (verschlüsselt, nie angezeigt). Dazu `label`, `help`, `required`, `default`. |
| `hooks` | nein | Pfade (relativ zum Plugin) für `install`, `update`, `uninstall` |
| `tasks` | nein | Geplante Aufgaben, die easychurch anstösst (siehe unten) |
| `preserve` | nein | Pfade im Plugin-Ordner, die ein Update übernimmt (z. B. Datenordner, lokale Konfiguration) |

Das Symbol bestimmt das Plugin: Jedes Plugin liefert in `menu.icon` sein Standardsymbol mit (ohne Angabe `grid`). Es gilt im Menü und im Portal. Beim Erstellen eines Plugins zuerst klären, welches Symbol es bekommt.

Im Portal hat ein Plugin keine eigene Kachel: Es gibt eine Kachel pro Menü-Abschnitt (Darstellung → Menü), die Plugins stehen darin als Links.

Grössere Einstellungen baut das Plugin selbst als eigene Seite, sichtbar mit `plugin.<id>.admin`.

## Zugangsdaten `easychurch.key.php`

```php
<?php
return [
    'plugin' => 'contactcards',
    'api_version' => '1',
    'portal_url' => 'https://extranet.pfimi-sg.ch/easychurch',
    'api_url' => 'https://extranet.pfimi-sg.ch/easychurch/api/plugin/v1',
    'app_url' => 'https://extranet.pfimi-sg.ch/easychurch/apps/contactcards',
    'api_key' => 'ecp_…',
    'secret' => '…',
];
```

Das Plugin liest die Datei mit `require`. Sie ist über den Webserver gesperrt (`.htaccess`: `*.key.php`) und gibt beim Aufruf nichts aus.
In `.gitignore` des Plugins eintragen. «Schlüssel erneuern» in der Verwaltung schreibt sie neu.
Liegt easychurch später in einem anderen Ordner, führt easychurch die drei Adressen beim nächsten Öffnen des Plugins nach (Schlüssel und Geheimnis bleiben).

## Start-Ticket (Anmeldung)

Öffnet jemand `/apps/<id>/<pfad>`, lädt easychurch den Einstiegspunkt mit zwei Parametern:

```
<plugin-url>/index.php?ec_ticket=<JWT>&ec_path=<pfad>
```

Das Ticket ist ein JWT (HS256, signiert mit `secret`), **60 Sekunden gültig und nur einmal verwendbar**:

```json
{
  "iss": "https://extranet.pfimi-sg.ch/easychurch", "aud": "contactcards", "sub": "42",
  "iat": 1766150000, "exp": 1766150060, "jti": "…",
  "user": { "id": 42, "name": "Anna Muster", "email": "anna@example.ch", "level": "staff", "active": true, "permissions": ["view"] },
  "impersonated_by": { "id": 1, "name": "Administrator" }
}
```

`level`: `visitor`, `member`, `staff`, `leader`, `leadership`, `employee` oder `admin`. `impersonated_by` steht nur drin, wenn der
Administrator eine Identität angenommen hat – das Plugin zeigt dann einen Hinweis wie easychurch.

Empfohlen: Ticket über die API einlösen (prüft Signatur, Ablauf und einmalige Verwendung):

```php
$key = require __DIR__.'/easychurch.key.php';
$ch = curl_init($key['api_url'].'/ticket');
curl_setopt_array($ch, [
    CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => ['Authorization: Bearer '.$key['api_key'], 'Content-Type: application/json', 'Accept: application/json'],
    CURLOPT_POSTFIELDS => json_encode(['ticket' => $_GET['ec_ticket'] ?? '']),
]);
$res = json_decode((string) curl_exec($ch), true);
if (curl_getinfo($ch, CURLINFO_RESPONSE_CODE) === 200) {
    session_regenerate_id(true);
    $_SESSION['user'] = $res['user'];            // eigene Sitzung des Plugins
    header('Location: '.($_GET['ec_path'] ?? ''));
}
```

Alternativ prüft das Plugin die Signatur selbst (`hash_hmac('sha256', "<header>.<payload>", $secret, true)`, base64url) und merkt sich die `jti`.
Ohne gültige Sitzung leitet das Plugin auf `app_url` (die Rahmen-Seite) um, dort gibt es ein frisches Ticket.

## Plugin-API v1

Alle Aufrufe mit `Authorization: Bearer <api_key>` und `Accept: application/json`. Höchstens 120 Aufrufe pro Minute und Plugin
(E-Mail: 100 pro Stunde). Ein ausgeschaltetes Plugin bekommt 401. Fehlt ein Scope: 403 und ein Eintrag im Protokoll.

| Aufruf | Scope | Zweck |
|---|---|---|
| `GET /` | – | Plugin, freigegebene Scopes, Adressen |
| `POST /ticket` `{ticket}` | `user:self` | Start-Ticket einlösen → `{user, impersonated_by, expires_at}` |
| `GET /users/{id}` | `user:self` oder `users:read` | Ein Konto. Mit nur `user:self`: nur Konten, die das Plugin sehen dürfen |
| `GET /users?q=&page=&per_page=&active=` | `users:read` | Konten seitenweise (höchstens 200 je Seite), Suche in Name und E-Mail |
| `GET /access` | `access:read` | Schliesssystem: Schliessgruppen, berechtigte Personen und deren Schlüssel (siehe unten) |
| `POST /keys` | `keys:assign` | Schliesssystem: einer Person einen dort bestehenden Schlüssel zuweisen (ab 0.29.0, siehe unten) |
| `GET /config` | – | Einstellungen aus der Verwaltung (geheime Werte entschlüsselt) |
| `GET /design` | – | Name, Farbschema (`css`), Stylesheet und Logo von easychurch |
| `PUT /todos` | – | Offene Aufgaben für die Ampel melden (ersetzt die bisherigen) |
| `POST /mail` | `mail:send` | E-Mail über den Versand von easychurch |

Ein Konto sieht so aus (keine Personendaten, keine Gruppen, keine sensiblen Felder):

```json
{ "id": 42, "name": "Anna Muster", "email": "anna@example.ch", "level": "staff", "active": true, "permissions": ["view"] }
```

Das Plugin speichert Personen nur mit der easychurch-ID und lädt Name und E-Mail bei Bedarf nach.

**Schliesssystem**

Für Plugins, die Berechtigungen an ein Schliesssystem weitergeben. Nur die Scopes `access:read` und `keys:assign` betreffen Personendaten (Name, Schlüssel).
Alles kommt in einer Antwort, ohne Seiten:

```json
GET /access
{ "data": {
    "groups": [
      { "id": "…", "name": "EG Büro", "description": null, "grants": 2, "waiting": 0,
        "members": [ { "person_id": "…", "via": ["Team Technik"] } ] }
    ],
    "people": [
      { "id": "…", "first_name": "Anna", "last_name": "Muster", "name": "Anna Muster", "key_name": "Muster, Anna (Kirche)", "active": true,
        "keys": [ { "id": "…", "name": "0A1B2C3D", "key_name": "Muster, Anna (Kirche)", "primary": true, "description": null, "issued_on": "2026-12-01" } ] }
    ] },
  "meta": { "generated_at": "2026-12-23T08:00:00+01:00", "waiting": 0 } }
```

- `groups`: alle Schliessgruppen, auch ohne Berechtigte. `grants`: Anzahl verbundener Gruppen und Teams. `waiting`: Zuordnungen, deren Team
  easychurch noch nicht gefunden hat. `members`: berechtigte Personen, `via`: über welche Gruppen und Teams.
- `people`: alle Berechtigten und alle, die einen Schlüssel haben. `active: false` heisst ehemalig oder gelöscht; solche Personen stehen nie in `members`.
- `key_name` (ab 0.26.0): so heisst der Schlüssel dieser Person im Schliesssystem, nach der Schablone aus Infrastruktur → Schlüsselverwaltung → Namenschablone. Name und
  Nummer zusammen bezeichnen dort ein Medium. Das Plugin übernimmt den Namen unverändert. `null` bei gelöschten Personen.
- `keys`: ausgegebene, nicht zurückgenommene Schlüssel. `primary` (ab 0.29.0): Primärschlüssel der Person, genau einer; er heisst im Schliesssystem wie `key_name`. Die übrigen sind Zweitschlüssel. `key_name` (ab 0.28.0) und `name` sind zusammen der Schlüssel im Schliesssystem. Damit gleicht das
  Plugin ab; easychurch ist massgebend, weicht der Name im Schliesssystem ab, darf das Plugin das Umbenennen vorschlagen, aber nie ohne Bestätigung ausführen. Eine eigene Kartennummer kennt easychurch nicht: Die Bezeichnung (`name`) ist die Nummer.
- Bei `waiting` grösser als 0 ist die Liste der Berechtigten unvollständig: Das Plugin darf dann aus dieser Gruppe niemanden entfernen.
- Ein Fehler kommt immer als HTTP-Status ungleich 200, nie als leere Liste.

```json
POST /keys
{ "person_id": "…", "number": "0A1B2C3E", "user_id": 42, "description": "Möbelschlösser" }

201 { "data": { "person_id": "…", "keys": [ { "id": "…", "name": "0A1B2C3D", "key_name": "Muster, Anna (Kirche)", "primary": true, … }, { "name": "0A1B2C3E", "primary": false, … } ] }, "created": true }
```

- Für einen Schlüssel, der im Schliesssystem schon besteht und dessen Nummer easychurch bei der Person noch nicht kennt. Fehlt er in der Schlüsselverwaltung, wird er angelegt. Er kommt als
  Zweit- oder Drittschlüssel dazu; Primärschlüssel wird er nur, wenn die Person noch keinen hat.
- `user_id`: Konto, das die Zuweisung im Plugin bestätigt hat. Es braucht in easychurch das Recht «Schlüssel ausgeben und zurücknehmen», sonst 403.
- Hat die Person den Schlüssel schon: 200 mit `created: false`. Hat ihn jemand anderes: 409. Person gelöscht oder ehemalig: 404. Schlüssel wird nicht mehr ausgegeben: 422.
- Zuerst hier zuweisen, erst nach Erfolg im Schliesssystem umbenennen (auf `key_name` aus der Antwort).

**Aufgaben (Ampel)**

```json
PUT /todos
{ "todos": [
  { "key": "cards-open", "text": "3 Karten warten auf Druck", "count": 3, "level": "orange", "permission": "view", "path": "print" }
] }
```

`level`: `orange` (zu erledigen) oder `red` (dringend). `permission`: Recht im Plugin, das die Aufgabe sehen darf (Standard: alle mit `view`).
Die Zahl erscheint am Menüpunkt des Plugins, die Texte oben auf der Rahmen-Seite. Leere Liste = keine Aufgaben.

**E-Mail**

```json
POST /mail
{ "to_users": [42], "to": ["gast@example.ch"], "subject": "Deine Karte", "text": "Hallo …", "html": "<p>Hallo …</p>", "reply_to": "info@example.ch" }
```

Höchstens 50 Empfänger. Jeder Empfänger bekommt eine eigene Mail. Der E-Mail-Testmodus von easychurch gilt automatisch.
Im Protokoll stehen Empfänger und Betreff, nie der Inhalt.

## Hooks

easychurch ruft die Hooks per `POST` mit JSON auf:

```json
{
  "event": "update", "plugin": "contactcards", "version": "1.1.0", "api_version": "1",
  "portal": { "name": "Pfimi St. Gallen", "url": "…/easychurch", "api_url": "…/api/plugin/v1", "app_url": "…/apps/contactcards" },
  "previous_version": "1.0.0"
}
```

`previous_version` nur bei `update`, `keep_data` (true/false) nur bei `uninstall`. Kopfzeilen:

- `X-Easychurch-Event`: `install`, `update` oder `uninstall`
- `X-Easychurch-Timestamp`: Unix-Zeit
- `X-Easychurch-Signature`: `sha256=` + `hash_hmac('sha256', $timestamp.'.'.$body, $secret)`

Das Plugin prüft die Signatur (mit `secret` aus `easychurch.key.php`) und lehnt Aufrufe ab, die älter als 5 Minuten sind.
Antwort 2xx = in Ordnung. Sonst gilt der Schritt als gescheitert; eine Meldung in `{"error": "…"}` zeigt easychurch an.

```php
$key = require dirname(__DIR__).'/easychurch.key.php';
$body = file_get_contents('php://input');
$ts = $_SERVER['HTTP_X_EASYCHURCH_TIMESTAMP'] ?? '';
$ok = abs(time() - (int) $ts) < 300
    && hash_equals('sha256='.hash_hmac('sha256', $ts.'.'.$body, $key['secret']), $_SERVER['HTTP_X_EASYCHURCH_SIGNATURE'] ?? '');
if (! $ok) { http_response_code(401); exit; }
$event = json_decode($body, true);
match ($event['event']) {
    'install' => create_tables(),
    'update' => migrate_tables($event['previous_version']),
    'uninstall' => $event['keep_data'] ? null : drop_tables(),
};
header('Content-Type: application/json');
echo json_encode(['ok' => true]);
```

## Geplante Aufgaben

Muss ein Plugin regelmässig etwas erledigen, meldet es das im Manifest an. easychurch ruft es zur gewünschten Zeit auf und zeigt letzten Lauf,
Ergebnis und Fehler unter System → Geplante Aufgaben. Ein eigener Eintrag im Aufgabenplaner ist nicht nötig. Ältere Versionen von easychurch
übergehen das Feld; dort bleibt der eigene Eintrag nötig.

```json
"tasks": [
  { "key": "reminder", "title": "Druckaufträge erinnern", "description": "Was die Aufgabe macht, in einem Satz",
    "schedule": "30 7 * * *", "path": "hooks/task.php", "minutes": 5, "on_time_only": false }
]
```

- `schedule`: Cron-Schreibweise mit fünf Feldern, Zeitzone von easychurch. Verpasste Läufe holt easychurch einmal nach.
- `minutes`: so lange wartet easychurch höchstens (Standard 5, maximal 30).
- `on_time_only`: für Aufgaben, die zur falschen Zeit schaden. Kein Nachholen nach mehr als 30 Minuten und kein «Jetzt ausführen».

Der Aufruf ist gleich aufgebaut und signiert wie ein Hook, mit `"event": "task"` und `"task": "<key>"`. Antwort 2xx = erledigt; `{"messages": ["…"]}`
erscheint als Meldung, bei einem Fehler `{"error": "…"}`. Die Meldungen sieht nur, wer das Recht «System» hat; bitte trotzdem keine Personendaten.

## Standalone und Plugin

Ein Plugin kann zusätzlich eigenständig laufen (eigene Anmeldung). Empfehlung: Modus über die Konfiguration des Plugins wählen und
Anmeldung, Benutzerdaten und Mailversand hinter einer kleinen Adapter-Schicht trennen (Standalone-Adapter, easychurch-Adapter).
Den Plugin-Modus erkennt das Plugin am Vorhandensein von `easychurch.key.php`.

## Release (im Repository des Plugins)

- Tag `vx.y.z`, Version in `plugin.json` gleich setzen.
- Release mit einer ZIP-Datei, in der `plugin.json` im Wurzelordner liegt, inklusive `vendor/` (ohne Tests, ohne `.git`).
- Ohne ZIP-Datei nimmt easychurch den Quellcode des Tags – dann darf das Plugin keinen Build-Schritt brauchen.

## Lizenz

- easychurch selbst steht unter PolyForm Noncommercial 1.0.0 (siehe `LICENSE`).
- Plugins liegen in eigenen Repositories und wählen ihre Lizenz selbst. Sie sprechen easychurch nur über die Plugin-API an und übernehmen keinen Code aus easychurch.
- Das gemeinsame Plugin-SDK und das Template-Repository stehen unter MIT, damit auch andere Plugins bauen und frei lizenzieren dürfen.

## Sicherheit

- Plugins laufen auf demselben Server unter demselben Webserver-Benutzer. Darum nur eigene, vertrauenswürdige Plugins installieren.
  Plugins von Dritten nur mit eigenem PHP-Profil oder auf einem anderen Server (Adresse in der Verwaltung anpassen).
- Eigene Datenbank mit eigenem Datenbank-Benutzer, der nur diese Datenbank sieht.
- `plugin.json`, `*.json`, `*.md`, `*.env`, `*.key.php` sind über die `.htaccess` von easychurch gesperrt. Ein Plugin, das JSON-Dateien
  ausliefern muss, tut das über PHP.
- Keine echten Personendaten im Repository des Plugins.
- Daten, die nicht über den Webserver erreichbar sein dürfen (z. B. Schlüssel, SQLite-Datei), gehören nach `<easychurch>/plugin-data/<id>/`.
  Der Ordner liegt ausserhalb von `plugins/` und `public/`, der Updater von easychurch lässt ihn unangetastet. Er gehört ins Backup.
- Hooks sind Web-Adressen: Den Ordner mit den Hook-Skripten nicht in der `.htaccess` des Plugins sperren, sondern im Skript die Signatur prüfen.
