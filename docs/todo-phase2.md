# Todo Phase 2

Themen, die bewusst zurückgestellt wurden. Stand: 25.12.2026. Neue Punkte hier ergänzen, erledigte abhaken.

## Fehlende Funktionen nach Priorität
Ergebnis aus dem Vergleich mit anderer Kirchensoftware vom 25.12.2026. Die Prioritäten sind ein Vorschlag, René legt sie fest.

### Priorität 1: als Nächstes bauen
- [ ] Online-Anmeldung und Formulare: Anlässe und Kurse mit Anmeldung ohne Konto, eigene Felder, Platzzahl, Warteliste, Bestätigung per E-Mail
- [ ] Dienstplan per E-Mail versenden, mit Erinnerung vor dem Dienst (Einzelheiten unter «Dienstplan»)
- [ ] Präsenzlisten für Gruppen und Anlässe, mit Auswertung
- [ ] Newsletter an Gruppen und Interessierte, mit An- und Abmeldung

### Priorität 2: danach
- [ ] Raumanfrage von aussen ohne Konto (baut auf den Formularen auf)
- [ ] Ablaufplan für Gottesdienste mit Zeiten und Zuständigen
- [ ] Rechnungen mit QR-Zahlteil, zum Beispiel für Raumvermietung und Kurse (hängt mit den privaten Preisen pro Raum zusammen)
- [ ] Spenden erfassen und Spendenbescheinigungen erstellen
- [ ] Serienbriefe und Etiketten aus der Personenliste
- [ ] App fürs Handy: easychurch auf dem Startbildschirm, mit Benachrichtigungen

### Priorität 3: später oder als Plugin
- [ ] Check-in mit Namensetikett, vor allem für Kinder (baut auf den Präsenzlisten auf)
- [ ] Liederdatenbank (baut auf dem Ablaufplan auf)
- [ ] Termine und Anmeldungen in der Website der Gemeinde anzeigen
- [ ] Info-Bildschirm mit den Anlässen des Tages
- [ ] SMS-Versand
- [ ] Kollektenplan
- [ ] Taufe, Trauung und Abdankung als Register (heute nur Taufdatum)
- [ ] Dokumente in easychurch ablegen (heute über die Synology)
- [ ] Daten für Gemeindeblatt oder Kirchenzeitung ausgeben
- [ ] Arbeitszeit erfassen
- [ ] Türen, Heizung und weitere Anlagen steuern (Türen: siehe Schliesssystem unter «Allgemein»; Beamer und Audio gibt es als Plugin)

### Eher nicht (Vorschlag)
- [ ] Import aus dem Einwohnerregister und Stimmregister: für Landeskirchen gedacht
- [ ] Buchhaltung: besser ein eigenes Programm, easychurch liefert höchstens die Daten
- [ ] KI-Hilfe: zuerst Nutzen und Datenschutz klären

## Dienstplan (aus kOOL, siehe https://kool.help/module/dienstplan)
- [ ] E-Mail-Versand (Dienstplan versenden, Erinnerung an Dienstleiter, Vorinformation mit Platzhaltern wie TEAM_EVENTS, CONSENSUS_LINK, ABSENCE_LINK, ICAL_LINK) – braucht Mailversand in easychurch
- [ ] PDF-Export «Tabelle: Dienste / Termine» (Schriftgrösse, Termingruppen einfärben, Namensformat)
- [x] Excel-Export des Dienstplans (Dienstplan → Liste) – erledigt, geprüft 25.12.2026
- [ ] Dienstwochen (Dienste, die eine ganze Woche gelten; Start-Wochentag; Anzeige im Terminkalender)
- [ ] Amtstage (Dienste pro Wochentag statt pro Anlass; Erfassung pro Kalenderwoche)
- [ ] Einteilungsstatistik pro Helfer (vergangene und künftige Einsätze beim Einteilen anzeigen; auch im Personen-Detail)
- [ ] Auswahl der angezeigten Felder pro Termin (Einteilen-Ansicht und Konsensus; pro Benutzer bzw. global)
- [ ] Konsensus ohne Anmeldung per persönlichem Link (CONSENSUS_LINK), fortlaufender Konsensus, Filter in der Konsensus-Ansicht
- [ ] Absenzen ohne Anmeldung per persönlichem Link (ABSENCE_LINK)
- [ ] Termine pro Anlass sperren/entsperren (Schloss) nach Versand des definitiven Plans
- [ ] QR-Code für die iCal-Links
- [ ] Dienste-Vorlagen (Leute-Filter «Dienstplan-Einteilung») und Dienste als Spalten in der Terminliste
- [ ] Leiter-/Mitarbeiter-Rollen pro Dienst auswerten (Versand nur an Leiter bzw. Mitarbeiter)

## Allgemein
- [x] SSO-Login (OIDC, Authorization Code mit PKCE) – erledigt 21.11.2026
- [ ] SSO: Signatur des ID-Tokens über JWKS prüfen (heute Prüfung von iss/aud/exp/nonce, Token direkt vom Token-Endpunkt über TLS)
- [ ] SSO: Abmelden auch beim Anbieter (end_session), Gruppen-Abgleich ohne Neuanmeldung, Test gegen den echten Synology SSO Server
- [ ] Rechte (Berechtigungen) gemeinsam überprüfen
- [x] Kleingruppen: Wochentag, Zeit und Ort als eigene filterbare Felder – erledigt, geprüft 25.12.2026
- [ ] Mitglieder der kOOL-Kleingruppen (in kOOL nicht verknüpft)
- [ ] Personen: «Kurse & Lager», «Newsletter» (siehe Online-Anmeldung und Newsletter unter Priorität 1)
- [x] Systemseite: Updates und Jobs (Tab «Geplante Aufgaben») – erledigt 25.12.2026
- [x] GitHub-Remote einrichten – erledigt, heute `easychurch-ch/easychurch`
- [ ] Erstes echtes Deployment (Server-Datenbank verwenden)
- [ ] Zutrittssystem auf Grundlage der Räume (`reservations_rooms`), Wunsch René 22.12. für später
- [ ] Schliesssystem, zwei Plugins (Wunsch René 22.12.): zuerst Glutz eAccess (Türen, pflegt dort die Mitglieder der Gruppen), dann XLOCK (Möbelschlösser, rechnet Gruppe → Schlösser → Karten selber um). Schliessgruppen heissen in beiden gleich wie in easychurch. Die Plugin-Schnittstelle dafür gibt es seit 0.18.0 (Scope `access:read`)
- [ ] Schlüssel: festhalten, welche Räume ein Schlüssel öffnet; «Meine Schlüssel» für alle im Profil
- [ ] Plugin zum Zeichnen der Raumpläne: Pläne als bearbeitbare Räume, Export und Import für Open-Source-Planungsprogramme (René 23.12.)
- [ ] Private Preise pro Raum mit Preisberechnung (Entscheid Grundfunktion oder Plugin offen, René 22.12.)
- [ ] Reservationen: Liste mit Raum-Auswahl in der rechten Leiste prüfen
- [x] Kein anonymer Zugriff, E-Mail-Bestätigung, Besucher/Mitglied/Mitarbeiter/Leiter/Angestellte/Gemeindeleitung aus der Person – erledigt 21.11.2026
- [ ] Stufen konkret ausbauen: heute sehen Besucher nur Kalender und Raumreservierung, Mitglied bis Gemeindeleitung gleich viel wie bisher (Mitarbeiter ab «staff»); Unterschiede pro Stufe festlegen
- [ ] Zusatzrechte für Teammitarbeiter, Teamleiter (mit/ohne Dienst), Kleingruppenleiter (aus Gruppenrollen ableiten)
- [ ] Registrierformular («Registrieren») und Freischalten mit vorläufigem Passwort überdenken: Konten kommen jetzt per SSO; Besucher ohne Synology-Konto brauchen einen anderen Weg
- [ ] E-Mail-Versand einrichten (SMTP in .env): Bestätigungs-E-Mail und Hilfe-Mail gehen sonst nur ins Log
- [x] Master-Matrix der Freischaltstufen (Rechte, Menüpunkte, Personenfelder) unter Rollen & Rechte; Rollen aus Gruppen/Teams, kumulativ – erledigt 24.11.2026
- [ ] Matrix erweitern: Felder von Kontakten, Adressen, Haushalten und Zusatzfeldern; Kleingruppen als Rollengeber

- Kleingruppen aus kOOL: Leiter (smallgroups «:L») werden übernommen, Mitglieder («:M») nicht (nie gepflegt). Noch nicht migriert: Foto, Termingruppe (eventGroupID), E-Mail-Alias (mailing_alias).
- Leitung einer Gruppe: Ansicht der Mitglieder in Listen (Personenliste nur eigene Gruppen) und Mail an das Sekretariat bei neuen Aufnahme-Vorschlägen.
- [ ] Rollen und Dateifreigaben pro Team oder Dienst in der Synology einrichten (Gruppe/Rolle und Fileshare je Team bzw. Dienst, aus easychurch heraus). Noch nicht angegangen; die SSO-Gruppen der Synology steuern bisher nur «Registriert» (Anmeldung) und «Administration».
- [ ] Synology-Konto per DSM-API anlegen: Nach der Registrierung und bestätigter E-Mail legt easychurch den Benutzer auf der Synology an (API muss noch zum Laufen gebracht werden). Danach kann sich die Person per SSO anmelden.
- [x] E-Mail-Testmodus: einschaltbar; nur die Registrierung geht an die angegebene Adresse, alle anderen Mails von easychurch gehen an postmaster@pfimi-sg.ch, und das .eml wird in /temp/easychurch/mail abgelegt (Name `2026-12-14_083122_$USERNAME.eml`).
- [ ] Registrierungstest mit echter Mail (SMTP in der Verwaltung eintragen, Registrierung und E-Mail-Bestätigung einschalten); SSO-Nutzer, die sich selbst registrieren, müssen sich über «System-Anmeldung» anmelden, ob das so passt.
- [ ] Gruppen: «Meine Gruppen» unter «Alle Gruppen» zusammenführen (in Arbeit, siehe Git-Verlauf).
- Entscheide und Regeln: `docs/entscheide.md`.
- [ ] Chat ausbauen: Benachrichtigung bei Erwähnung, neuen Antworten und Statuswechseln (E-Mail-Sammelmail und Glocke gibt es seit 21.12. für private Nachrichten – Erwähnungen dort anhängen), einen privaten Chat verlassen, Dateianhänge, ganze Gruppen anschreiben (# ist nur ein Link), Kanäle nur für bestimmte Stufen oder Gruppen, Ticket-Zuweisung an eine Person.

## Kontakte aufs Handy und in den Client (CardDAV)
- Überlegen: Abgleich per CardDAV (RFC 6352), serverseitig schreibgeschützt. Zu klären: wer welche Personen abgleichen darf, eigene App-Passwörter je Gerät, Outlook unter Windows kann CardDAV nicht ohne Zusatz.

## Plugins
- [x] Plugin-Verwaltung, Start-Ticket und Plugin-API v1 (user:self, users:read, mail:send, config, design, todos) – erledigt 19.12.2026
- [ ] Repository `easychurch-plugin-sdk` (Ticket prüfen, API-Client, Design-CSS) und Vorlage `easychurch-plugin-template` – René legt die Repositories an
- [ ] Hook `user-deleted`: Plugins mit `users:read` informieren, wenn ein Konto gelöscht wird
- [x] Update-Prüfung für Plugins täglich automatisch, offizielle Plugins (easychurch-ch, Topic easychurch-plugin) mit «Installieren» und «Update» – erledigt 20.12.2026
- [ ] Weitere Scopes nach Bedarf (`groups:read`, `people:basic`)
- [ ] Plugins aus anderen Git-Hostern als GitHub
- [ ] Einfache Liste im Stil von `<x-list-view>` für Plugins (im SDK)

## Synology-Dienste im Menü
- [x] Untere Leiste auf dem Handy: Synology-Dienste, Plugins und alle übrigen Menüpunkte unter «Mehr» – erledigt 21.12.2026
- [ ] Prüfen an der echten Synology, ob `/file`, `/audio`, `/office`, `/photo` bei gestopptem Dienst wirklich 404 liefern (Erkennung «läuft»)
- [ ] Tab «Synology-Benutzer» an der echten Synology prüfen (DSM-Konto eintragen, Benutzer und letztes Login einlesen, einen Testbenutzer löschen)

## Hilfe für Anwender
- [x] Fragezeichen oben rechts (ganze Hilfe mit Suche), blaues (i) beim Seitentitel und bei Abschnitten (Kontexthilfe im Fenster) – erledigt 20.12.2026
- [ ] Hilfe auch ohne Anmeldung (Anmelden, Registrieren, Passwort vergessen) – heute nur für Angemeldete
- [ ] Bilder oder kurze Videos zu den wichtigsten Abläufen (Raum reservieren, Verfügbarkeit, Einteilen)
- [ ] Hilfetexte der Administration mit den Angestellten durchgehen und ergänzen
- [ ] Plugins: eigene Hilfethemen über das Manifest anmelden

## Geplante Aufgaben
- [x] Tab unter System, geheime Adresse für den Aufgabenplaner, Ampel bei ausbleibendem Anstoss – erledigt 25.12.2026
- [ ] Läufe der Plugins (Kontaktkarten, Beamer, Glutz, XLOCK) über easychurch anstossen und überwachen, statt je einen Eintrag im Aufgabenplaner

## Hinweis für René und Claude
- Bei jedem Funktionsausbau führen wir die «Kirchenverwaltungs-Software im Vergleich» nach und haken die Funktion oben ab. Der Vergleich ist der Entwurf für die künftige Website; für die Veröffentlichung ist es noch zu früh. Dieser Hinweis bleibt der letzte Punkt der Liste.
