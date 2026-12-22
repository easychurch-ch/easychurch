# Testkonten für Zugriffs- und Registrierungstests

Personen aus den anonymisierten Testdaten, je eine pro Standardrolle (Stand der Regeln: Standardregeln, siehe unten). Die E-Mail-Adresse der Person muss beim Benutzer
(Synology) genau so eingetragen sein, dann wird das Login beim Anmelden mit der Person verknüpft.

| Standardrolle | Person | Login Synology | E-Mail | Warum |
|---|---|---|---|---|
| Registriert | Gabriela Suter | gabrielas | kontakt-bfcbd351@example.test | keine Gruppe, keine Regel trifft zu |
| Mitglied | Katharina Zimmermann | katharinaz | kontakt-3862f67d@example.test | Gruppe «Mitglieder» |
| Mitarbeiter | Barbara Steiner | barbaras | kontakt-48c7fa32@example.test | Teams «Allianz» und «Deutschkurse» unter «Mitarbeiter» |
| Leiter | Felix Weber | felixw | kontakt-4b01ad6b@example.test | Leiter der Gruppe «El-Shalom» |
| Angestellte | Jasmin Zbinden | jasminz | kontakt-479e024c@example.test | Gruppe «Angestellte» (einzige Person in den Testdaten) |
| Gemeindeleitung | Franziska Schmid | franziskas | kontakt-7d71b113@example.test | Gruppe «GL» |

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
- Die Regeln werden bei jedem Speichern einer Person und bei jeder Änderung an Gruppen/Mitgliedern geprüft. Logins werden nicht vorab angelegt: Das Konto entsteht erst bei der ersten Anmeldung (SSO) und erhält dann die Rolle, die die Regeln für die verknüpfte Person ergeben.
- Bei der Migration werden die Stufen bestehender Konten neu gesetzt; es entstehen keine Konten und niemand bekommt eine Mail.
- Gruppen werden in Regeln über den **Namen** angesprochen (alle Gruppen mit diesem Namen).
- Leiter/Stellvertreter kommen aus der kOOL-Gruppenrolle (Rollenname mit «Stv» → Stellvertreter, übrige Rollen mit «leit» → Leiter).

## Voraussetzungen
1. **E-Mail-Bestätigung ausschalten** (Systemadministration → System → Danger Zone → Anmeldung & SSO → «E-Mail-Adresse bestätigen lassen» abwählen). Nur zum Testen; im Betrieb eingeschaltet lassen.
2. Migration (mit Zurücksetzen) neu durchführen, damit Gruppen, Leiter/Stv und der Personenstatus stimmen.
3. In der Synology die Benutzer mit diesen E-Mail-Adressen anlegen und der SSO-Gruppe «Community» zuordnen.

## Ablauf
- **SSO-Login:** Beim ersten Anmelden entsteht das Konto und wird anhand der E-Mail mit der Person verknüpft (bei gemeinsamer Adresse entscheidet der Name). Die Stufe ergibt sich aus den Regeln.
- **Registrierung:** Vorname, Nachname und E-Mail der Person im Formular angeben → das Login wird übernommen, es geht direkt weiter zum Passwort wählen (bei eingeschalteter Bestätigung per Link im E-Mail).
- **Registriert (Gabriela Suter):** hat keine Rolle, sieht nur die Grundrechte der Matrix.
