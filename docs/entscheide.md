# Entscheide und Regeln (Stand 15.12.2026)

Fachliche Entscheide aus der Entwicklung, die nicht im Code erkennbar sind. Technisches steht in `CLAUDE.md`, `README.md` und `docs/installation.md`, offene Punkte in `docs/todo-phase2.md`.

## Zugang und Stufen
- Kein anonymer Zugriff. Ohne Anmeldung gibt es nur `/login` (und Registrieren, Hilfe).
- Stufen: Registriert (Besucher), Mitglied, Mitarbeiter, Leiter, Angestellte, Gemeindeleitung. Dazu der Administrator. «Community» heisst im UI «Registriert».
- Die Stufe kommt aus der verknüpften Person und wird automatisch gesetzt:
  - Mitglied: Person in der Gruppe «Gemeinde → Mitglieder».
  - Mitarbeiter: Person in irgendeinem Team unter dem Hierarchiebaum «Mitarbeiter».
  - Leiter: in kOOL die Gruppenrollen «Leiter» und «Leiter-Stv» (andere Rollen wie L, ML gelten nur bei den Royal Rangers und werden ignoriert).
  - Mehrere Rollen sind möglich. Fällt eine höhere weg, gilt die nächsttiefere, bis «Registriert» erreicht ist. Wechsel können eine E-Mail auslösen (konfigurierbar).
- Kleingruppenleiter sind Mitarbeiter und dürfen genau ihre Kleingruppen bearbeiten. Leiter von Gruppen sehen ihre Gruppe und Mitglieder, dürfen Mitglieder austragen, Stellvertreter ernennen und Personen vorschlagen. Aufnahmen bestätigt das Sekretariat (Gruppen → «Aufnahmen bestätigen»).
- Die Stufe ist kumulativ: Ein Recht, das einer Stufe gegeben wird, haben alle höheren auch. Die Matrix steht unter Administration → Systemadministration → Rollen & Rechte (Tab «Standardrollen»), gegliedert nach den Menüpunkten, sensible Rechte unten. Nur der Administrator ändert sie. Tab «Spezialrollen» (früher «Freie Rollen»): Gruppen, die als Rolle definiert sind.
- Sensible Rechte gibt es ab Angestellte. Angestellte haben standardmässig alle Fachrechte.
- Die Gemeindeleitung darf alles einsehen, schreibt aber nicht wie Angestellte. Systemadministration sehen Angestellte nur lesend.
- Administrator wird man über die Synology-Gruppe `administrators`, von Hand (Benutzer → Administrator, auch ohne verknüpfte Person) oder als lokales Konto. Alle anderen Stufen kann man nicht von Hand setzen.
- Das lokale Konto heisst `root`. Ein Klartext-Passwort in `easychurch.cnf` oder `.env` wird beim nächsten Login übernommen, als Hash in der Datenbank gespeichert und aus der Datei gelöscht (so setzt man das Passwort zurück).
- Login-ID in der Synology: Vorname, bei Besetzung zusätzlich ein Buchstabe des Nachnamens (neuer Standard, alte Konten werden nach und nach umgestellt).

## Anmeldung und Konten
- SSO (OIDC) mit der Synology. Wer sich dort zum ersten Mal anmeldet, ist vertrauenswürdig, auch die E-Mail-Adresse. Nur bei Selbstregistrierung muss die Adresse bestätigt werden.
- Konten werden nicht vorab angelegt, sondern erst beim ersten Login.
- Stimmen bei der Registrierung Vorname, Nachname und E-Mail mit einer Person überein, wird das Konto verknüpft, die Person bestätigt per Link und setzt ein Passwort. Alle anderen Registrierungen gehen zur Freigabe ans Sekretariat.
- Die E-Mail wird bei SSO-Logins nicht überschrieben. Weicht sie vom SSO-Anbieter ab, entsteht eine Abweichung, die ein Administrator unter Administration → Benutzer von Hand löst.
- «Konto austragen» entfernt das Konto nur aus easychurch, nicht aus der Synology. Angestellte dürfen nur Konten unterhalb der Administratoren austragen, wenn die Person gelöscht oder inaktiv ist.
- Abmelden meldet nur von easychurch ab. Wer über die Synology angemeldet war, sieht danach eine Seite mit dem Knopf «Auch bei Synology abmelden» (René, 25.12.2026, ersetzt den früheren Entscheid dagegen). Die Synology meldet keinen End-Session-Endpunkt; verwendet wird der Aufruf aus ihrem eigenen JavaScript (`SSOOauth.cgi?method=logout`).
- Der Administrator kann sich als Benutzer ausgeben («Identität annehmen») für den Support. Es gelten dessen Rechte, bei Änderungen kommt eine Warnung, im Protokoll steht, dass der Administrator im Namen gehandelt hat. Im Namen des Benutzers kann man den Datenschutzhinweis nicht bestätigen.
- SSO und Update: Meldung «Der Anbieter hat die Anmeldung nicht bestätigt» (`server_error`) wird automatisch einmal wiederholt.

## Personendaten
- Mitarbeiter sehen nur wenige Daten (öffentliche Adresse, private Telefonnummer). E-Mail und Handy einer Person holt man per Kontaktanfrage. Die Anfrage geht an die Person, wenn sie mindestens Mitglied ist und ein Konto hat, sonst an das Sekretariat. Sekretariat und Administrator sehen diese Anfragen. Die Rechte sind konfigurierbar.
- Personensuche und Personenliste sind ein Menüpunkt «Personen». Wer das Leserecht nicht hat, sieht nur die Suche.
- Datenschutzhinweis (Verschwiegenheit): Ab Stufe Mitglied muss jeder einmal den Text öffnen, bis zum Ende lesen und bestätigen, bevor er Personendaten sieht. Die Bestätigung steht im Profil und im Protokoll, danach bleibt eine gelbe Warnzeile.
- Personenstatus: Interessent, Freund, Mitglied, Ehemalig, Kontakt. Der Status wird bei der kOOL-Migration gesetzt (Mitglieder aus der Gruppe «Mitglieder»).
- Kleingruppen sind ein eigener Gruppentyp mit eigenen Tabellen, nicht verschachtelbar und nicht Teil von «Alle Gruppen». In kOOL werden nur Leiter übernommen, Mitglieder nie.
- Termine: Öffentlich sind alle ausser den drei internen Termingruppen. Das Flag «Auf der Webseite publizieren» wird bei der Migration so gesetzt und als Standard der Termingruppe vorbelegt. Registrierte sehen öffentliche Termine und die Raumreservierung.

## Oberfläche
- Volle Bildschirmbreite, Karten mit leicht abgehobenem Hintergrund (hell: helles Grau, dunkel: helleres Anthrazit).
- Logo mit viel Platz; Link zur öffentlichen Webseite liegt auf dem Logo.
- Footer «easychurch – © René Zimmerli» immer unten rechts, dezent.
- Ampel (orange, rot, ohne Rand) für offene Aufgaben: am Menüpunkt, am Zahnrad und auf der Detailseite. Siehe `CLAUDE.md`.
- Wartungsseite statt 503: «Wir sind gleich wieder da», lädt automatisch neu.
- Der öffentliche Dienstplan zeigt allen angemeldeten Personen volle Namen (Entscheid 22.12.2026: anonym kommt niemand auf die Seite) und nur Anlässe ab heute, als aufklappbare Karten. In der Dienstplan-Liste und im Export braucht es für Namen weiterhin `rota.names` (ab Mitarbeiter). Schreibweise «Mitarbeiter» (nicht «Mitarbeitende»).
- «Meine Dienste», Verfügbarkeit und Abwesenheiten nur ab Mitarbeiter. Verfügbarkeit: pro Sonntag eine Karte, vergangene Termine ausgeblendet, Abwesenheiten am Stück im Terminfinder eintragen.

## Betrieb
- Webserver: Apache (`.htaccess` wird gebraucht). Nginx liest keine `.htaccess` und gibt dann 403 oder macht `.env` abrufbar; dort muss der Dokumentenstamm auf `public/` zeigen und sensible Dateien müssen gesperrt werden.
- Umgebungen: lokal (Laragon, `http://pczir.mandrill-clownfish.ts.net/easychurch`), Test auf der Synology (`https://server.zimmerlis.net/easychurch`), produktiv `https://extranet.pfimi-sg.ch/easychurch`.
- Der Ordnername ist frei (Entscheid 25.12.2026): Nirgends `/easychurch` fest einbauen, Adressen immer mit `route()`, `url()` oder `asset()` bilden. easychurch läuft in jedem Ordner und direkt auf der Hauptadresse (Anleitung in `docs/installation.md`).
- E-Mail-Versand: Administration → Einstellungen → E-Mail-Versand (SMTP, Testmail). Ohne Einrichtung versendet easychurch nichts und meldet das. Bestätigungsmail bei Registrierung braucht zusätzlich «E-Mail-Adresse bestätigen lassen» unter Anmeldung & SSO.
- Update im Administrationsbereich (Jetzt prüfen, Update installieren); Updater und Installer liegen als Release-Dateien vor.
- Werkseinstellung: das ganze System auf den Urzustand zurücksetzen, entweder Datenbank löschen (dann neu einrichten) oder leeren und standardmässig befüllen.
- Tests laufen gegen die echte lokale Datenbank, deshalb immer mit `DatabaseTransactions` (nie `RefreshDatabase`).
- Releases: Nur auf ausdrückliches «Ja, x.y.z». Vorher alle Tests, bei Rot abbrechen.
- Begriffe: «Migration» heisst nur das Einlesen einer kOOL-Datenbank. Schema-Änderungen anders nennen.
- Echte kOOL-Daten nie in Repo oder Tests, nur anonymisierte.

## Austausch (Chat)
- Menüpunkt «Austausch» zuunterst im Hauptmenü, Kanäle wie in Microsoft Teams (Kanalliste links, Inhalt rechts). Lesen und Schreiben ab Mitglied (Recht `chat.use`, in der Matrix änderbar). Kanäle, Kategorien, Ideen-Status und fremde Beiträge löschen: nur der Administrator (`chat.manage`).
- Drei Kanäle zu Beginn, je mit eigenem Typ: **Feedback** (Unterhaltung, aktualisiert sich alle 5 Sekunden), **Ideen**, **Support** (Tickets). Der Administrator kann weitere Kanäle der drei Arten einrichten.
- **Ideen:** Daumen hoch/runter (eine Stimme je Person, nochmals drücken nimmt sie zurück), Sortierung «Beliebteste» oder «Neueste», Kommentare optional und aufklappbar in kleinerer Schrift. Der Administrator setzt den Status Erkannt, Eingeplant, Umgesetzt oder Abgelehnt mit einem Kommentar, der beim Status als Tooltip erscheint.
- **Support-Tickets:** Kategorien (Standard «easychurch»); nur der Administrator legt weitere an und bestimmt je Kategorie eine Gruppe oder ein Team als Moderatoren. Moderatoren ändern Status (Offen, In Arbeit, Rückfrage, Erledigt) und Kategorie, kommentieren und ziehen Karten im Board. Ansicht als Kanban-Board oder als Liste mit Suche, Filtern, Sortierung und Spalten (Standard aller Listen). Sichtbar sind Tickets nur für die Person, die sie eröffnet hat, die Moderatoren der Kategorie und den Administrator.
- **Erwähnungen:** In allen Kanälen, Kommentaren und Tickets erwähnt man Personen mit `@Name` (Auswahl beim Tippen). Gruppen lassen sich noch nicht erwähnen. Die Erwähnungen sind gespeichert, aber es gibt noch keine Benachrichtigung.
- Mit angenommener Identität schreibt, stimmt und kommentiert der Administrator nicht im Namen anderer.
- Noch nicht: Benachrichtigung (E-Mail, Zähler im Menü), Dateianhänge, Gruppen erwähnen (siehe `docs/todo-phase2.md`).

## Gruppe «Kleingruppen-Leiter»
- Kommt aus der kOOL-Gruppe «HK-Leiter» und heisst in easychurch «Kleingruppen-Leiter» (Kennzeichen `people_groups.purpose = small_group_leaders`, überlebt Umbenennen).
- Alle, die eine Kleingruppe leiten, stellvertreten oder co-leiten, sind **Mitglieder**. Die **Leitung** ist das Leitungsteam der Kleingruppenleiter, bleibt nach dem Einlesen leer und wird von Hand bestimmt.
- Wer die Gruppe verwalten darf, sieht Empfehlungen: gestrichelte Einträge mit grünem **+** (leitet eine Kleingruppe, ist noch nicht in der Gruppe) und rote **−** bei Mitgliedern, die keine Kleingruppe mehr leiten. Empfehlungen sind nicht gespeichert und zählen in keiner Liste oder Auswertung.

## E-Mail und Telefon kopieren
- Jede Person arbeitet mit dem eigenen Mail-Programm; easychurch liefert die Adressen zum Kopieren.
- Drei-Punkte-Menü (unten rechts auf den Karten, am Zeilenende der Liste, bei den Kontakten der Person): E-Mail-Adresse, Handy- und Telefonnummer kopieren.
- Export «Als E-Mail-Adressliste»: Adressen der angezeigten Personen (alle Seiten, aktuelle Filter), mit Semikolon getrennt, doppelte nur einmal; braucht das Export-Recht und wird protokolliert.
- Nach dem Kopieren erscheint 2 Sekunden lang «In Zwischenablage kopiert.»
- Kanäle (anlegen, umbenennen, löschen) sowie Kategorien und Moderatoren der Support-Tickets werden unter Administration → Austausch-Kanäle gepflegt (Recht `chat.manage`), nicht in «Austausch» selbst.
- Support-Tickets haben eine Nummer «Jahr + laufende Nummer» (z. B. #20270001); die Zählung beginnt jedes Jahr neu, Nummern werden nie wiederverwendet.
- Gruppen und Kleingruppen: Drei-Punkte-Menü bei «Mitglieder» → «Alle E-Mail-Adressen kopieren» (Leitung und Mitglieder, ohne Empfehlungen). Darf, wer exportieren darf oder die Gruppe leitet/verwaltet; wird protokolliert.
- Personen: Die Suche ist in die «Listenansicht» integriert; wer die Liste nicht sehen darf, erhält unter «Personen» nur die Personensuche. Einladen geht in der Liste über das Drei-Punkte-Menü. «Papierkorb» ist der letzte Untermenüpunkt.
- Personenliste mit Gruppenfilter: Titel zeigt den Gruppenpfad (jedes Element wechselt den Filter), daneben ein Drei-Punkte-Menü mit «Zurück zur Gruppe».
- Planungsübersicht: rechts Spalte «Anzahl Dienste» (Einteilungen je Person im jeweiligen Dienst und Zeitraum), beim Namen die Gesamtzahl über alle Dienste im Zeitraum.

## Automatisches Einteilen
- Verfügbarkeit: Statt eines Kommentars wählt jede Person pro Dienst, wie oft sie höchstens pro Monat eingeteilt werden möchte (leer = keine Vorgabe, 0 = bis auf Weiteres nicht). Alte Kommentare bleiben in der Datenbank, werden aber nicht mehr angezeigt.
- Dienst: «Personen pro Termin» legt fest, wie viele die Automatik einteilt (0 = nicht automatisch).
- Planungsübersicht «Automatisch einteilen»: füllt künftige Termine im angezeigten Zeitraum für alle Dienste als **Entwurf** (nur einer; bei anderem Zeitraum anpassbar), dann annehmen oder verwerfen.
- Regeln: nicht abwesend, nicht «Nein», höchstens ein Dienst pro Tag, Monatsvorgabe; wer in den letzten 12 Monaten weniger Dienste hat, kommt zuerst.
- Planungsübersicht: Mehrere Dienste wählbar. Anzeige und «Automatisch einteilen» gelten nur dafür; bei geänderter Auswahl wird der Entwurf wie beim Zeitraum angepasst.
- «Automatisch einteilen» (und «Entwurf anpassen») geht nur mit 1 bis 5 ausgewählten Diensten. Bei «Alle» oder mehr als 5 ist der Knopf grau und gesperrt, Tooltip: «Wähle mindestens einen Dienst aus, maximal aber 5, um die Dienste automatisch zu planen.» Der Server prüft das ebenfalls.

## Dienstbörse (21.12.2026)
- «Meine Dienste» → «Ersatz suchen»: angefragt werden alle Personen des Dienstes mit Konto, die an dem Tag verfügbar sind (nicht abwesend, nicht «Nein», kein anderer Dienst am selben Tag, Dienst nicht pausiert). Die Höchstzahl pro Monat zählt nicht, weil die Übernahme freiwillig ist.
- Wer zuerst «Übernehmen» tippt, steht sofort im Plan. Bis dahin bleibt die anfragende Person eingeteilt. Keine Freigabe durch die Planung.
- Abtauschen: beim Übernehmen ankreuzbar, nur gegen einen eigenen künftigen Dienst der gleichen Art. Die anfragende Person gibt schon bei der Anfrage frei, an welchen Terminen sie einspringen würde (alle vorgewählt); darum braucht der Tausch keine zweite Bestätigung.
- Alles geschieht in der App. Mails sind kurz und informieren nur, mit Link: bei der Anfrage an alle Angefragten, nach der Übernahme an alle Angefragten und die anfragende Person. Sagen alle ab, bekommt die anfragende Person eine Mail. Sofort verschickt, nicht im Sammelmail.
- Wer den Dienstplan macht (`rota.write`), sieht in der Dienstbörse alle offenen und erledigten Anfragen und kann sie zurückziehen. Ändert die Planung die Einteilung selbst, verfällt die Anfrage.

## E-Mail-Testmodus
- Einschaltbar unter Administration → Einstellungen → E-Mail-Versand (nur Administratoren), Testadresse vorbelegt mit `postmaster@pfimi-sg.ch`.
- Nur Registrierung und E-Mail-Bestätigung gehen an die echte Adresse. Alles andere (Einladung, Anmeldehilfe, Rollenwechsel, Testmail) geht an die Testadresse, ohne CC/BCC, mit der eigentlichen Adresse im Betreff.
- Jede Mail wird als `.eml` abgelegt: `/temp/easychurch/mail/2026-12-14_083122_benutzername.eml` (Ordner änderbar mit `EASYCHURCH_MAIL_DIR`). Die Dateien enthalten auch Links zum Passwortsetzen.
- Neue Mails werden ohne weiteres Zutun umgeleitet; nur wer `MailTestMode::registration()` setzt, geht nach aussen.

## Plugins
- Ein Plugin ist eine eigene PHP-App mit eigenem Repository und eigener Datenbank. Es läuft in `plugins/<id>/` neben easychurch und erscheint unter `/apps/<id>` mit Kopf und Menü von easychurch (iframe, gleiche Domain). Beschreibung für Entwickler: `docs/plugins.md`.
- Installation unter Systemadministration → Plugins (Recht `admin.plugins`, sensibel) aus einem GitHub-Repository (neuestes Release, Tag oder Branch) oder aus einer ZIP-Datei. Kein `git clone` auf dem Server, kein Build-Schritt.
- Datenzugriff nur über die Plugin-API v1 mit Scopes `user:self`, `users:read`, `mail:send`. Jeder Scope wird bei der Installation einzeln bestätigt; neue Scopes einer neuen Version ebenfalls. Personendaten, Gruppen und sensible Felder sind nicht erreichbar.
- Rechte `plugin.<id>.<recht>` (mindestens `view`) erscheinen in der Matrix im Block «Plugins» und haben keinen Ausgangsstand: Erst wer ein Recht bekommt, sieht Menüpunkt und Link im Portal. Besucher (Registriert) sehen keine Plugins.
- Anmeldung im Plugin per Start-Ticket (JWT, 60 Sekunden, einmalig). Schlüssel und Geheimnis legt easychurch in `plugins/<id>/easychurch.key.php` ab; in der Datenbank nur Hash bzw. verschlüsselt. Nie angezeigt.
- Entfernen in zwei Stufen: Ausschalten (alles gesperrt, Daten bleiben) und Entfernen (Hook `uninstall`, Rechte, Einstellungen, Schlüssel weg; Ordner wahlweise nach `storage/app/plugin-backup/`).
- Der Updater von easychurch lässt `plugins/` und `plugin-data/` (Datenordner der Plugins ausserhalb des Webzugriffs) unangetastet.

## Menü: externe Seiten, Dateiablage, Plugins (19.12.2026)

- Reihenfolge im Hauptmenü: easychurch-Punkte, eigene Menüpunkte (Darstellung → Menü), Dateiablage (Synology), Plugins. Die beiden letzten mit Trennlinie. Seit 25.12.2026 frei wählbar, siehe «Menü per Ziehen zusammenstellen».
- Eigene Menüpunkte: Name, Symbol, sichtbar ab Stufe, Tabs (Name + Adresse), eingebettet im Rahmen. Gespeichert in den Einstellungen, ändern mit `admin.design`.
- Synology-Dienste sieht nur, wer sich schon per SSO angemeldet hat (`oidc_sub`). Name der Trennlinie einstellbar (Standard «Dateiablage»), Reihenfolge per Ziehen.

## Spezialrechte bei der Migration mit Leeren (20.12.2026)

- Spezialrechte (Rollen-Gruppen mit Basisrolle und Zusatzrechten) bleiben beim Leeren erhalten. Vor dem Leeren werden sie gemerkt, nach dem Einlesen der neuen Gruppe zugeordnet: zuerst über die kOOL-ID der Gruppe, sonst über den Namen (bei mehreren gleichen Namen über den Pfad «Obergruppe / Gruppe»).
- Was nicht eindeutig passt, bleibt in `people_role_rights_kept` (Klasse config) und erscheint unter Rollen & Rechte → Spezialrechte (Ampel orange) zum Zuweisen oder Verwerfen. Die nächste Migration versucht die Zuordnung erneut.

## Benutzer und Handänderungen bei der Migration (21.12.2026)

- Verknüpfungen Konto–Person werden vor dem Leeren gemerkt und danach wiederhergestellt: über die kOOL-ID, sonst über E-Mail und Name. Verknüpfte Personen, die nur in easychurch erfasst sind, werden mit Kontakten und Adressen wieder angelegt. Was nicht passt, steht in `core_user_links_kept` (Ampel orange bei «Benutzer»).
- Personen, Haushalte, Gruppen und Kleingruppen aus kOOL behalten beim Leeren ihre ID.
- Rollen-Gruppen, Teams und Moderatoren-Gruppen: Handänderungen gehen vor kOOL, mit und ohne Leeren (Kennzeichen «Team», inaktiv, Mitglieder hinzugefügt/entfernt, Leiter/Stellvertreter). Von Hand angelegte werden wieder angelegt. Mitglieder, die nur aus kOOL kamen und dort entfernt wurden, kommen nach dem Leeren nicht zurück.
- Austausch (Beiträge, Ideen, Tickets, private Unterhaltungen, Kanäle, Kategorien) und Spezialrechte bleiben beim Leeren. Drei Kästchen unter «Vorher alle Fachdaten leeren», standardmässig nicht angekreuzt, leeren sie zusätzlich (Konsole: `--clear=rights|chat|channels`). Kanäle leeren schliesst die Beiträge ein und stellt die drei Standardkanäle her.
- Bewusst nicht geschützt: von Hand geänderte Zuteilungen Team–Dienst, dort gilt kOOL.

## Hilfe für Anwender (20.12.2026)

- Fragezeichen oben rechts zwischen Hell/Dunkel und Benutzermenü öffnet die ganze Hilfe (`/help`) mit Suche; es springt zum Thema der aktuellen Seite.
- Kontexthilfe: blaues (i) beim Seitentitel (automatisch über die Route) und bei einzelnen Abschnitten (`<x-help topic="…" />`, z. B. in jeder Liste, «Automatisch einteilen», Kalender-Abo, Austausch-Kanäle). Klick zeigt das Thema in einem Fenster.
- Texte in `lang/de/help.php`: je Thema Einleitung und Fragen/Antworten aus Sicht der Anwender, «du», einfaches Deutsch. Ein Thema erscheint in der Hilfe nur, wenn die Person den Menüpunkt bzw. das Recht hat. Besucher (Registriert) sehen die Hilfe auch.

## Lizenz (20.12.2026)

- easychurch: PolyForm Noncommercial License 1.0.0 (`LICENSE`, Required Notice: Copyright René Zimmerli). Nicht-kommerzielle Nutzung frei, ausdrücklich auch für Kirchen und gemeinnützige Organisationen. Die Software kostet nichts; René verrechnet Dienstleistungen (z. B. Sorglos-Paket). Kommerzielle Nutzung durch Dritte nur mit eigener Lizenz.
- Gilt nicht als «Open Source» (OSI), sondern als «Quellcode offen». Versionen bis 0.8.8 hatten keine Lizenzdatei (nur «MIT» in composer.json).
- Plugin-SDK und Template-Repository: MIT. Plugins wählen ihre Lizenz selbst.
- Offen (Empfehlung): Beiträge von aussen nur mit Zustimmung (CLA), damit René weiter Lizenzen vergeben kann.

## Rückfragen und private Nachrichten (21.12.2026)

- Reservationen: «Gebucht von» (Name aus der Reservation, sonst Konto) sehen alle ab Stufe Mitglied, im Tooltip und in der Liste. Besucher sehen weder Zweck noch Namen.
- Rückfrage per Couvert bei jeder fremden Reservation in allen Ansichten (Monat, Woche, Plan, Liste), sichtbar beim Darüberfahren (Touch: immer), auch für Besucher. Sie geht an das Konto, das reserviert hat; gibt es keines (z. B. aus der Migration), an das Sekretariat (alle mit `reservations.manage`). Künftig gibt es keine anonymen Reservationen mehr.
- Die Rückfrage ist eine private Unterhaltung im Austausch («Privat», Tabellen `chat_private_*`): nur Beteiligte sehen sie, auch nicht die Administration. Archivieren siehe «Private Chats frei beginnen».
- Glocke oben rechts immer sichtbar (seit 22.12.2026); rote Zahl = Unterhaltungen mit ungelesenen Nachrichten. Ein Klick öffnet ein Fenster mit den ungelesenen Unterhaltungen oder «Keine neuen Meldungen».
- E-Mail: Sammelmail ohne Inhalt, spätestens nach der Zeit, die die Person im Profil wählt (5, 15, 30 Minuten, 1 oder 3 Stunden, Standard 1 Stunde; kein «sofort», bei 5 Minuten Warnung). Gelesenes löst kein Mail aus. Läuft über den Scheduler (`easychurch:notify-messages`, jede Minute).

## Tutorial beim ersten Login (21.12.2026)

- Beim ersten Login führt ein kurzes Tutorial durch das Portal: Kacheln, Menüpunkte mit Unterpunkten, Knöpfe oben rechts, Zahnrad. Es zeigt nur, was die Person selbst sieht (`App\Support\Tour`, Texte in `lang/de/tour.php`).
- Gemerkt pro Konto (`users.tour_seen`), auch beim Überspringen. Besucher bekommen es nach der Freischaltung einmal ganz. Mit angenommener Identität startet es nicht von selbst und wird nichts gemerkt.
- Nach dem Update bekommt es jedes Konto einmal, auch wer schon angemeldet war; mit «Fertig» oder «Überspringen» ist es weg. Alle starten es jederzeit nochmals über Hilfe → «Tutorial nochmals ausführen» (Knopf oben rechts).

## Portal: eine Kachel pro Menü-Abschnitt (21.12.2026)

- Plugins haben im Portal keine eigene Kachel mehr. Pro Abschnitt des Menüs (Darstellung → Menü, z. B. «Infrastruktur», «Evangelisation») gibt es eine Kachel; darin stehen die Plugins, eigenen Menüpunkte und Synology-Dienste des Abschnitts als Links. So bleibt das Portal auch mit vielen Plugins übersichtlich.
- Ohne Abschnitt: gesammelt in der Kachel «Weitere Apps». Sichtbarkeit wie im Menü; leere Abschnitte haben keine Kachel.
- Das Symbol bestimmt das Plugin (`menu.icon` in `plugin.json`); die Kachel zeigt das Symbol ihres ersten Eintrags.

## Gruppen-Hierarchie (21.12.2026)

- Gruppenbaum (Seite «Gruppen») und Gruppenfilter bei Personen: Die ganze Zeile klappt die Untergruppen auf, mit Anzahl Untergruppen und Pfeil. Zum Öffnen gibt es den Knopf «Öffnen», zum Filtern das Kästchen vor dem Namen. Zeilen ohne Untergruppen öffnen bzw. wählen direkt.
- Farben: jede Ebene eine Stufe schwächer, abgeleitet aus der Hauptfarbe unter Darstellung → Design (hell und dunkel). Die gewählte Gruppe ist grün. Im Gruppenfilter sind die Farben ruhiger und die Kästchen haben eine feine Linie von 1 px (Wunsch René, 22.12.2026).
- Gruppenfilter bei Personen: mehrere Gruppen wählbar, Personen aus mindestens einer davon. Jeder Reiter (Alle, Teams, Kleingruppen) hat seine eigene Auswahl; beim Wechsel gilt die des geöffneten Reiters, ohne Auswahl erscheinen alle Personen. Gemerkt pro Konto über die Sitzung hinaus (`users.group_picks`). «Filter entfernen» und das X am Filter-Knopf löschen nur den offenen Reiter (Wunsch René, 22.12.2026).
- Box «Mitarbeiter» über dem Gruppenfilter (`StaffRoles`): Mitarbeiter, Leiter, Leiter Stellvertreter (aus aktiven Teams) und Kleingruppenleiter (Leiter und Stellvertreter aktiver Kleingruppen). Mehrere Kästchen = mindestens eines trifft zu; zusammen mit einer Gruppe muss beides zutreffen. Gemerkt pro Konto wie die Gruppen. Gewöhnliche Gruppen haben keine offizielle Leitung, darum zählen sie hier nie; zu Leitertreffen werden nur Leiter und Stellvertreter von Teams eingeladen (René, 22.12.2026).
- Gruppenfilter: Nach jedem Namen öffnet ein kleines Symbol die Gruppe in einem neuen Tab. Auf der Gruppenseite heisst die Leitung «Gruppenleitung», bei Teams «Teamleitung», bei Kleingruppen weiterhin «Leitung» (Wunsch René, 22.12.2026).
- Alle Listen: Mit aktivem Filter steht rechts am Filter-Knopf ein rotes X «Alle Filter entfernen» (Wunsch René, 22.12.2026).

## Synology-Benutzer (21.12.2026)

- Löschen braucht eine volle DSM-Sitzung mit dem Handschlag der Anmeldeseite (`SynologyHandshake`), sonst meldet DSM 7 Fehler 105. Zum Lesen genügt die einfache Anmeldung.
- Benutzer-Seite mit zwei Tabs: «easychurch-Benutzer» und «Synology-Benutzer». Der zweite erscheint nur, wenn das SSO über eine Synology läuft. Zweck: alte Synology-Konten finden, die gelöscht werden können.
- Beide Listen haben eine Mehrfachauswahl (`bulk` in der `ListDefinition`). easychurch: sperren, entsperren, austragen. Synology: zur Anmeldung einladen, löschen (Wunsch René, 22.12.2026).
- Löschen auf der Synology nur durch Administratoren, immer mit Rückfrage-Seite. Geschützt sind die Gruppe «administrators», `admin`/`guest`, das DSM-Konto von easychurch und das eigene Konto. Lassen sich die Administratoren nicht bestimmen, wird nichts gelöscht.
- «Person in Datenbank»: verknüpftes Konto, sonst E-Mail und/oder Name; mehrdeutige Treffer ohne Person. Nur Anzeige, keine Verknüpfung.
- DSM kennt in der Benutzerliste kein letztes Login. Es kommt aus dem Verbindungsprotokoll der Synology und aus den SSO-Anmeldungen in easychurch (das spätere zählt). Einmal gelesene Logins bleiben gespeichert, auch wenn die Synology ihr Protokoll kürzt.
- Fehlt ein Login, zählt das jüngste Änderungsdatum im Home-Ordner (`SynologyHomes`), «Konto seit» ist das Erstellungsdatum des Ordners. Konten ohne Home-Ordner werden zum Löschen empfohlen, ausser es ist ein Login erfasst (Wunsch René, 22.12.2026). Gespeichert werden nur Zeitpunkte, keine Dateinamen.
- Dafür braucht es ein DSM-Administratorkonto ohne 2FA (Anmeldung & SSO, Passwort verschlüsselt gespeichert, nur über https).

## Handy-Menü mit «Mehr» (21.12.2026)

- Untere Leiste: die ersten sechs Punkte des Hauptmenüs direkt, ganz rechts «Mehr». Dort stehen alle übrigen Punkte der Seitenleiste mit denselben Abschnitten: Portal, eigene Menüpunkte, Synology-Dienste, Plugins, Verwaltung und Systemadministration (`Navigation::mobile()`). Kein seitliches Wischen, weil man sonst nicht sieht, dass es weitere Punkte gibt.
- «Admin» steht darum nicht mehr einzeln in der Leiste. Offene Aufgaben (Ampel) zeigt «Mehr» als Summe.
- Ohne weitere Punkte (z. B. Besucher) gibt es kein «Mehr».

## Profilbilder mit Gravatar (22.12.2026)

- Reihenfolge: eigenes Bild (hochgeladen unter «Mein Profil»), sonst Gravatar zur E-Mail-Adresse des Kontos, sonst Kreis mit Initialen. Anzeige immer über `App\Support\Avatar::html()` bzw. `forPerson()`, in Listen über `avatar` der `ListDefinition`.
- Gravatar fragt nur der Server, nie der Browser. Übermittelt wird nur der SHA-256-Hash der Adresse. Bilder werden 7 Tage zwischengespeichert, «kein Bild» einen Tag; ist Gravatar nicht erreichbar, 10 Minuten Pause.
- Nur für Konten: Für Personen ohne Konto wird nichts angefragt, weil sie dem nie zugestimmt haben und die Zugehörigkeit zur Gemeinde besonders schützenswert ist.
- Bilder liegen in `core_avatars` in der Datenbank, damit sie in der Sicherung sind. Eigene Bilder werden auf 256 × 256 neu gespeichert, ohne Aufnahmeort.

## Farben der Termingruppen (22.12.2026)

- Gespeichert bleibt die Grundfarbe, wie sie migriert oder gewählt wurde. Angezeigt werden zwei daraus berechnete Töne (`App\Support\ColorTone`), einer für das helle, einer für das dunkle Design. Es wird nichts zusätzlich gespeichert.
- Der Farbton bleibt, die Helligkeit wird angepasst: hell mit weisser Schrift (Kontrast mindestens 4.6), dunkel mit fast schwarzer Schrift (mindestens 6.5). Blasse Farben werden kräftiger.
- In Ansichten nie die Grundfarbe direkt verwenden, sondern `style="{{ ColorTone::css($farbe) }}"`; `--c` und `--c-ink` setzt `app.css`.

## Infrastruktur in der Administration (22.12.2026)

- Die Administration hat drei Abschnitte: Verwaltung, Infrastruktur, Systemadministration. «Räume» und «Material» sind zwei Menüpunkte unter Infrastruktur, nicht mehr ein Tab unter Inhalte. Die Unterscheidung steht in `reservations_resources.kind` (`room`/`material`), vorbelegt durch `ReservationsRepo::guessKind()`; das Recht ist dasselbe. Weitere Seiten zur Infrastruktur kommen in `Navigation::admin()` unter `infrastructure`.
- Rollen & Rechte haben dafür ein eigenes Thema «Infrastruktur». Das Recht heisst weiterhin `reservations.resources`; wer es hatte, behält es.
- Das Recht genügt allein: keine Stufe Mitarbeiter und kein zusätzlicher Menüpunkt nötig. So kann ein Team über Spezialrechte die Infrastruktur betreuen, ohne sonst etwas in der Administration zu sehen.
- Ansehen ohne Ändern bleibt wie bei der Systemadministration ab «Gemeindeleitung» (Menüpunkt in der Matrix).
- Reservationen bestätigen (`reservations.manage`) ist ein getrenntes Recht und nicht eingeschlossen.

## Räume als Haus, Raumseite (22.12.2026)

- Beim Reservieren und unter «Räume» stehen die Räume als Haus mit Stockwerken (`App\Modules\Reservations\House`). Das Geschoss steht am Raum, sonst gilt der Anfang der Raumnummer (U, E, O). Material steht getrennt darunter.
- Die aus kOOL übernommene Gruppe «Raum» heisst «Räume».
- Räume und Material haben je eine Seite (`App\Modules\Reservations\Rooms`), sichtbar ab Stufe Mitglied, nicht für Besucher. Verantwortlich ist immer eine Person, mit oder ohne Stellvertretung, oder eine Gruppe bzw. ein Team; beim Erfassen Pflicht, sonst Aufgabe in der Ampel. Beschreibung, Raumordnung und Pläne pflegen auch die Verantwortlichen.
- Verwaltung: Kacheln (Räume nach Stockwerk, Material nach Gruppe) und Liste. Erfasst wird auf einer eigenen Seite, geändert auf der Seite des Raums.
- E-Mail an die Verantwortlichen erst, wenn eine Buchung gültig ist, und wenn eine gültige wegfällt. Jede verantwortliche Person schaltet das selber ein oder aus (vorgewählt: ein).
- Dateien liegen als Base64 in der Datenbank, damit sie in der Sicherung sind. Verantwortliche, Dateien, Geschoss, Plätze und Beschreibung überleben eine erneute kOOL-Migration.

## Reservation für Gemeinde, Gruppe oder privat (22.12.2026)

- Beim Erfassen wird gewählt: «Gemeinde» (vorgewählt) oder «Privat», danach freiwillig Gruppe, Team oder Kleingruppe, dann der Zweck. Bei «Privat» gibt es keine Gruppe.
- Zur Auswahl stehen die eigenen Gruppen (Mitglied oder Leitung); wer Reservationen oder Gruppen verwaltet oder Personen ansehen darf, wählt aus allen.
- «Gebucht von» (Name, E-Mail, Telefon) kommt immer aus dem angemeldeten Konto und ist nicht änderbar; nur eine fehlende Telefonnummer kann man eintragen. Neue Reservationen sind damit immer mit einem Konto verknüpft.
- Für andere buchen (Recht `reservations.behalf`, Wunsch René 22.12.2026): standardmässig ab Gemeindeleitung, also auch Angestellte und Administration; für weitere Teams (z. B. Infrastruktur) als Spezialrecht vergebbar. Gebucht hat dann die gewählte Person (`booked_by_person_id`): «Meine» und Rückfragen gelten für sie. Wer es eingetippt hat, bleibt in `created_by` und ist für das Sekretariat als «Eingetragen von» sichtbar.
- Monat, Woche, Plan und Liste: «Alle», «Meine» (selber gebucht) und «Meine Gruppen» (für eigene Gruppen, Teams, Kleingruppen gebucht). Aus kOOL eingelesene Reservationen ohne Konto zählen zu «Meine», wenn die bestätigte E-Mail-Adresse übereinstimmt.
- Gruppe und «Privat» sehen alle ab Stufe Mitglied, Besucher nicht. Ältere und aus kOOL eingelesene Reservationen bleiben ohne Angabe.

## Private Chats frei beginnen (22.12.2026)

- Unter Austausch → «Privat» → «Neuer Chat» beginnt man einen Chat mit einer oder mehreren Personen (höchstens 20), ähnlich wie in Microsoft Teams. Das Thema ist freiwillig; ohne Thema heisst der Chat wie die Beteiligten.
- Ein zweiter Chat mit derselben einzelnen Person ohne Thema führt den bestehenden weiter.
- Von René am 22.12. bestätigt: Beginnen darf, wer das Recht `chat.use` hat (Standard ab Mitglied). Zur Auswahl stehen Konten ab Mitglied, ohne gesperrte und nie benutzte. Gäste beginnen keine freien Chats und erscheinen nicht in der Auswahl; Rückfragen zu Reservationen können sie weiterhin stellen und beantworten.
- Jeder Chat lässt sich umbenennen, von allen Beteiligten und für alle. Der Verlauf zeigt, wer umbenannt oder jemanden hinzugefügt hat (`chat_private_messages.event`, zählt nicht als neue Nachricht).
- «Archivieren» ersetzt «Erledigt» und gilt nur für die Person selbst (`chat_private_members.archived_at`). Eine neue Nachricht holt den Chat bei allen zurück. Bisher erledigte Unterhaltungen sind nach dem Update bei allen Beteiligten im Archiv.
- Mit @ holt man weitere Personen in einen Chat. Sie sehen ihn ab dieser Nachricht, nicht den früheren Verlauf (`visible_from`), weil die anderen unter sich geschrieben haben. Gäste können niemanden hinzufügen.
- Private Chats bleiben bei einer erneuten kOOL-Migration vollständig erhalten, auch mit Leeren: Beteiligte, Namen, Archiv, Verlauf und Verweise mit #. Ausnahme: Kästchen «Beiträge» oder «Kanäle» angekreuzt. Verweise auf Gruppen, die es danach nicht mehr gibt, zeigen nur noch den Namen.
- Mit # verlinkt man Teams, Gruppen, Kleingruppen, Räume und Material, in privaten Chats, Kanälen, Ideen und Tickets (`App\Support\ChatRefs`). Bei Räumen ist es der einzelne Raum, auch ein nicht buchbarer, nie die Buchungseinheit. Es ist nur ein Link, niemand wird benachrichtigt. Vorgeschlagen wird nur, was die schreibende Person selbst ansehen darf oder worin sie Mitglied ist. Wer beim Lesen keinen Zugang hat, sieht den Namen ohne Link.

## Räume und Buchungseinheiten (22.12.2026)

- Wunsch René: Manche Räume kann man wegen des Gebäudes nur zusammen buchen, andere gar nicht; Raumordnung und Verantwortliche gehören aber zu jedem einzelnen Raum. Die Räume sind später auch die Grundlage für das Zutrittssystem.
- **Raum** = `reservations_rooms` (Administration → Räume). **Buchungseinheit** = `reservations_resources` mit `kind = room` (Administration → Buchungseinheiten), besteht aus einem oder mehreren Räumen (`reservations_resource_rooms`). Regeln in `App\Modules\Reservations\Units`. Material bleibt, wie es ist.
- Reservationen, Kalender und kOOL-Migration hängen weiter an der Buchungseinheit. Räume und Zuordnung überleben die Migration; neue Einträge aus kOOL werden beim Einlesen aufgeteilt.
- René (25.12.2026): Die Raumverwaltung wird beim Leeren vor einer Migration nie gelöscht. Buchungseinheiten, Material und Gruppen sind darum in `config/tables.php` keine Fachdaten mehr. Die Migration legt fehlende an und aktualisiert bei bestehenden Name, Farbe, Gruppe und Reihenfolge. Aktiv/deaktiviert, Art, Geschoss, Plätze und Beschreibung setzt sie nur beim Anlegen. Was in kOOL fehlt, bleibt stehen. Reservationen werden weiterhin geleert und neu eingelesen.
- Aufteilen: Steht jeder Raum mit eigenem Namen da («E1a Grosser Saal und E1b Foyer»), gilt dieser. Bei «O01+4 Cafeteria/Küche» entstehen nur «O01» und «O04»; den Namen ergänzt René (Aufgabe in der Ampel). Gleiche Raumnummer = derselbe Raum. Der erste Raum bekommt die ID der Buchungseinheit, damit bestehende Links und Angaben gültig bleiben.
- Kommt ein Raum in zwei Buchungseinheiten vor, schliessen sie sich zur gleichen Zeit aus (beim Reservieren, bei der Belegungsanzeige und beim Bestätigen).
- E-Mail bei einer Buchung: an die Verantwortlichen aller Räume der Einheit, pro Person eine.
- Ein Raum lässt sich erst löschen, wenn er in keiner aktiven Buchungseinheit steckt.

## Begrenzung der Anfragen (22.12.2026)

- `throttle:Anzahl,Minuten` zählt pro Person und Route (`App\Http\Middleware\ThrottlePerRoute`), nicht wie bei Laravel üblich über alle Routen zusammen. Sonst verbraucht die Suche beim Tippen das Limit zum Senden.
- Ist das Limit beim Absenden eines Formulars erreicht, geht es zurück zum Formular mit dem eingegebenen Text und einer Meldung mit der Wartezeit.

## Schliessgruppen (22.12.2026)

- Wunsch René: In easychurch steht, welche Gruppen und Teams auf welche Schliessgruppen des Schliesssystems berechtigt sind. **Schliessgruppe** = `access_groups`, **Berechtigung** = `access_group_grants` (Administration → Infrastruktur → Schliessgruppen und auf der Seite der Gruppe). Regeln in `App\Modules\Access\AccessGroups`. Es ist eine Zuordnung n:m. Kleingruppen gehören nicht dazu.
- easychurch hält nur fest, wer berechtigt ist (`AccessGroups::people()`). Karten und Schlösser bleiben beim Schliesssystem; die Verbindung dorthin ist nicht Teil davon.
- Es gelten die direkten Mitglieder; Untergruppen nur, wenn es bei der Berechtigung so gewählt ist. Inaktive Gruppen, gelöschte und ehemalige Personen zählen nicht.
- Ändern mit `reservations.resources`. Namen der berechtigten Personen nur mit `people.read`, sonst die Anzahl.
- **Zuordnungsdatei** «Team;Schliessgruppe»: Die echte Datei einer Gemeinde gehört nicht ins Repository (sie zeigt, wer welche Türen öffnet), nur ein Beispiel mit erfundenen Namen (`resources/examples/schliessgruppen.csv`). Sie wird einmal hochgeladen; gespeichert werden die gelesenen Paare in der Datenbank, nicht die Datei.
- Paare ohne passende Gruppe warten (`group_id` leer) und werden nach jeder kOOL-Migration erneut gesucht, unabhängig von Gross- und Kleinschreibung, Leerzeichen und Bindestrichen. Gibt es mehrere, geht das Team vor; bleibt es mehrdeutig, ist es eine Aufgabe in der Ampel. Der kOOL-Name «HK-Leiter» meint die Gruppe «Kleingruppen-Leiter».
- Die Migration ergänzt nur, was wartet. Von Hand Entferntes kommt nicht zurück. Die Tabellen überleben auch das Leeren; berechtigte Gruppen werden wie Teams samt Handänderungen gerettet (`RoleRightsKeeper`).

## Schnittstelle für Plugins zum Schliesssystem (23.12.2026)

- `GET /api/plugin/v1/access` mit dem neuen Scope `access:read` gibt Schliessgruppen, berechtigte Personen und deren Schlüssel heraus (`AccessExport`), gemeinsam für die Plugins Glutz und XLOCK. easychurch entscheidet, wer berechtigt ist; das Plugin gibt es ans Schliesssystem weiter.
- Es ist der einzige Scope mit Personendaten. Er wird wie alle bei der Installation einzeln bestätigt, jeder Aufruf steht im Protokoll.
- Alles in einer Antwort, damit ein Plugin nie mit einem halben Stand jemanden entfernt. `waiting` je Schliessgruppe sagt, dass ein Team noch fehlt.
- Zurückgestellt: Kartennummer je Ausgabe in der Schlüsselverwaltung.
- Name des Schlüssels im Schliesssystem (25.12.2026, Wunsch René): eine Schablone für alle Systeme, zentral unter Infrastruktur → Schlüsselverwaltung, Tab «Namenschablone», statt in jedem Plugin (`KeyName`, Einstellung `keys.name_template`, ab Werk `{Nachname}, {Vorname}`, dazu freier Zusatz). Zusammen mit der Nummer wird danach abgeglichen. Plugins bekommen den fertigen Namen als `key_name`. Die Listen zeigen ihn beim Schlüssel, damit sie sich mit dem Schliesssystem vergleichen lassen. «Schliessgruppen» steht eingerückt unter «Schlüsselverwaltung».
- Schlüssel = Name + Nummer (26.12.2026, Wunsch René): easychurch speichert zu jeder ausgegebenen Nummer den Namen nach der Schablone (`keys_assignments.key_name`), auch ohne Plugin, und rechnet ihn neu, wenn Schablone oder Person ändern (`Keys::refreshNames()`). XLOCK und Glutz gleichen ihre Schlüssel gegen diese Einträge ab und ändern keine Namen.

## Private Plugins (23.12.2026)

- Wunsch René: Private Plugins der eigenen Organisation erscheinen in der Liste «Offizielle Plugins» (Vermerk «nicht veröffentlicht»), wenn der Token aus der `.env` sie lesen darf.
- Der Token kommt nur aus der `.env` und wird bei «Neu prüfen» still mitbenutzt. Den Tab zum Eintragen aus 0.19.0 gibt es nicht mehr; ein dort gespeicherter Token wird beim nächsten Prüfen gelöscht.
- Zuerst sucht easychurch ohne Token (öffentliche Plugins), danach mit Token (private). Sieht der Token kein privates Repository der Organisation oder darf er den Inhalt nicht lesen, steht das auf der Seite.
- Ein abgelaufener Token blockiert die öffentlichen Plugins nicht: easychurch fragt dann ohne Token und zeigt den Fehler an.

## Danger Zone (22.12.2026)

- Wunsch René: Anmeldung & SSO, Import & Export, Migration und Werkreset stehen unter System nicht mehr als einzelne Tabs, sondern als Untertabs im roten Tab «Danger Zone» (`Navigation::systemSections()`). Adressen, Rechte und Menüpunkte in der Matrix bleiben gleich.

## Schlüsselverwaltung (22.12.2026)

- Wunsch René: Schlüssel stehen nicht mehr als Freitext bei der Person, sondern in der Schlüsselverwaltung und sind den Personen zugewiesen. **Schlüssel** = `keys_keys` (Administration → Infrastruktur → Schlüsselverwaltung), **Ausgabe** = `keys_assignments` (Hauptmenü, Abschnitt «Infrastruktur» → Schlüssel). Regeln in `App\Modules\Keys\Keys`.
- Gibt es unter Darstellung → Menü schon einen Abschnitt «Infrastruktur», steht «Schlüssel» dort zuoberst, sonst bringt der Menüpunkt den Abschnitt mit.
- Rechte: `keys.view` (ansehen, ab Gemeindeleitung) und `keys.assign` (ausgeben und zurücknehmen, ab Angestellte) ersetzen das Feldrecht «Schlüssel»; beim Update übernommen von allen, die das Feld sahen bzw. ändern konnten. `reservations.resources` schliesst beide ein.
- Freitexte (beim Update, aus kOOL `givenkeys`, aus dem Import) werden bei Komma, Strichpunkt, `|`, Zeilenumbruch und « / » getrennt; «A 12» und «a12» sind derselbe Schlüssel. Der ursprüngliche Text bleibt in `source_text`, die Spalte `people_persons.key_codes` gibt es nicht mehr.
- Die kOOL-Migration ergänzt nur. Umbenannte, zusammengelegte und gelöschte Schlüssel merkt sich `keys_aliases`. Ausgaben, die nur aus kOOL stammen (`origin = kool`), fallen weg, wenn sie dort nicht mehr stehen; von Hand Erfasstes nie. Die Tabellen überleben auch das Leeren.
- Auch gelöschte Personen behalten ihre Schlüssel in der Liste. Bei ehemaligen und gelöschten Personen ist das eine Aufgabe in der Ampel.
- Ansicht pro Person (27.12.2026, Wunsch René): eine Zeile je Person zum Aufklappen (`keys.people`), umschaltbar auf Karten; im Menü «Schlüssel» und in der Schlüsselverwaltung als Tab «Personen». Die bisherige Liste mit einer Zeile je Ausgabe bleibt als Tab «Einzelne Schlüssel» (`/keys/issued`). Aufklappen und Karten sind Teil von `<x-list-view>` (`details` und `cards` an der `ListDefinition`), die gewählte Darstellung wird in der Ansicht mitgespeichert.
- Personen stehen als «Vorname Nachname» (Wunsch René 27.12.2026); den Namen nach der Schablone trägt der Primärschlüssel, dazu seine Nummer. Zweitschlüssel zeigen die Nummer.
- Primärschlüssel = zuerst eingetragener Schlüssel der Person, alle weiteren sind Zweitschlüssel. Von Hand umstellen setzt `keys_assignments.is_primary`; gibt die Person ihn zurück, rückt der nächste nach (`KeysLists::PRIMARY`). Plugins zum Schliesssystem sehen ihn an `keys[].primary` (Plugin-API).
- Abweichende Namen im Schliesssystem (27.12.2026, Entscheid René, löst «nie Namen ändern» vom 26.12. ab): Die Plugins schlagen nur vor. Stimmt die Nummer, empfehlen sie das Umbenennen. Ist die Nummer eine andere, lässt sich der Schlüssel umbenennen und der Person als Zweit- oder Drittschlüssel zuweisen (`POST /api/plugin/v1/keys`, Scope `keys:assign`); dafür braucht die bestätigende Person das Recht, Schlüssel auszugeben.

## Raumsymbole (23.12.2026)

- Wunsch René: Statt überall das gleiche Haus zeigt jede Kachel und der Kopf der Raumseite ein Symbol in der Form des Raums. Gezeichnet wird ausserhalb des Programms (Phase 2: eigenes Plugin zum Zeichnen der Pläne, mit Export und Import für andere Planungsprogramme).
- Das Symbol liegt als Art «icon» bei den Dateien des Raums, ohne neue Tabelle. Vom SVG bleiben nur Formen und Masse, die Farbe kommt vom Raum (`App\Modules\Reservations\RoomIcon`). Auf der Kachel hat es Vorrang vor dem Foto aus der Raumordnung.
- Hochladen einzeln auf der Raumseite oder für viele Räume zusammen mit den Plänen: Die Raumnummer am Anfang des Dateinamens bestimmt den Raum.
- Die echten Pläne mit Türen und Schliesspunkten gehören nicht ins öffentliche Repository.

## Rechte und Konten (24.12.2026)

- Niemand vergibt über Gruppen mehr Rechte, als er selbst hat (`App\Support\RightsGuard`). In Gruppen, die als Rolle markiert sind, nimmt nur auf, wer `people.groups.roles` hat; alle anderen schlagen vor. Dasselbe gilt, wenn die Mitgliedschaft über die Regeln der Standardrollen eine höhere Stufe gäbe als die eigene.
- Eine Registrierung wird nur bis Stufe «Mitarbeiter» von selbst verknüpft. Ab «Leiter», bei Rechten aus einer Rolle und bei einer Adresse, die eine Gruppenleitung in den letzten 30 Tagen eingetragen hat, prüft das Sekretariat.
- SSO übernimmt ein vorhandenes Konto mit Passwort oder aus der Registrierung nur bei gleicher E-Mail-Adresse. Danach gilt nur noch das SSO: Das alte Passwort und offene Sitzungen werden entfernt.
- `composer audit` läuft bei jedem Push und vor jedem Release. Zusätzlich prüft der Workflow «Bibliotheken» täglich main und die veröffentlichten Versionen von easychurch, Kontaktkarten und Beamer (dort Bootstrap). Bei einem Fund schlägt er fehl; er eröffnet bewusst kein öffentliches Issue.
- Jede Installation vergleicht täglich (04:30, geplante Aufgabe) ihre eigenen Bibliotheken und jene der Plugins mit den Meldungen von Packagist. Ein Fund erscheint rot in der Ampel bei System → Sicherheitsprüfung. Übertragen werden nur Paketnamen.
- Dieselbe Grenze gilt für Spezialrollen, die Stufe einer Person und das Verknüpfen von Konten: Ausser Administratoren ändert niemand den eigenen Zugang oder gibt mehr Rechte, als er selbst hat.

## Anmeldung und Browser-Schutz (24.12.2026)

- Fehlversuche bei der Anmeldung zählen pro Benutzername mit Adresse (5), pro Benutzername (15) und pro Adresse (50). Danach wächst die Wartezeit bis 15 Minuten (`App\Support\LoginGuard`). Ein Browser, in dem man sich schon angemeldet hat, zählt für sich: So sperrt niemand den Administrator von aussen aus.
- Zweiter Faktor (Code aus einer App, `App\Support\TwoFactor`) für Konten mit Passwort, freiwillig. Beim eingebauten Administrator erinnert eine orange Aufgabe daran. Bei SSO prüft der Anbieter. Verlorenes Handy: Notfallcode, sonst Administrator, sonst neues Passwort über die `.env`.
- Hinter einem Reverse Proxy: Beginnt `APP_URL` mit https, gelten Aufrufe dieses Servernamens als verschlüsselt. `TRUSTED_PROXIES` sagt, wem die Angabe der Besucher-Adresse geglaubt wird; Server- und Pfadangaben nie.
- Skripte laufen nur aus eigenen Dateien oder mit dem Einmalwert der Anfrage (Content-Security-Policy). In Vorlagen darum keine Attribute wie `onclick`, sondern `data-confirm`, `data-autosubmit`, `data-print`; `<script>` in Blade bekommt den Einmalwert von selbst. Ein Test prüft das.
- HTML aus Eingaben wird mit `App\Support\SafeHtml` neu aufgebaut, beim Speichern und beim Anzeigen.
- Im Betrieb geht der Link zum Passwort nach einer Registrierung immer per E-Mail.

## Sicherheitsprüfung (24.12.2026)

- Wunsch René: Die Sicherheits-Checkliste ist keine Datei im Repository, sondern ein Tab unter System (`App\Support\Security`). Ein Teil prüft sich selbst, den Rest bestätigt jemand mit einem Kästchen; Name und Datum werden gespeichert.
- Was easychurch nicht zuverlässig herausfindet, heisst «nicht prüfbar», nie «in Ordnung». Bei den Ports gilt als Gegenprobe, dass easychurch selbst von aussen erreichbar ist.
- Die Seite nennt Schwachstellen der eigenen Installation. Darum braucht auch das Ansehen das Recht `admin.system`, und die Ergebnisse stehen nicht im Protokoll.
- Fremde Dienste (portchecker.io, Shodan InternetDB) nur auf Knopfdruck, nur für die Adresse aus `APP_URL`, höchstens einmal pro Minute.
- Synology: gleiches DSM-Konto wie «Synology-Benutzer», nur lesende Aufrufe. Beantwortet DSM einen Punkt, verschwindet er aus der Liste zum Bestätigen.
- Kommt eine Bibliothek oder ein Plugin dazu, `PhpFunctions` nachführen und die Tests mit der Sperrliste laufen lassen: `php -d disable_functions=… vendor/bin/phpunit`. `InstallerFilesTest` braucht dabei selbst `exec` und schlägt fehl.

## Geplante Aufgaben (25.12.2026)

- Wunsch René: Ein Tab unter System zeigt, was periodisch im Hintergrund läuft und ob der Anstoss von aussen wirklich kommt. Name «Geplante Aufgaben», wie im Aufgabenplaner der Synology.
- Alle Aufgaben stehen in `App\Support\ScheduledTasks::TASKS`, nicht mehr in `routes/console.php`. Der Anstoss kommt über eine geheime Adresse oder wie bisher mit `schedule:run`; laufen beide, führt nur einer die Aufgabe aus.
- Fällig ist, was seinen Zeitpunkt überschritten hat. So gehen Aufgaben nicht verloren, wenn der Anstoss selten kommt oder der Server aus war.
- Die Aufgaben laufen im selben Prozess, `proc_open` braucht es dafür nicht mehr.
- Ampel je Karte (Wunsch René 26.12.2026): ohne Anstoss sind alle Karten rot, sobald eine Aufgabe läuft, wird sie grün. Rot auch bei Fehler oder überfällig, orange bei zu seltenem Anstoss, ohne Farbe bis zum ersten Lauf.
- Benutzer im Aufgabenplaner (26.12.2026): DSM bietet `http` nicht zur Auswahl an. Mit der Adresse genügt das eigene Konto, mit dem Befehl `root` samt `sudo -u http`.
- Ampel: rot, wenn der Anstoss über 60 Minuten ausbleibt; orange, wenn er seltener als alle 15 Minuten kommt oder eine Aufgabe fehlschlägt.
- Ansehen wie die übrigen Seiten des Systems. Adresse, Meldungen und «Jetzt ausführen» nur mit dem Recht `admin.system`.
- Plugins melden ihre Aufgaben im Manifest an (`tasks`). easychurch stösst sie an wie einen Hook (signierter Aufruf) und zeigt sie im eigenen Abschnitt; Fehler zählen in der Ampel. Kein eigener Eintrag im Aufgabenplaner mehr.
- `on_time_only` für Aufgaben, die zur falschen Zeit schaden (Projektoren ausschalten): kein Nachholen nach mehr als 30 Minuten, kein «Jetzt ausführen».
- Plugins ohne `tasks`, aber mit `cron….php`, erscheinen als «nicht überwacht».

## Menü per Ziehen zusammenstellen (25.12.2026)

- Wunsch René: Unter Darstellung → Menü sieht man das ganze Hauptmenü als Abschnitte nebeneinander und zieht die Punkte an ihren Platz, auch jene von easychurch und die Synology-Dienste. Löst die Auswahllisten je Plugin und Menüpunkt vom 19./22.12. ab.
- Menüpunkte lassen sich einem anderen unterordnen (eine Ebene), z. B. «Glutz eAccess» und «XLOCK» unter «Schlüssel». Im Menü sind sie zugeklappt, bis man den Pfeil oder den Hauptpunkt anklickt.
- Die Rechte bleiben davon unberührt. Sieht jemand den Hauptpunkt nicht, steht der untergeordnete als normaler Punkt im Abschnitt.
- «Portal» bleibt immer zuoberst. Neue Punkte ohne gewählten Platz kommen ans Ende ihres Abschnitts; nichts geht verloren.
- Beim Plugin selbst gibt es die Karte «Platz im Menü» (gleiches Recht `admin.design`).
- Im Portal behalten Personen, Termine usw. ihre eigene Kachel, egal wo sie im Menü stehen. Was ihnen untergeordnet ist, erscheint als Link auf dieser Kachel.
- Technisch: `CustomMenu::arrange()` ordnet, gespeichert in `menu.order`, `menu.places`, `menu.parents`.
