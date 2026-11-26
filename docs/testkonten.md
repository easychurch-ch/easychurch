# Testkonten für Zugriffs- und Registrierungstests

Personen aus den anonymisierten Testdaten, je eine pro Standardrolle (Stand der Regeln: Standardregeln, siehe unten). Die E-Mail-Adresse der Person muss beim Benutzer
(Synology) genau so eingetragen sein, dann wird das Login beim Anmelden mit der Person verknüpft.

| Standardrolle | Person | E-Mail | Warum |
|---|---|---|---|
| Registriert | Verena Tanner | kontakt-4cd1b385@example.test | keine Gruppe, keine Regel trifft zu |
| Mitglied | Zoe Zürcher | kontakt-d6b7eb31@example.test | Gruppe «Mitglieder» |
| Mitarbeiter | Sandra Egli | kontakt-efa2aa77@example.test | Team «Worship» unter «Mitarbeiter» |
| Leiter | Adrian Eberhard | kontakt-ad30f0e7@example.test | Leiter der Gruppe «Fahrende» |
| Angestellte | Jasmin Zbinden | kontakt-479e024c@example.test | Gruppe «Angestellte» (zusätzlich Mitarbeiter, Mitglied, Leiter) |
| Gemeindeleitung | Lea Jenni | kontakt-1189637c@example.test | Gruppe «GL» (zusätzlich Mitarbeiter, Mitglied, Leiter) |

## Regeln der Standardrollen (Administration → Rollen & Rechte → Klick auf den Rollennamen)
Die Rollen kommen aus Regeln, nicht aus von Hand markierten Gruppen. Vorbelegt sind:

| Rolle | Regel |
|---|---|
| Mitglied | Mitglied der Gruppe «Mitglieder» |
| Mitarbeiter | Mitglied irgendeiner Gruppe im Baum «Mitarbeiter» (inkl. Untergruppen) |
| Leiter | Leiter oder Stellvertreter in irgendeiner Gruppe |
| Angestellte | Mitglied der Gruppe «Angestellte» |
| Gemeindeleitung | Mitglied der Gruppe «GL» |

- Mehrere Rollen sind möglich, die höchste zählt. Fällt sie weg, gilt die nächsttiefere zutreffende, zuletzt «Registriert».
- Die Regeln werden bei jedem Speichern einer Person und bei jeder Änderung an Gruppen/Mitgliedern geprüft. Trifft eine Regel zu und es gibt noch kein Login, wird still eins angelegt (ohne Passwort, ohne Mail).
- Bei der Migration läuft das ebenso (am Ende über alle Personen); niemand bekommt eine Mail.
- Gruppen werden in Regeln über den **Namen** angesprochen (alle Gruppen mit diesem Namen).
- Leiter/Stellvertreter kommen aus der kOOL-Gruppenrolle (Rollenname mit «Stv» → Stellvertreter, übrige Rollen mit «leit» → Leiter).

## Voraussetzungen
1. **E-Mail-Bestätigung ausschalten** (Systemadministration → Anmeldung & SSO → «E-Mail-Adresse bestätigen lassen» abwählen). Nur zum Testen; im Betrieb eingeschaltet lassen.
2. Migration (mit Zurücksetzen) neu durchführen, damit Gruppen, Leiter/Stv und die automatisch angelegten Logins stimmen.
3. In der Synology die Benutzer mit diesen E-Mail-Adressen anlegen und der SSO-Gruppe «Community» zuordnen.

## Ablauf
- **SSO-Login:** Beim ersten Anmelden wird das von der Regel angelegte Login übernommen (E-Mail muss zu genau einer Person passen) bzw. bei «Registriert» mit der Person verknüpft. Die Stufe ergibt sich aus den Regeln.
- **Registrierung:** Vorname, Nachname und E-Mail der Person im Formular angeben → das Login wird übernommen, es geht direkt weiter zum Passwort wählen (bei eingeschalteter Bestätigung per Link im E-Mail).
- **Registriert (Verena Tanner):** hat keine Rolle, sieht nur die Grundrechte der Matrix.
