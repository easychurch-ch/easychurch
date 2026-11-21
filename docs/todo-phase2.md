# Todo Phase 2

Themen, die bewusst zurückgestellt wurden. Stand: 21.11.2026. Neue Punkte hier ergänzen, erledigte abhaken.

## Dienstplan (aus kOOL, siehe https://kool.help/module/dienstplan)
- [ ] E-Mail-Versand (Dienstplan versenden, Erinnerung an Dienstleiter, Vorinformation mit Platzhaltern wie TEAM_EVENTS, CONSENSUS_LINK, ABSENCE_LINK, ICAL_LINK) – braucht Mailversand in easychurch
- [ ] PDF-Export «Tabelle: Dienste / Termine» (Schriftgrösse, Termingruppen einfärben, Namensformat) und Excel-Export des Dienstplans
- [ ] Dienstwochen (Dienste, die eine ganze Woche gelten; Start-Wochentag; Anzeige im Terminkalender)
- [ ] Amtstage (Dienste pro Wochentag statt pro Anlass; Erfassung pro Kalenderwoche)
- [ ] Einteilungsstatistik pro Helfer (vergangene und künftige Einsätze beim Einteilen anzeigen; auch im Personen-Detail)
- [ ] Auswahl der angezeigten Felder pro Termin (Einteilen-Ansicht und Konsensus; pro Benutzer bzw. global)
- [ ] Konsensus ohne Anmeldung per persönlichem Link (CONSENSUS_LINK), fortlaufender Konsensus, Filter in der Konsensus-Ansicht
- [ ] Absenzen ohne Anmeldung per persönlichem Link (ABSENCE_LINK)
- [ ] Termine pro Anlass sperren/entsperren (Schloss) nach Versand des definitiven Plans
- [ ] QR-Code für die iCal-Links
- [ ] Dienste-Vorlagen (Leute-Filter «Dienstplan-Einteilung») und Dienste als Spalten in der Terminliste
- [ ] Leiter-/Mitarbeiter-Rollen pro Dienst auswerten (Versand nur an Leiter bzw. Mitarbeitende)

## Allgemein
- [x] SSO-Login (OIDC, Authorization Code mit PKCE) – erledigt 21.11.2026
- [ ] SSO: Signatur des ID-Tokens über JWKS prüfen (heute Prüfung von iss/aud/exp/nonce, Token direkt vom Token-Endpunkt über TLS)
- [ ] SSO: Abmelden auch beim Anbieter (end_session), Gruppen-Abgleich ohne Neuanmeldung, Test gegen den echten Synology SSO Server
- [ ] Rechte (Berechtigungen) gemeinsam überprüfen
- [ ] Gruppen: Kleingruppen-Felder (Wochentag, Zeit, Ort) als eigene filterbare Felder; Mitglieder der kOOL-Kleingruppen (in kOOL nicht verknüpft)
- [ ] Personen: «Kurse & Lager», «Newsletter»
- [ ] Systemseite: Updates und Jobs
- [ ] GitHub-Remote einrichten, erstes echtes Deployment (Server-Datenbank verwenden)
- [ ] Reservationen: Liste mit Raum-Auswahl in der rechten Leiste prüfen
