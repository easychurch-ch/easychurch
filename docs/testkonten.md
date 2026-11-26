# Testkonten für Zugriffs- und Registrierungstests

Personen aus den anonymisierten Testdaten, je eine pro Standardrolle. Die E-Mail-Adresse der Person muss beim Benutzer
(Synology) genau so eingetragen sein, dann wird das Login beim Anmelden mit der Person verknüpft.

| Standardrolle | Person | E-Mail | Rolle kommt aus Gruppe |
|---|---|---|---|
| Registriert | Matthias Roth | kontakt-da97b80f@example.test | keine (nur 1 Gruppe ohne Rolle) |
| Mitglied | Zoe Zürcher | kontakt-d6b7eb31@example.test | Mitglieder |
| Mitarbeiter | Verena Wälti | kontakt-206565e8@example.test | Mitarbeiter |
| Leiter | Elias Rüegg | kontakt-02a2feda@example.test | HK-Leiter |
| Angestellte | Jasmin Zbinden | kontakt-479e024c@example.test | Angestellte |
| Gemeindeleitung | Lea Jenni | kontakt-1189637c@example.test | GL (Team) |

## Voraussetzungen
1. **Gruppen als Rolle markieren** (Administration → Rollen & Rechte → Spezialrechte → «Hinzufügen», dann Basisrolle wählen):
   Mitglieder → Mitglied, Mitarbeiter → Mitarbeiter, HK-Leiter → Leiter, Angestellte → Angestellte, GL → Gemeindeleitung.
2. **E-Mail-Bestätigung ausschalten** (Systemadministration → Anmeldung & SSO → «E-Mail-Adresse bestätigen lassen» abwählen). Nur zum Testen; im Betrieb eingeschaltet lassen.
3. In der Synology die Benutzer mit diesen E-Mail-Adressen anlegen und der SSO-Gruppe «Community» zuordnen.

## Ablauf
- **SSO-Login:** Beim ersten Anmelden wird das Konto anhand der E-Mail mit der Person verknüpft (genau eine Person ohne Konto muss passen). Die Stufe ergibt sich aus den Rollen-Gruppen der Person.
- **Registrierung:** Vorname, Nachname und E-Mail der Person im Formular angeben → Konto wird verknüpft, es geht direkt weiter zum Passwort wählen (bei eingeschalteter Bestätigung per Link im E-Mail).
- **Registriert (Matthias Roth):** hat keine Rolle, sieht nur die Grundrechte der Matrix.
