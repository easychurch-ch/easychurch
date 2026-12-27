<?php

/*
 * Hilfe für Anwender (Fragezeichen oben rechts, blaues (i) bei Seiten und Abschnitten).
 *
 * Je Thema:
 *   area   – Bereich auf der Hilfeseite (siehe 'areas')
 *   title  – Titel
 *   menu   – sichtbar, wenn der Menüpunkt im Hauptmenü der Person steht (Schlüssel aus Navigation),
 *            'member' = ab Mitglied, 'admin' = hat Zugang zu Verwaltung oder Systemadministration,
 *            'infrastructure' = sieht den Abschnitt Infrastruktur der Administration, null/fehlt = alle Angemeldeten
 *   can    – zusätzlich nötiges Recht (eines genügt)
 *   routes – Seiten, auf denen das (i) beim Titel dieses Thema öffnet ('route?view=x' für Unteransichten)
 *   intro  – kurze Erklärung, faq – [Frage, Antwort] aus Sicht der Anwender (einfaches HTML erlaubt)
 *
 * Schreibweise: «du», einfaches Deutsch, «Mitarbeiter» (nicht «Mitarbeitende»), Wege als «Menü → Punkt».
 */

return [
    'areas' => [
        'start' => 'Erste Schritte',
        'people' => 'Personen und Gruppen',
        'calendar' => 'Termine und Reservationen',
        'rota' => 'Dienstplan',
        'chat' => 'Austausch',
        'more' => 'Weitere Seiten',
        'admin' => 'Administration',
    ],

    'topics' => [
        // ------------------------------------------------------------------ Erste Schritte
        'start' => [
            'area' => 'start', 'title' => 'So findest du dich zurecht', 'routes' => [],
            'intro' => 'Links ist das Hauptmenü, oben rechts findest du Hell/Dunkel, diese Hilfe und dein Benutzermenü. Auf jeder Seite öffnet das blaue <b>(i)</b> beim Titel die passende Hilfe.',
            'faq' => [
                ['Wie sehe ich das Tutorial vom ersten Login nochmals?', 'Klick oben rechts auf das <b>Fragezeichen</b> und dann oben rechts auf «Tutorial nochmals ausführen». Es erklärt dir die Kacheln, das Menü und die Knöpfe oben rechts. Es kommen nur Bereiche vor, die du auch siehst.'],
                ['Warum sehe ich nicht alle Menüpunkte, die andere sehen?', 'Was du siehst, hängt von deiner Stufe ab (Registriert, Mitglied, Mitarbeiter, Leiter, Angestellte, Gemeindeleitung) und von deinen Gruppen. Die Stufe wird automatisch aus deinen Gruppen bestimmt. Fehlt dir etwas, das du für deine Aufgabe brauchst, melde dich beim Sekretariat.'],
                ['Was bedeuten die farbigen Zahlen im Menü?', 'Das ist die <b>Ampel für offene Aufgaben</b>. Eine Zahl zeigt, wie viele Dinge auf dich warten, zum Beispiel Anfragen zum Bestätigen. <b>Orange</b> heisst «bitte bald erledigen», <b>rot</b> heisst «dringend». Die Zahl am Zahnrad unten links fasst die offenen Aufgaben in der Administration zusammen.'],
                ['Wie schalte ich auf das dunkle Design um?', 'Klick oben rechts auf den Mond (bzw. die Sonne). Die Wahl merkt sich dein Browser.'],
                ['Wo ändere ich meine Angaben oder melde mich ab?', 'Klick oben rechts auf deinen Namen. Dort findest du «Mein Profil» und «Abmelden».'],
                ['Bin ich nach dem Abmelden auch bei der Synology abgemeldet?', 'Nicht von selbst. Nach dem Abmelden erscheint eine Seite mit dem Knopf <b>«Auch bei Synology abmelden»</b>. Klick ihn an, wenn auch andere Personen dieses Gerät benutzen. Sonst kommt man mit «Anmelden» ohne Passwort wieder in dein Konto. Den Knopf siehst du nur, wenn du dich über die Synology angemeldet hast.'],
                ['Wie benutze ich easychurch auf dem Handy?', 'Öffne die gleiche Adresse im Browser des Handys. Unten erscheint eine Leiste mit den wichtigsten Punkten. Ganz rechts öffnet <b>«Mehr»</b> alle übrigen Menüpunkte, zum Beispiel Dateiablage, Plugins und Administration (je nachdem, was du sehen darfst). Tipp: Über «Zum Home-Bildschirm hinzufügen» legst du dir ein Symbol wie bei einer App an.'],
                ['Wo ist auf dem Handy die Auswahl, die am PC rechts steht?', 'Am rechten Bildschirmrand siehst du eine kleine <b>Lasche</b>, zum Beispiel «Termingruppen», «Räume & Infrastruktur» oder «Gruppen». Tipp darauf, dann kommt die Auswahl von rechts herein. Nach dem Auswählen geht sie von selbst wieder weg. Du kannst sie auch mit dem Pfeil, durch Wischen nach rechts oder durch Tippen daneben schliessen. Ein <b>Punkt</b> an der Lasche zeigt, dass eine Auswahl aktiv ist.'],
                ['Ich habe eine Frage, die hier nicht beantwortet wird. Wen frage ich?', 'Schreib im <b>Austausch</b> in den Kanal «Support» ein Ticket. Hast du keinen Zugang zum Austausch, hilft dir das Sekretariat weiter.'],
            ],
        ],
        'portal' => [
            'area' => 'start', 'title' => 'Portal', 'menu' => 'portal', 'routes' => ['home'],
            'intro' => 'Das Portal ist die Startseite: Jede Kachel öffnet einen Bereich von easychurch, eine Infoseite oder einen Link.',
            'faq' => [
                ['Was bedeuten die Zahlen auf den Kacheln?', 'Sie zeigen, wie viel es dort gibt, zum Beispiel die Anzahl Termine dieses Monats oder offene Aufgaben.'],
                ['Was sind die Kacheln mit «News»?', 'Das sind aktuelle Mitteilungen der Gemeinde. Ein Klick öffnet die ganze Meldung in einem Fenster.'],
                ['Wo finde ich Plugins und weitere Seiten?', 'In der Kachel ihres Abschnitts, zum Beispiel «Infrastruktur». Die Links darin öffnen die einzelnen Plugins und Seiten. Was keinem Abschnitt zugewiesen ist, steht in der Kachel «Weitere Apps».'],
                ['Warum sehe ich weniger Kacheln als andere?', 'Es erscheinen nur die Bereiche, die du nutzen darfst. Als frisch Registrierter siehst du zum Beispiel nur Termine und Reservationen, bis das Sekretariat dein Konto mit deiner Person verknüpft hat.'],
                ['Was ist der Unterschied zwischen Portal und Übersicht?', 'Das <b>Portal</b> zeigt alle Bereiche als Kacheln. Die <b>Übersicht</b> zeigt dir, was in den nächsten zwei Wochen los ist.'],
            ],
        ],
        'overview' => [
            'area' => 'start', 'title' => 'Übersicht', 'menu' => 'overview', 'routes' => ['overview'],
            'intro' => 'Die Übersicht zeigt auf einen Blick, was in den nächsten zwei Wochen ansteht: Termine, reservierte Räume und die News der Gemeinde.',
            'faq' => [
                ['Wie sehe ich mehr zu einem Termin?', 'Klick auf den Termin. Es öffnet sich ein Fenster mit Zeit, Ort, Beschreibung und, wenn möglich, einer Karte.'],
                ['Ich suche einen Termin, der weiter in der Zukunft liegt.', 'Öffne im Menü <b>Termine</b>. Dort blätterst du im Kalender oder in der Terminliste beliebig weit.'],
                ['Woher kommen die News?', 'Das Sekretariat schreibt sie unter Administration → News. Eine News bleibt sichtbar, bis sie dort ausgeblendet wird.'],
            ],
        ],
        'account' => [
            'area' => 'start', 'title' => 'Mein Profil', 'routes' => ['account', 'account.second-factor'],
            'intro' => 'Hier siehst du, wie du im Sekretariat erfasst bist, und kannst deine Kontaktdaten, deine Adresse und dein Passwort ändern.',
            'faq' => [
                ['Ich habe eine neue Adresse oder Telefonnummer. Wie melde ich das?', 'Trag die neuen Angaben ein und klick auf «Änderung einreichen». Das Sekretariat prüft sie und übernimmt sie dann. Bis dahin siehst du den Hinweis, dass die Änderung wartet. Achtung: Die Adresse gilt für deinen ganzen Haushalt.'],
                ['Woher kommt mein Profilbild?', 'Gibt es bei Gravatar (gravatar.com) ein Bild zu deiner E-Mail-Adresse, nehmen wir es automatisch. Sonst siehst du einen Kreis mit deinen Initialen. Das Bild erscheint überall, wo dein Name steht, zum Beispiel im Austausch und bei den Personen.'],
                ['Wie nehme ich ein eigenes Profilbild?', 'Klick unter «Profilbild» auf «Eigenes Bild hochladen» und wähle ein Foto. Es wird in der Mitte quadratisch zugeschnitten und rund angezeigt. Dein eigenes Bild hat immer Vorrang vor Gravatar. Mit «Eigenes Bild entfernen» gilt wieder das Bild von Gravatar.'],
                ['Was erfährt Gravatar über mich?', 'easychurch fragt mit einer verschlüsselten Form deiner E-Mail-Adresse (Hash) nach einem Bild, nie mit der Adresse selbst oder deinem Namen. Angefragt wird nur für Personen mit einem Konto. Hast du ein eigenes Bild hochgeladen, wird nicht mehr gefragt.'],
                ['Warum kann ich meinen Namen nicht ändern?', 'Wenn du dich über das Gemeinde-Login (SSO) anmeldest, kommen Name und Gruppen von dort und werden bei jeder Anmeldung abgeglichen. Melde Namensänderungen dem Sekretariat.'],
                ['Wie ändere ich mein Passwort?', 'Unter «Passwort ändern» gibst du das aktuelle und zweimal das neue Passwort ein (mindestens 10 Zeichen, mit Buchstaben und Ziffern). Meldest du dich über das Gemeinde-Login an, änderst du das Passwort dort und nicht in easychurch.'],
                ['Was ist der «Zweite Faktor»?', 'Ein zusätzlicher Schutz für Konten mit Passwort. Nach dem Passwort gibst du einen Code aus einer App auf deinem Handy ein, zum Beispiel Synology Secure SignIn, Google Authenticator oder Microsoft Authenticator. Unter «Zweiter Faktor» klickst du auf «Einrichten», liest den QR-Code mit der App ein und bestätigst mit dem ersten Code. Meldest du dich über das Gemeinde-Login an, richtest du ihn dort ein.'],
                ['Ich habe mein Handy verloren. Wie melde ich mich an?', 'Gib statt des Codes einen deiner Notfallcodes ein. Jeder gilt einmal. Danach kannst du im Profil den zweiten Faktor neu einrichten. Hast du auch keine Notfallcodes mehr, kann ein Administrator den zweiten Faktor bei deinem Konto entfernen.'],
                ['Warum muss ich bei der Anmeldung warten?', 'Nach mehreren falschen Passwörtern oder Codes sperrt easychurch weitere Versuche für kurze Zeit, bei jedem weiteren Fehler länger (höchstens 15 Minuten). So kann niemand Passwörter durchprobieren.'],
                ['Ich habe eine neue E-Mail-Adresse eingetragen. Was passiert jetzt?', 'Wir schicken dir einen Bestätigungslink an die neue Adresse. Erst nach dem Klick darauf gilt sie. Schau auch im Spam-Ordner nach.'],
                ['Was ist «Anfragen nach meinen Kontaktangaben»?', 'Mitarbeiter sehen deine E-Mail-Adresse und Handynummer nicht automatisch. Sie können sie bei dir anfragen. Du entscheidest selbst mit «Freigeben» oder «Ablehnen» und kannst eine Freigabe jederzeit wieder zurückziehen.'],
                ['Wie werde ich Mitglied?', 'Unter «Mitglied werden» schickst du eine Anfrage an das Sekretariat. Es meldet sich bei dir und bestätigt die Aufnahme.'],
                ['Was bedeutet «Stufe»?', 'Die Stufe (zum Beispiel Mitglied oder Mitarbeiter) bestimmt, was du in easychurch sehen und tun darfst. Sie wird automatisch aus deinen Gruppen bestimmt und lässt sich nicht von Hand ändern.'],
                ['Was ist der Datenschutzhinweis in meinem Profil?', 'Bevor du Personendaten anderer siehst, bestätigst du einmal, dass du sie vertraulich behandelst. Im Profil steht, wann du das bestätigt hast.'],
            ],
        ],
        'lists' => [
            'area' => 'start', 'title' => 'Listen bedienen', 'menu' => 'member',
            'intro' => 'Alle Listen (Personen, Terminliste, Reservationen, Dienstplan …) funktionieren gleich: suchen, filtern, Spalten wählen, sortieren, als Ansicht speichern und exportieren.',
            'faq' => [
                ['Wie suche ich in einer Liste?', 'Tipp oben ins Suchfeld. Gesucht wird in den angezeigten Spalten.'],
                ['Wie filtere ich nach einer Spalte?', 'Klick auf das <b>Filter-Symbol</b> in der Werkzeugleiste. Unter den Spaltenköpfen erscheint eine Filterzeile. Trag dort ein, was du suchst, zum Beispiel einen Ort oder einen Zeitraum. Nochmals auf das Symbol klicken blendet die Zeile wieder aus.'],
                ['Wie entferne ich alle Filter auf einmal?', 'Sobald ein Filter aktiv ist, steht rechts am Filter-Knopf ein <b>rotes X</b>. Ein Klick darauf entfernt alle Filter der Liste. Suche, Sortierung und Spalten bleiben. Bei den Personen verschwindet dabei auch die Gruppenauswahl im offenen Reiter.'],
                ['Wie sortiere ich?', 'Klick auf einen Spaltenkopf. Ein zweiter Klick dreht die Reihenfolge um.'],
                ['Wie blende ich Spalten ein oder aus?', 'Über den Knopf «Spalten» wählst du, welche Spalten angezeigt werden.'],
                ['Wofür sind die Kästchen am Zeilenanfang?', 'Bei manchen Listen, zum Beispiel Benutzer, wählst du damit mehrere Einträge aus. Oben erscheinen dann die möglichen Aktionen.'],
                ['Was ist eine «Ansicht»?', 'Eine Ansicht merkt sich Spalten, Filter, Sortierung und Suche. So kommst du mit einem Klick wieder zu «deiner» Liste. Eigene Ansichten sieht nur du.'],
                ['Kann ich eine Ansicht mit allen teilen?', 'Ja, mit «für alle vorschlagen». Die Systemadministration prüft den Vorschlag und gibt ihn frei. Bitte gib der Ansicht einen klaren Namen nach dem Muster «Gegenstand – Zweck», zum Beispiel «Personen – Geburtstage im Monat».'],
                ['Wie exportiere ich eine Liste nach Excel?', 'Klick auf «Export» und wähle Excel oder CSV. Du kannst «Alle angezeigten Spalten» nehmen oder die Export-Spalten selbst zusammenstellen. Exportiert werden alle Treffer mit den aktuellen Filtern, nicht nur die aktuelle Seite. Jeder Export wird aus Datenschutzgründen protokolliert.'],
                ['Warum fehlt bei mir der Export-Knopf?', 'Exportieren braucht ein eigenes Recht. Wenn du es für deine Aufgabe brauchst, frag das Sekretariat.'],
                ['Was steckt hinter den drei Punkten am Zeilenende?', 'Dort kopierst du mit einem Klick E-Mail-Adresse, Handy- oder Telefonnummer in die Zwischenablage. Danach fügst du sie in deinem Mail-Programm oder Telefon ein.'],
            ],
        ],

        // ------------------------------------------------------------------ Personen und Gruppen
        'people' => [
            'area' => 'people', 'title' => 'Personen', 'menu' => 'people', 'can' => ['people.read'], 'routes' => ['people.index'],
            'intro' => 'Die Personenliste zeigt alle erfassten Personen der Gemeinde. Rechts filterst du nach Mitarbeitern und Leitern sowie nach Gruppen, Teams oder Kleingruppen.',
            'faq' => [
                ['Wie finde ich eine bestimmte Person?', 'Tipp den Namen oben ins Suchfeld der Liste. Schon zwei Buchstaben genügen.'],
                ['Wie sehe ich nur die Mitglieder einer Gruppe?', 'Klick rechts (auf dem Handy über die Lasche «Gruppen» am rechten Rand) auf das <b>Kästchen</b> vor der Gruppe, dem Team oder der Kleingruppe; ein zweiter Klick nimmt sie wieder weg. Ein Klick auf die Zeile klappt die Untergruppen auf. Der Titel zeigt dann den Gruppenpfad; ein Klick auf einen Teil des Pfads wechselt zur übergeordneten Gruppe. Über die drei Punkte beim Titel kommst du zurück zur Gruppe.'],
                ['Kann ich mehrere Gruppen gleichzeitig anzeigen?', 'Ja, klick einfach mehrere Kästchen an. Die Liste zeigt dann alle Personen, die in <b>mindestens einer</b> dieser Gruppen sind, jede nur einmal. «Alle», «Teams» und «Kleingruppen» haben je ihre eigene Auswahl: Wechselst du den Reiter, gilt die Auswahl dieses Reiters; hat er keine, siehst du alle Personen. easychurch merkt sich deine Auswahl, auch nach dem Abmelden. <b>«Filter entfernen»</b> löscht nur die Auswahl im offenen Reiter.'],
                ['Wie öffne ich eine Gruppe aus dem Filter heraus?', 'Klick auf das kleine Pfeil-Symbol nach dem Namen. Die Gruppe, das Team oder die Kleingruppe öffnet sich in einem neuen Tab, deine Liste bleibt offen.'],
                ['Wie schreibe ich allen Personen in der Liste eine E-Mail?', 'Filtere die Liste wie gewünscht und wähle beim Export «Als E-Mail-Adressliste». Du erhältst alle Adressen mit Semikolon getrennt, doppelte nur einmal. Füge sie in deinem Mail-Programm am besten ins Feld «BCC» ein.'],
                ['Wie erfasse ich eine neue Person?', 'Mit «+ Neue Person» oben rechts. Nur Vor- und Nachname sind nötig, den Rest kannst du später ergänzen. Den Knopf sieht nur, wer Personen bearbeiten darf.'],
                ['Wie lade ich eine Person zu easychurch ein?', 'Über die drei Punkte am Zeilenende → «Einladen». Die Person erhält eine E-Mail mit einem Link, um ihr Konto einzurichten. Dafür braucht sie eine E-Mail-Adresse.'],
                ['Warum sehe ich bei manchen Personen keine E-Mail oder kein Geburtsdatum?', 'Manche Angaben sind <b>sensibel</b> und nur mit einem Zusatzrecht sichtbar. Sie sind mit einem Schloss markiert.'],
                ['Was bedeutet der Status (Interessent, Freund, Mitglied …)?', 'Der Status beschreibt die Beziehung zur Gemeinde: Interessent, Freund, Mitglied, Ehemalig oder Kontakt. Mitglied ist, wer in der Gruppe «Mitglieder» der Gemeinde ist.'],
            ],
        ],
        'people-staff' => [
            'area' => 'people', 'title' => 'Mitarbeiter und Leiter filtern', 'menu' => 'people', 'can' => ['people.read'],
            'intro' => 'Teams sind offizielle Arbeitsgruppen in der Kirchgemeinde. Gruppen sind Leute, die aus verschiedenen anderen Gründen in der Datenbank gruppiert werden. Offizielle Leiter gibt es nur bei Teams, nicht bei Gruppen. Darum zählen hier nur Teams und Kleingruppen.',
            'faq' => [
                ['Wen zeigt welche Auswahl?', '<b>Mitarbeiter</b>: alle, die in mindestens einem Team sind, auch die Leiter. <b>Leiter</b> und <b>Leiter Stellvertreter</b>: wer ein Team leitet oder die Leitung vertritt. <b>Kleingruppenleiter</b>: wer eine Kleingruppe leitet oder die Leitung vertritt. Es zählen nur aktive Teams und Kleingruppen.'],
                ['Wen lade ich zu einem Leitertreffen ein?', 'Zu Leitertreffen werden nur Leiter und Stellvertreter eingeladen, die ein Team verantworten. Wähle «Leiter» und «Leiter Stellvertreter» und dann beim Export «Als E-Mail-Adressliste».'],
                ['Kann ich mehrere Kästchen anklicken?', 'Ja. Du siehst dann alle Personen, auf die <b>mindestens eine</b> Angabe zutrifft, jede nur einmal. easychurch merkt sich deine Auswahl, auch nach dem Abmelden.'],
                ['Was passiert, wenn ich dazu eine Gruppe wähle?', 'Dann muss <b>beides</b> zutreffen: «Leiter» und das Team «Worship» zeigt die Personen aus dem Team Worship, die ein Team leiten (dieses oder ein anderes).'],
            ],
        ],
        'people-search' => [
            'area' => 'people', 'title' => 'Personensuche', 'menu' => 'people', 'routes' => ['persons.search'],
            'intro' => 'Mit der Personensuche findest du andere Personen der Gemeinde. Du siehst nur wenige Angaben; E-Mail und Handy fragst du bei der Person an.',
            'faq' => [
                ['Warum finde ich niemanden?', 'Gib mindestens zwei Buchstaben des Vor- oder Nachnamens ein und klick auf «Suchen».'],
                ['Warum sehe ich keine E-Mail-Adresse und keine Handynummer?', 'Zum Schutz der Personen sind sie nicht direkt sichtbar. Klick auf «E-Mail und Handy bei der Person anfragen». Die Person entscheidet selbst, ob sie die Angaben für dich freigibt.'],
                ['Die Person hat kein Konto. Was passiert mit meiner Anfrage?', 'Dann geht die Anfrage an das Sekretariat. Es entscheidet und gibt die Angaben gegebenenfalls frei.'],
                ['Wo sehe ich, ob meine Anfrage freigegeben wurde?', 'Sobald die Person zustimmt, siehst du E-Mail und Handy direkt in der Suche bei dieser Person.'],
                ['Was ist das Symbol zum Einladen?', 'Hat eine Person noch kein Konto, kannst du sie einladen. Sie bekommt eine E-Mail mit einem Link zum Einrichten. Ohne E-Mail-Adresse geht das nicht.'],
            ],
        ],
        'nda' => [
            'area' => 'people', 'title' => 'Datenschutzhinweis', 'menu' => 'people',
            'intro' => 'Bevor du Personendaten siehst, bestätigst du einmal den Hinweis zum Schutz von Personendaten.',
            'faq' => [
                ['Warum muss ich den Hinweis bestätigen?', 'Personendaten sind vertraulich. Mit der Bestätigung versprichst du, sie nur für deine Aufgabe in der Gemeinde zu nutzen, nicht weiterzugeben und nach Gebrauch zu löschen.'],
                ['Der Knopf «Akzeptieren» ist grau. Was tun?', 'Scroll den Text bis ganz nach unten. Erst dann wird der Knopf aktiv.'],
                ['Muss ich das jedes Mal machen?', 'Nein, nur einmal. Danach erinnert eine gelbe Zeile daran, dass es sich um geschützte Daten handelt.'],
            ],
        ],
        'person' => [
            'area' => 'people', 'title' => 'Eine Person ansehen und bearbeiten', 'menu' => 'people', 'can' => ['people.read'], 'routes' => ['people.show', 'people.edit', 'people.create'],
            'intro' => 'Auf der Personenseite stehen Grunddaten, Kontakte, Adresse, Haushalt, Beziehungen und Gruppen. Ändern darf nur, wer das Recht zum Bearbeiten hat.',
            'faq' => [
                ['Was ist ein Haushalt?', 'Personen, die zusammen wohnen, bilden einen Haushalt. Die Adresse gehört zum Haushalt; änderst du sie, gilt sie für alle darin. Der Hauptkontakt bestimmt, wessen E-Mail für Post an den Haushalt gilt.'],
                ['Jemand ist umgezogen. Wie trage ich das ein?', 'Ändere die Adresse und setze «Gültig ab» auf das Umzugsdatum. Die alte Adresse bleibt unter «Frühere Adressen» erhalten.'],
                ['Wie erfasse ich mehrere Telefonnummern oder E-Mail-Adressen?', 'Unter «Kontakte» fügst du mit «+ Neuer Kontakt» beliebig viele hinzu. Mit dem Stern markierst du den bevorzugten Kontakt.'],
                ['Was sind Beziehungen?', 'Damit verbindest du Personen, die nicht im gleichen Haushalt leben, zum Beispiel erwachsene Kinder oder Grosseltern.'],
                ['Was bedeuten die Schlösser bei manchen Feldern?', 'Diese Felder sind sensibel (zum Beispiel Geburtsdatum oder Bemerkungen) und nur mit einem Zusatzrecht sichtbar.'],
                ['Wie lösche ich eine Person?', 'Mit «Löschen» auf der Personenseite. Die Person kommt in den Papierkorb und lässt sich von dort wiederherstellen.'],
                ['Was ist der Abschnitt «Benutzerkonto»?', 'Dort siehst du, ob die Person ein Konto in easychurch hat. Die Rolle ergibt sich automatisch aus ihren Gruppen; die Freischaltstufe ist nur ein Zusatz für Sonderfälle.'],
            ],
        ],
        'people-changes' => [
            'area' => 'people', 'title' => 'Änderungen bestätigen', 'menu' => 'people', 'can' => ['people.changes.approve'], 'routes' => ['people.changes'],
            'intro' => 'Personen können ihre Kontaktdaten und ihre Adresse im Profil selbst ändern. Hier prüfst du diese Änderungen, bevor sie gelten.',
            'faq' => [
                ['Was passiert mit «Übernehmen»?', 'Die neuen Angaben werden in die Personendaten übernommen. Die alte Adresse bleibt in der Geschichte erhalten.'],
                ['Was passiert mit «Ablehnen»?', 'Die Änderung wird verworfen, die bisherigen Daten bleiben. Sprich am besten kurz mit der Person, damit sie weiss, warum.'],
                ['Warum steht im Menü eine Zahl?', 'Sie zeigt, wie viele Änderungen auf deine Bestätigung warten.'],
            ],
        ],
        'contact-requests' => [
            'area' => 'people', 'title' => 'Kontaktanfragen', 'menu' => 'people', 'can' => ['people.contact.approve'], 'routes' => ['people.contact-requests'],
            'intro' => 'Mitarbeiter fragen E-Mail und Handy von Personen an, die kein Konto haben und deshalb nicht selbst gefragt werden können. Du entscheidest für sie.',
            'faq' => [
                ['Wann soll ich freigeben?', 'Wenn der Grund nachvollziehbar ist und du annehmen kannst, dass die Person einverstanden wäre, zum Beispiel für die Mitarbeit in einem Team. Im Zweifel frag die Person zuerst.'],
                ['Was sieht der Anfragende nach der Freigabe?', 'Die E-Mail-Adresse und Handynummer dieser einen Person, direkt in der Personensuche.'],
            ],
        ],
        'people-trash' => [
            'area' => 'people', 'title' => 'Papierkorb', 'menu' => 'people', 'can' => ['people.restore'], 'routes' => ['people.trash'],
            'intro' => 'Gelöschte Personen landen hier. Sie erscheinen in keiner Liste und keiner Suche mehr.',
            'faq' => [
                ['Wie hole ich eine gelöschte Person zurück?', 'Klick bei der Person auf «Wiederherstellen». Sie ist sofort wieder in Listen und Suchen sichtbar, mit allen Angaben.'],
            ],
        ],
        'groups' => [
            'area' => 'people', 'title' => 'Gruppen', 'menu' => 'groups', 'routes' => ['people.groups', 'people.groups.show', 'people.groups.teams'],
            'intro' => 'Gruppen bilden die Gemeinde ab: Dienstbereiche, Teams, Gremien. Sie sind als Baum geordnet; eine Gruppe kann Untergruppen haben.',
            'faq' => [
                ['Wie finde ich mich im Gruppenbaum zurecht?', 'Ein Klick auf die Zeile klappt die Untergruppen auf und wieder zu; die Zahl zeigt, wie viele es sind. Je tiefer die Ebene, desto schwächer die Farbe. Mit «Öffnen» kommst du zur Gruppe und ihren Mitgliedern, mit einem Klick auf die Anzahl Mitglieder zur Personenliste.'],
                ['Was ist ein Team?', 'Ein Team ist eine Gruppe, die im Dienstplan einem Dienst zugeteilt werden kann, zum Beispiel das Technik-Team. Seine Mitglieder stehen dann beim Einteilen zur Auswahl. Teams sind offizielle Arbeitsgruppen der Kirchgemeinde und haben eine Teamleitung; bei den übrigen Gruppen ist die Gruppenleitung keine offizielle Leitung.'],
                ['Wie füge ich jemanden einer Gruppe hinzu?', 'Öffne die Gruppe und tipp bei «Mitglieder» den Namen ins Feld «Person suchen und hinzufügen». Als Leiter einer Gruppe schlägst du die Person vor; das Sekretariat bestätigt die Aufnahme.'],
                ['Wie kopiere ich die E-Mail-Adressen aller Mitglieder?', 'Klick bei «Mitglieder» auf die drei Punkte → «Alle E-Mail-Adressen kopieren». Leitung und Mitglieder sind dabei.'],
                ['Was bedeuten gestrichelte Einträge mit + oder −?', 'Das sind Empfehlungen: <b>+</b> heisst «sollte aufgenommen werden», <b>−</b> heisst «sollte entfernt werden» (zum Beispiel bei den Kleingruppen-Leitern). Sie sind nur Hinweise und zählen nirgends mit.'],
                ['Was ist «Ist eine Rolle»?', 'Mitglieder einer solchen Gruppe erhalten zusätzliche Rechte in easychurch. Das legt die Systemadministration fest; du kannst eine Änderung wünschen. Auch neue Mitglieder einer solchen Gruppe bestätigt die Systemadministration.'],
            ],
        ],
        'groups-mine' => [
            'area' => 'people', 'title' => 'Meine Gruppen (für Leiter)', 'menu' => null, 'routes' => ['people.groups.mine'],
            'intro' => 'Hier siehst du alle Gruppen und Kleingruppen, die du leitest oder stellvertretend leitest.',
            'faq' => [
                ['Was darf ich als Leiter?', 'Du siehst die Mitglieder und ihre Kontaktdaten (ohne sensible Felder), trägst Mitglieder aus, ernennst Stellvertreter und schlägst neue Personen vor.'],
                ['Ich habe jemanden vorgeschlagen. Warum ist die Person noch nicht in der Gruppe?', 'Neue Mitglieder bestätigt das Sekretariat. Erst dann gehört die Person zur Gruppe und du siehst ihre Daten.'],
                ['Warum sehe ich hier nichts?', 'Du bist in keiner Gruppe als Leiter oder Stellvertreter eingetragen. Stimmt das nicht, melde dich beim Sekretariat.'],
            ],
        ],
        'group-edit' => [
            'area' => 'people', 'title' => 'Gruppe anlegen und bearbeiten', 'menu' => 'groups', 'can' => ['people.groups'], 'routes' => ['people.groups.create', 'people.groups.advanced'],
            'intro' => 'Name, Beschreibung, übergeordnete Gruppe und die Dienste, für die die Gruppe als Team eingesetzt wird.',
            'faq' => [
                ['Wie verschiebe ich eine Gruppe an einen anderen Ort im Baum?', 'Wähle eine andere «Übergeordnete Gruppe» und speichere.'],
                ['Was passiert beim Löschen einer Gruppe?', 'Die Gruppe verschwindet. Die Mitglieder bleiben als Personen erhalten.'],
                ['Warum kann ich «Ist eine Rolle» oder «Ist ein Team» nicht ändern?', 'Das entscheidet die Systemadministration, weil es Rechte vergibt. Mit «Änderung wünschen» schickst du ihr deinen Wunsch; sie gibt ihn frei oder lehnt ihn ab.'],
            ],
        ],
        'small-groups' => [
            'area' => 'people', 'title' => 'Kleingruppen', 'menu' => 'groups', 'routes' => ['people.groups.small', 'people.small.show', 'people.small.create'],
            'intro' => 'Hauskreise, Jugendgruppen und andere Kleingruppen mit Treffzeit und Ort. Sie sind unabhängig vom Gruppenbaum.',
            'faq' => [
                ['Was trage ich bei einer Kleingruppe ein?', 'Name, Art, Wochentag, Zeit, Rhythmus, Ort, Region, Altersgruppe und die freien Plätze. So finden Interessierte die passende Gruppe.'],
                ['Wer darf eine Kleingruppe bearbeiten?', 'Die Leitung der Kleingruppe und das Sekretariat. Leiter bearbeiten genau ihre eigenen Kleingruppen.'],
                ['Wie nehme ich Mitglieder auf?', 'Öffne die Kleingruppe und füge die Person bei «Mitglieder» hinzu. Als Leiter schlägst du die Person vor; das Sekretariat bestätigt die Aufnahme.'],
            ],
        ],
        'groups-requests' => [
            'area' => 'people', 'title' => 'Aufnahmen bestätigen', 'menu' => 'groups', 'can' => ['people.groups.approve'], 'routes' => ['people.groups.requests'],
            'intro' => 'Gruppenleiter schlagen neue Mitglieder vor. Erst mit deiner Bestätigung gehört die Person zur Gruppe, und die Leitung sieht ihre Daten (ohne sensible Felder).',
            'faq' => [
                ['Worauf soll ich achten?', 'Passt die Person zur Gruppe und ist es die richtige Person (gleicher Name)? Im Zweifel frag beim Leiter nach.'],
                ['Warum kann ich eine Aufnahme nicht bestätigen?', 'Die Gruppe verleiht Rechte in easychurch. Solche Aufnahmen bestätigt nur die Systemadministration.'],
                ['Was passiert beim Ablehnen?', 'Der Vorschlag wird verworfen, die Person wird nicht aufgenommen.'],
            ],
        ],
        'groups-changes' => [
            'area' => 'people', 'title' => 'Rollen und Teams bestätigen', 'menu' => 'groups', 'can' => ['people.groups.roles'], 'routes' => ['people.groups.changes'],
            'intro' => 'Angestellte wünschen Änderungen bei «Ist eine Rolle», «Ist ein Team» und der Basisrolle einer Gruppe. Erst mit deiner Freigabe gelten sie.',
            'faq' => [
                ['Warum braucht es hier eine Freigabe?', 'Diese Einstellungen vergeben Rechte an alle Mitglieder der Gruppe. Darum entscheidet die Systemadministration.'],
            ],
        ],

        // ------------------------------------------------------------------ Termine und Reservationen
        'events' => [
            'area' => 'calendar', 'title' => 'Kalender', 'menu' => 'events', 'routes' => ['events.index'],
            'intro' => 'Der Kalender zeigt die Termine der Gemeinde. Rechts schaltest du Termingruppen ein und aus.',
            'faq' => [
                ['Wie blättere ich zum nächsten Monat?', 'Mit den Pfeilen neben dem Monatsnamen. «Heute» bringt dich zurück.'],
                ['Wie blende ich bestimmte Termine aus?', 'Nimm rechts den Haken bei der Termingruppe weg (auf dem Handy über die Lasche «Termingruppen» am rechten Rand). Deine Auswahl merkt sich der Browser.'],
                ['Wie übernehme ich die Termine in meinen Kalender (Handy, Outlook)?', 'Klick oben auf «iCal». Du erhältst eine Kalender-Datei mit den Terminen vom letzten Monat bis ein Jahr voraus. Öffne sie, dann übernimmt dein Kalender die Termine. Für spätere Änderungen lädst du die Datei neu herunter. Deine eigenen Dienste kannst du dagegen fest abonnieren (Dienstplan → Meine Dienste).'],
                ['Wie erfasse ich einen Termin?', 'Wenn du Termine bearbeiten darfst, klickst du auf den Tag oder auf «Termin erfassen».'],
                ['Was bedeutet «publiziert»?', 'Publizierte Termine erscheinen zusätzlich auf der öffentlichen Webseite der Gemeinde.'],
            ],
        ],
        'events-list' => [
            'area' => 'calendar', 'title' => 'Terminliste', 'menu' => 'events', 'routes' => ['events.list'],
            'intro' => 'Alle Termine als Liste: suchen, filtern, sortieren und exportieren. Die Bedienung erklärt «Listen bedienen».',
            'faq' => [
                ['Wie finde ich alle Termine einer Termingruppe in einem Zeitraum?', 'Blende mit dem Filter-Symbol die Filterzeile ein, wähle die Termingruppe und trag den Zeitraum beim Datum ein.'],
                ['Kann ich die Termine ausdrucken?', 'Exportiere die Liste nach Excel und drucke sie von dort, oder speichere sie als Ansicht, um sie immer wieder gleich abzurufen.'],
            ],
        ],
        'event-form' => [
            'area' => 'calendar', 'title' => 'Termin erfassen und bearbeiten', 'menu' => 'events', 'can' => ['events.write'], 'routes' => ['events.create', 'events.edit'],
            'intro' => 'Titel, Datum, Zeit, Ort und Termingruppe. Mit Diensten erscheint der Termin auch im Dienstplan.',
            'faq' => [
                ['Welche Termingruppe wähle ich?', 'Die Gruppe bestimmt Farbe und Filter im Kalender und welche Dienste vorgeschlagen werden. Interne Termingruppen sind nicht öffentlich.'],
                ['Wie mache ich einen Termin über mehrere Tage?', 'Fülle zusätzlich «Bis Datum» aus.'],
                ['Was bewirken die Dienste beim Termin?', 'Mit Diensten erscheint der Termin im Dienstplan unter «Einteilen». Vorbelegt sind die Standard-Dienste der Termingruppe; für diesen Termin kannst du welche abwählen oder hinzufügen.'],
                ['Soll ich «Auf der Webseite publizieren» ankreuzen?', 'Ja, wenn der Termin öffentlich angekündigt werden soll. Der Haken ist nach der Termingruppe vorbelegt.'],
                ['Wie lösche ich einen Termin?', 'Mit «Löschen» unten im Formular. Achtung: Einteilungen im Dienstplan für diesen Termin gehen damit verloren.'],
            ],
        ],
        'finder' => [
            'area' => 'calendar', 'title' => 'Termin finden', 'menu' => 'events', 'can' => [], 'routes' => ['finder.index'],
            'intro' => 'Mit einer Umfrage findest du einen Termin, der möglichst vielen passt: Du schlägst mehrere Daten vor, die anderen sagen zu oder ab.',
            'faq' => [
                ['Wie erstelle ich eine Umfrage?', 'Klick auf «Neue Umfrage», gib Titel, Ort und eine Frist an und trag mit «Weiterer Vorschlag» mehrere Daten und Zeiten ein. Dann «Umfrage erstellen».'],
                ['Wie gebe ich meine Antwort ab?', 'Öffne die Umfrage und wähle pro Vorschlag: ✓ kann, ~ wenn nötig, ✗ kann nicht. Dann «Antwort speichern». Du kannst deine Antwort später ändern.'],
                ['Wie schliesse ich die Umfrage ab?', 'Als Ersteller wählst du unter «Umfrage verwalten» den gewählten Termin (vorgeschlagen ist der mit den meisten Zusagen) und klickst auf «Abschliessen». Wählst du dazu eine Termingruppe, trägt easychurch den Termin gleich in den Kalender ein. Mit «Wieder öffnen» geht die Umfrage weiter.'],
                ['Wer sieht meine Umfrage?', 'Alle Angemeldeten können sie sehen und beantworten.'],
            ],
        ],
        'absences' => [
            'area' => 'calendar', 'title' => 'Abwesenheiten', 'menu' => 'events', 'routes' => ['finder.index?view=absences'],
            'intro' => 'Trag hier ein, wann du nicht da bist, zum Beispiel Ferien. Der Dienstplan teilt dich dann nicht ein.',
            'faq' => [
                ['Wie trage ich meine Ferien ein?', 'Klick auf «Abwesenheit eintragen», wähle «Von» und «Bis» und, wenn du magst, einen Grund. Dann «Eintragen».'],
                ['Wer sieht meinen Grund?', 'Der Grund ist für alle sichtbar. Schreib also nur, was alle wissen dürfen, zum Beispiel «Ferien».'],
                ['Kann ich für jemand anderen eintragen?', 'Nur als Dienstplan-Verantwortlicher. Dann wählst du bei «Für wen?» die Person aus.'],
                ['Wie lösche ich eine Abwesenheit?', 'Mit dem kleinen × neben dem Eintrag.'],
            ],
        ],
        'reservations' => [
            'area' => 'calendar', 'title' => 'Reservationen', 'menu' => 'reservations', 'routes' => ['reservations.index'],
            'intro' => 'Hier siehst du, wann welche Räume und welches Material belegt sind, und reservierst sie selbst.',
            'faq' => [
                ['Wie reserviere ich einen Raum?', 'Klick auf «Reservation erfassen» oder direkt auf einen Tag im Kalender. Wähle Datum und Zeit, ob es für die Gemeinde oder privat ist, die Gruppe, den Zweck und den Raum oder das Material.'],
                ['Warum ist meine Reservation blass oder gestrichelt?', 'Sie ist noch eine <b>Anfrage</b>. Das Sekretariat bestätigt sie; danach erscheint sie normal im Kalender.'],
                ['Was ist der Belegungsplan?', 'Eine Wochenansicht mit allen Räumen untereinander. So siehst du schnell, welcher Raum wann frei ist.'],
                ['Wie zeige ich nur bestimmte Räume an?', 'Nimm rechts den Haken bei den anderen Räumen weg (auf dem Handy über die Lasche «Räume & Infrastruktur» am rechten Rand).'],
                ['Wie sehe ich nur meine Reservationen?', 'Klick oben auf <b>«Meine»</b>: Du siehst nur, was du selber gebucht hast. <b>«Meine Gruppen»</b> zeigt, was für deine Gruppen, Teams und Kleingruppen gebucht ist, egal von wem. Das gilt in Monat, Woche, Plan und Liste; «Alle» hebt die Auswahl auf.'],
                ['Der Raum ist schon belegt. Was nun?', 'Eine Doppelbelegung ist nicht möglich. Wähle eine andere Zeit oder einen anderen Raum, oder sprich dich mit der Person ab, die reserviert hat: Fahr dazu mit der Maus über die Reservation und klick auf das <b>Couvert</b>.'],
                ['Wie sehe ich, wer reserviert hat?', 'Fahr mit der Maus über die Reservation. Ab der Stufe Mitglied steht dort «Gebucht von». In der Liste steht der Name direkt bei der Reservation.'],
                ['Wie stelle ich eine Rückfrage zu einer Reservation?', 'Fahr mit der Maus über die Reservation (in jeder Ansicht) und klick auf das <b>Couvert</b>, das dann erscheint. Schreib deine Frage und «Rückfrage senden». Sie geht an die Person, die reserviert hat; hat diese kein Konto, ans Sekretariat. Die Antwort findest du im Austausch unter «Privat», die Glocke oben rechts zeigt neue Nachrichten.'],
            ],
        ],
        'reservation-form' => [
            'area' => 'calendar', 'title' => 'Reservation erfassen', 'menu' => 'reservations', 'routes' => ['reservations.create'],
            'intro' => 'Datum und Zeit angeben, Gemeinde oder privat wählen, kurz den Zweck nennen und Raum oder Material ankreuzen.',
            'faq' => [
                ['Wann wähle ich «Gemeinde», wann «Privat»?', '«Gemeinde» gilt für alles, was zur Gemeinde gehört: Gruppen, Teams, Anlässe, Sitzungen. «Privat» wählst du für eigene Anlässe, zum Beispiel ein Geburtstagsfest.'],
                ['Welche Gruppen kann ich auswählen?', 'Die Gruppen, Teams und Kleingruppen, in denen du dabei bist oder die du leitest. Wer Reservationen verwaltet oder Personen ansehen darf, sieht alle. Fehlt das Feld, bist du in keiner Gruppe eingetragen. Bei «Privat» ist keine Gruppe nötig.'],
                ['Wer sieht, für wen ich reserviert habe?', 'Alle ab der Stufe Mitglied sehen die Gruppe bzw. «Privat» und den Zweck. Besucher sehen nur Raum und Zeit.'],
                ['Wird meine Reservation sofort gültig?', 'Wenn du Reservationen verwalten darfst, ja. Sonst ist sie eine Anfrage, die das Sekretariat bestätigt.'],
                ['Warum kann ich Name, E-Mail und Telefon nicht ändern?', '«Gebucht von» kommt automatisch aus deinem Konto. So ist immer klar, wer reserviert hat, und das Sekretariat erreicht dich bei Rückfragen. Stimmt etwas nicht, ändere es unter «Mein Profil». Nur wenn keine Telefonnummer hinterlegt ist, kannst du hier eine eintragen. E-Mail und Telefon sehen nur die Verantwortlichen.'],
                ['Kann ich für eine andere Person reservieren?', 'Ja, wenn du das Recht «Reservationen für andere Personen buchen» hast (standardmässig Gemeindeleitung, Angestellte und Administration). Tippe unter «Gebucht von» den Namen und wähle die Person aus den Vorschlägen. Die Reservation gehört dann dieser Person: Sie sieht sie unter «Meine» und bekommt die Rückfragen. Das Sekretariat sieht zusätzlich, wer sie eingetragen hat.'],
                ['Wie wähle ich einen Raum?', 'Die Räume sind wie ein <b>Haus</b> gezeichnet: oben das Obergeschoss, in der Mitte das Erdgeschoss, unter dem Boden das Untergeschoss. Tipp auf einen Raum, dann geht dort das Licht an und er ist ausgewählt. Nochmals tippen wählt ihn wieder ab. Beamer und anderes Material stehen unter dem Haus.'],
                ['Kann ich mehrere Räume auf einmal reservieren?', 'Ja, tipp auf alle benötigten Räume und Materialien. Unter dem Haus steht, was du ausgewählt hast.'],
                ['Warum sind zwei Räume in einem Feld?', 'Diese Räume lassen sich nur <b>zusammen</b> buchen, weil man sich sonst in die Quere kommt. Du buchst mit einem Tipp beide. Die Namen darunter führen zu den Angaben jedes Raums.'],
                ['Warum kann ich einen Raum nicht anwählen?', 'Er ist zur gewählten Zeit schon <b>belegt</b>; die Zeit steht im Raum. Belegt ist er auch, wenn jemand ihn zusammen mit einem anderen Raum gebucht hat. Ändere Datum oder Zeit, dann wird die Anzeige sofort neu geprüft. Bei <b>angefragt</b> liegt erst eine unbestätigte Anfrage vor, du kannst den Raum trotzdem anfragen.'],
            ],
        ],
        'rooms' => [
            'area' => 'calendar', 'title' => 'Räume im Haus', 'menu' => 'reservations', 'routes' => ['rooms.index', 'rooms.show'],
            'intro' => 'Alle Räume als Haus mit Stockwerken, auch solche, die man nicht buchen kann (gestrichelt). Jeder Raum hat eine eigene Seite mit Verantwortlichen, Raumordnung und Plan.',
            'faq' => [
                ['Was finde ich auf der Seite eines Raums?', 'Beschreibung, <b>Raumordnung</b> (PDF und Fotos, wie alles stehen soll), <b>Situationsplan und Gebäudeplan</b>, die Raumverantwortlichen und die nächsten Reservationen. Mit «Diesen Raum buchen» reservierst du ihn direkt.'],
                ['Warum kann ich einen Raum nicht einzeln buchen?', 'Manche Räume gehören zusammen, zum Beispiel Küche und Cafeteria. Unter «Buchen» steht, mit welchen Räumen zusammen er reserviert wird. Andere Räume sind gar nicht buchbar, haben aber trotzdem Verantwortliche und eine Raumordnung.'],
                ['Wer ist verantwortlich?', 'Entweder eine Person, auf Wunsch mit <b>Stellvertretung</b>, oder eine ganze <b>Gruppe</b> bzw. ein Team. Wer Räume und Material verwalten darf, trägt das auf der Seite des Raums unter «Verantwortlich» ein.'],
                ['Ich bin verantwortlich. Was kann ich tun?', 'Du änderst Beschreibung, Raumordnung und Pläne selber. Dafür brauchst du kein weiteres Recht.'],
                ['Bekomme ich eine E-Mail, wenn mein Raum gebucht wird?', 'Ja, sobald eine Buchung gültig ist, und auch, wenn eine gültige Buchung wegfällt. Werden mehrere Räume zusammen gebucht, bekommen die Verantwortlichen aller dieser Räume eine E-Mail. Willst du das nicht, nimm auf der Seite des Raums den Haken bei «Mir eine E-Mail schicken» weg. Das gilt nur für dich, die anderen Verantwortlichen entscheiden selber. Für eigene Buchungen kommt keine E-Mail.'],
                ['Was ist das Symbol neben dem Raumnamen?', 'Das <b>Raumsymbol</b> zeigt die Form des Raums, in seiner Farbe. Verantwortliche laden es auf der Seite des Raums unter «Raumsymbol» als SVG-Datei hoch.'],
                ['Welche Dateien kann ich hinterlegen?', 'PDF und Bilder (JPG, PNG, WebP) bis 10 MB. Fotos werden automatisch verkleinert, und der Aufnahmeort wird entfernt.'],
            ],
        ],
        'reservations-list' => [
            'area' => 'calendar', 'title' => 'Reservationsliste', 'menu' => 'reservations', 'routes' => ['reservations.list'],
            'intro' => 'Alle Reservationen als Liste zum Suchen, Filtern und Exportieren.',
            'faq' => [
                ['Wie bestätige ich offene Anfragen?', 'Im Kalender stehen bei Anfragen die Knöpfe «Bestätigen» und «Ablehnen» (nur mit dem Recht, Reservationen zu verwalten).'],
            ],
        ],

        // ------------------------------------------------------------------ Dienstplan
        'rota' => [
            'area' => 'rota', 'title' => 'Öffentlicher Dienstplan', 'menu' => 'rota', 'routes' => ['rota.index?view=public', 'rota.index'],
            'intro' => 'Wer hat wann welchen Dienst? Jeder kommende Anlass ist eine Karte. Tipp darauf, und du siehst alle Dienste und die eingeteilten Personen.',
            'faq' => [
                ['Was bedeutet «Als Nächstes»?', 'So ist der nächste Anlass mit Diensten markiert. Seine Karte ist schon aufgeklappt.'],
                ['Wo sind die vergangenen Anlässe?', 'Was gestern oder früher war, wird hier ausgeblendet. Angezeigt werden die Anlässe von heute bis in einem Jahr. Ältere Einteilungen findest du unter Dienstplan → «Liste».'],
                ['Was bedeutet der Strich bei einem Dienst?', 'Für diesen Dienst ist noch niemand eingeteilt.'],
                ['Wie drucke ich den Dienstplan?', 'Klapp die Anlässe auf, die du brauchst, oder klick auf «Alle aufklappen». Dann oben rechts auf «Drucken». Gedruckt werden nur die aufgeklappten Karten.'],
                ['Ich kann an meinem Dienst nicht. Was tun?', 'Geh zu Dienstplan → <b>Meine Dienste</b> und tipp beim Dienst auf <b>«Ersatz suchen»</b>. Dein Team wird angefragt. Wer übernimmt, steht automatisch im Plan.'],
                ['Wie sehe ich nur meine eigenen Dienste?', 'Unter Dienstplan → «Meine Dienste».'],
            ],
        ],
        'rota-mine' => [
            'area' => 'rota', 'title' => 'Meine Dienste', 'menu' => 'rota', 'routes' => ['rota.index?view=mine'],
            'intro' => 'Alle deine kommenden Einsätze auf einen Blick.',
            'faq' => [
                ['Ich kann an einem Dienst nicht. Was tun?', 'Tipp beim Dienst auf <b>«Ersatz suchen»</b>. Alle verfügbaren Personen aus dem Team werden angefragt. Mehr dazu bei «Dienstbörse».'],
                ['Warum fehlt ein Dienst, den ich habe?', 'Vielleicht wurdest du unter einem anderen Namen eingeteilt, zum Beispiel als Gast. Melde dich bei der Person, die den Dienstplan macht.'],
                ['Wie bekomme ich meine Dienste in meinen Kalender?', 'Siehe «Dienste im eigenen Kalender» weiter unten auf der Seite.'],
            ],
        ],
        'rota-swaps' => [
            'area' => 'rota', 'title' => 'Dienstbörse', 'menu' => 'rota', 'routes' => ['rota.swaps', 'rota.swaps.create'],
            'intro' => 'Du kannst an einem Dienst nicht? Hier findest du Ersatz aus deinem Team, und hier hilfst du anderen aus.',
            'faq' => [
                ['Wie suche ich Ersatz?', 'Geh zu <b>Meine Dienste</b> und tipp beim Dienst auf <b>«Ersatz suchen»</b>. Schreib, wenn du willst, einen kurzen Hinweis dazu und starte die Anfrage. Bis jemand übernimmt, bleibst du eingeteilt.'],
                ['Wer wird angefragt?', 'Alle aus dem Team dieses Dienstes, die an dem Tag verfügbar sind: nicht abwesend, nicht «Nein» bei der Verfügbarkeit und noch kein Dienst am selben Tag. Wer kein Konto hat, kann nicht angefragt werden.'],
                ['Wie übernehme ich einen Dienst?', 'Tipp bei der Anfrage auf <b>«Übernehmen»</b>. Wer zuerst tippt, bekommt den Dienst und steht sofort im Plan.'],
                ['Wie funktioniert das Abtauschen?', 'Kreuz vor dem Übernehmen <b>«Abtauschen»</b> an und wähle einen deiner Dienste. Die andere Person übernimmt ihn dafür. Zur Auswahl stehen nur Termine, die sie bei der Anfrage freigegeben hat. Darum braucht es keine weitere Bestätigung.'],
                ['Welche Mails bekomme ich?', 'Eine kurze Mail, wenn jemand Ersatz sucht, und eine zweite, sobald der Dienst übernommen ist. Antworten kannst du nur hier in easychurch, der Link steht in der Mail.'],
                ['Ich habe «Kann nicht» getippt und kann jetzt doch.', 'Solange niemand übernommen hat, steht die Anfrage noch hier und du kannst sie übernehmen.'],
                ['Was, wenn niemand kann?', 'Haben alle abgesagt, bekommst du eine Mail. Du bleibst eingeteilt; melde dich bei der Person, die den Dienstplan macht.'],
            ],
        ],
        'rota-ical-own' => [
            'area' => 'rota', 'title' => 'Dienste im eigenen Kalender', 'menu' => 'rota',
            'intro' => 'Mit deinem persönlichen Link erscheinen deine Dienste automatisch in deiner Kalender-App (iPhone, Android, Outlook).',
            'faq' => [
                ['Wie richte ich das ein?', 'Klick auf «Link anzeigen und kopieren». Füge den Link in deiner Kalender-App als neuen <b>abonnierten Kalender</b> ein (iPhone: Einstellungen → Kalender → Accounts → Abonnierter Kalender; Outlook: Kalender hinzufügen → Aus dem Internet; Google: Andere Kalender → Per URL).'],
                ['Wie schnell erscheinen Änderungen?', 'Kalender-Apps holen abonnierte Kalender von selbst neu, meist alle paar Stunden. Das bestimmt die App, nicht easychurch.'],
                ['Ich habe den Link aus Versehen weitergegeben. Was tun?', 'Klick auf «Erneuern». Der alte Link funktioniert dann nicht mehr; trag den neuen in deiner Kalender-App ein.'],
            ],
        ],
        'rota-consensus' => [
            'area' => 'rota', 'title' => 'Verfügbarkeit', 'menu' => 'rota', 'routes' => ['rota.consensus'],
            'intro' => 'Gib pro Termin an, ob du Einsatz leisten kannst. Die Verantwortlichen sehen deine Antwort beim Einteilen.',
            'faq' => [
                ['Was bedeuten Ja, Vielleicht und Nein?', '<b>Ja</b>: Ich kann gerne. <b>Vielleicht</b>: Wenn nötig. <b>Nein</b>: Ich kann nicht. Deine Antwort gilt für alle Dienste an diesem Termin. Bei «Nein» teilt dich die Automatik nicht ein.'],
                ['Was heisst «höchstens pro Monat»?', 'Damit sagst du pro Dienst, wie oft du höchstens im Monat eingeteilt werden möchtest. «Keine Vorgabe» heisst ohne Grenze, «0» heisst bis auf Weiteres gar nicht.'],
                ['Ich bin drei Wochen in den Ferien. Muss ich jeden Termin einzeln auf Nein setzen?', 'Nein. Trag die Ferien einmal unter Termine → Abwesenheiten ein. Dann wirst du in dieser Zeit nicht eingeteilt.'],
                ['Werden meine Antworten gespeichert?', 'Ja, sofort beim Klick. Ein zweiter Klick auf die gleiche Antwort nimmt sie zurück. Die Vorgabe «höchstens pro Monat» speicherst du mit «Speichern».'],
            ],
        ],
        'rota-edit' => [
            'area' => 'rota', 'title' => 'Einteilen', 'menu' => 'rota', 'can' => ['rota.write'], 'routes' => ['rota.index?view=edit'],
            'intro' => 'Hier teilst du Personen den Diensten zu: pro Termin eine Karte mit allen Diensten.',
            'faq' => [
                ['Wie teile ich jemanden ein?', 'Tipp in das Feld «+» beim Dienst einen Namen und wähle die Person aus. Oder zieh die Person rechts aus der Liste des Dienstes auf den Termin (Drag &amp; Drop). Auf dem Handy tippst du zuerst auf den Termin, dann am rechten Rand auf die Lasche «Personen» und dort auf den Namen.'],
                ['Was bedeuten die Farben bei den Namen?', 'Fahr mit der Maus über einen Termin, dann färben sich die Namen rechts: <b>grün</b> = kann, <b>gelb</b> = vielleicht, <b>grau</b> = kann nicht (aus «Verfügbarkeit»), <b>rot</b> = abwesend. Ein <b>!</b> heisst: an diesem Tag schon eingeplant. Ein ★ markiert Leiter des Teams.'],
                ['Wie teile ich ein ganzes Team ein?', 'Zieh das Team (oben in der Liste des Dienstes, mit ⠿ markiert) auf den Dienst beim Termin. Alle Mitglieder werden eingeteilt.'],
                ['Kann ich jemanden einteilen, der nicht in easychurch erfasst ist?', 'Ja, tipp den Namen ins Feld und bestätige mit <kbd>Enter</kbd>, ohne eine Person auszuwählen. Der Name steht dann als Gast im Dienstplan, ohne Verfügbarkeit und ohne Kalender-Abo.'],
                ['Wie entferne ich eine Einteilung?', 'Mit dem kleinen × neben dem Namen.'],
                ['Ein Termin oder ein Dienst fehlt.', 'Klick beim Termin auf das Bearbeiten-Symbol und füge den Dienst hinzu. Damit ein Termin hier erscheint, braucht er mindestens einen Dienst.'],
            ],
        ],
        'rota-overview' => [
            'area' => 'rota', 'title' => 'Planungsübersicht', 'menu' => 'rota', 'can' => ['rota.write'], 'routes' => ['rota.index?view=overview'],
            'intro' => 'Pro Dienst eine Tabelle: Personen in den Zeilen, Termine in den Spalten. So planst du mehrere Monate auf einmal und siehst, wer wie oft dran ist.',
            'faq' => [
                ['Wie teile ich hier ein?', 'Klick auf einen Kreis: Die Person wird eingeteilt; nochmals klicken teilt sie wieder aus.'],
                ['Was zeigen die Farben der Felder?', 'Die Antwort aus «Verfügbarkeit»: <b>grün</b> = Ja, <b>gelb</b> = Vielleicht, <b>grau</b> = Nein. <b>Rot</b> heisst abwesend – fahr mit der Maus darüber, um den Grund zu sehen. Leere Felder ohne Kreis: Dieser Dienst gibt es an diesem Termin nicht.'],
                ['Was bedeutet die Spalte «Anzahl Dienste»?', 'Wie oft die Person in diesem Dienst im angezeigten Zeitraum eingeteilt ist. Die Zahl beim Namen zählt alle Dienste der Person im Zeitraum zusammen.'],
                ['Wie wähle ich Zeitraum und Dienste?', 'Oben stellst du den Zeitraum (zum Beispiel drei Monate) und die Dienste ein und klickst auf «Anzeigen».'],
            ],
        ],
        'rota-auto' => [
            'area' => 'rota', 'title' => 'Automatisch einteilen', 'menu' => 'rota', 'can' => ['rota.write'],
            'intro' => 'easychurch schlägt eine Einteilung für alle künftigen Termine im angezeigten Zeitraum vor. Der Vorschlag ist ein <b>Entwurf</b>, den du prüfst und dann annimmst oder verwirfst.',
            'faq' => [
                ['Nach welchen Regeln teilt die Automatik ein?', '<ul><li>Niemand, der abwesend ist oder «Nein» gesagt hat.</li><li>Höchstens ein Dienst pro Person und Tag.</li><li>Die Vorgabe «höchstens pro Monat» jeder Person wird eingehalten.</li><li>Wer in den letzten 12 Monaten weniger Dienste hatte, kommt zuerst dran.</li></ul>'],
                ['Warum ist der Knopf grau?', 'Wähle mindestens einen und höchstens fünf Dienste aus. Bei «Alle» oder mehr als fünf Diensten ist die Automatik gesperrt.'],
                ['Wie viele Personen teilt sie pro Termin ein?', 'So viele, wie beim Dienst unter «Personen pro Termin» steht. Bei 0 wird der Dienst nicht automatisch eingeteilt.'],
                ['Wie erkenne ich die Vorschläge?', 'Vorschläge aus dem Entwurf sind besonders markiert. Ein Klick entfernt einen einzelnen Vorschlag.'],
                ['Was passiert mit «Entwurf annehmen» und «Verwerfen»?', '«Entwurf annehmen» übernimmt alle Vorschläge als echte Einteilungen. «Verwerfen» löscht den Entwurf; bestehende Einteilungen bleiben unverändert.'],
                ['Ich habe den Zeitraum geändert. Was passiert mit dem Entwurf?', 'Es gibt immer nur einen Entwurf. Mit «Entwurf anpassen» wird er an den neuen Zeitraum bzw. die neue Auswahl angepasst.'],
            ],
        ],
        'rota-duties' => [
            'area' => 'rota', 'title' => 'Dienste verwalten', 'menu' => 'rota', 'can' => ['rota.write'], 'routes' => ['rota.duties', 'rota.duties.create', 'rota.duties.edit'],
            'intro' => 'Ein Dienst ist eine Art der Mitarbeit an einem Anlass, zum Beispiel Technik, Kaffee oder Moderation. Ihm werden Teams oder einzelne Personen zugeteilt.',
            'faq' => [
                ['Wie lege ich einen neuen Dienst an?', 'Mit «Neuer Dienst». Gib einen Namen ein, wähle die Termingruppen, bei denen er automatisch erscheint, und die Teams, deren Mitglieder eingeteilt werden können.'],
                ['Was ist der «Hinweis für die Mitarbeiter»?', 'Ein Text, der auf der Seite «Verfügbarkeit» beim Dienst erscheint, zum Beispiel «Bitte 30 Minuten vorher da sein».'],
                ['Was bewirkt «Reihenfolge»?', 'Kleinere Zahl = weiter oben beim Einteilen und in den Exporten.'],
                ['Was bedeutet «Personen pro Termin»?', 'So viele Personen teilt die Automatik pro Termin ein. 0 heisst: nicht automatisch einteilen.'],
                ['Kann ich einzelne Personen ohne Team zuteilen?', 'Ja, unter «Personen» fügst du sie direkt hinzu.'],
            ],
        ],
        'rota-ical' => [
            'area' => 'rota', 'title' => 'iCal-Links verteilen', 'menu' => 'rota', 'can' => ['rota.write'], 'routes' => ['rota.ical'],
            'intro' => 'Hier erzeugst du für Mitarbeiter den persönlichen Kalender-Link, zum Beispiel wenn jemand das selbst nicht schafft.',
            'faq' => [
                ['Wie gebe ich jemandem den Link?', 'Klick bei der Person auf «Link erzeugen» bzw. «Link kopieren» und schick ihn ihr. Der Link ist geheim: Wer ihn kennt, sieht die Einsätze dieser Person.'],
                ['Was macht «Erneuern»?', 'Es erzeugt einen neuen Link; der alte funktioniert nicht mehr. Nötig, wenn ein Link in falsche Hände geraten ist.'],
            ],
        ],
        'rota-settings' => [
            'area' => 'rota', 'title' => 'Dienstplan-Einstellungen', 'menu' => 'rota', 'routes' => ['rota.settings'],
            'intro' => 'Hier stellst du ein, wie der Dienstplan für dich aussieht.',
            'faq' => [
                ['Was ist die «Standard-Ansicht»?', 'Die Seite, die erscheint, wenn du im Menü oder im Portal auf «Dienstplan» klickst, zum Beispiel «Meine Dienste».'],
                ['Was bewirken «Namensformat» und «Sortieren nach»?', 'Das Namensformat bestimmt, wie die Namen beim Einteilen erscheinen (zum Beispiel «Anna Muster» oder «Anna M.»). «Personen-Auswahl sortieren nach» ordnet die Liste nach Vor- oder Nachname.'],
                ['Warum kann ich manche Einstellungen nicht ändern?', 'Die globalen Einstellungen (zum Beispiel was andere in der Verfügbarkeit sehen) ändert die Systemadministration.'],
            ],
        ],
        'rota-list' => [
            'area' => 'rota', 'title' => 'Dienstplan als Liste', 'menu' => 'rota', 'routes' => ['rota.list'],
            'intro' => 'Alle Einteilungen als Liste: suchen, filtern, sortieren und nach Excel exportieren.',
            'faq' => [
                ['Wie sehe ich alle Einsätze einer Person?', 'Tipp den Namen ins Suchfeld oder filtere die Spalte «Person».'],
            ],
        ],

        // ------------------------------------------------------------------ Austausch
        'chat' => [
            'area' => 'chat', 'title' => 'Austausch', 'menu' => 'chat', 'routes' => ['chat.index', 'chat.show'],
            'intro' => 'Kanäle für Rückmeldungen, Ideen und Hilfe – ähnlich wie in Microsoft Teams. Links die Kanäle, rechts der Inhalt.',
            'faq' => [
                ['Wie schreibe ich eine Nachricht?', 'Wähle links einen Kanal, schreib unten ins Feld und drück <kbd>Enter</kbd>. Für eine neue Zeile drückst du <kbd>Umschalt</kbd>+<kbd>Enter</kbd>.'],
                ['Wie spreche ich jemanden direkt an?', 'Tipp <b>@</b> und die ersten Buchstaben des Namens und wähle die Person aus der Liste.'],
                ['Wie verlinke ich eine Gruppe oder einen Raum?', 'Tipp <b>#</b> und den Namen und wähle den Eintrag aus der Liste. Das ist nur ein Link, niemand wird benachrichtigt.'],
                ['Bekommt die Person eine Benachrichtigung?', 'Bei einer Erwähnung im Kanal noch nicht; der Name wird hervorgehoben. Private Nachrichten und Rückfragen (unten links unter «Privat») melden sich mit der Glocke oben rechts und per E-Mail.'],
                ['Welche Arten von Kanälen gibt es?', '<b>Unterhaltung</b> (zum Beispiel Feedback): Nachrichten wie in einem Chat. <b>Ideen</b>: Vorschläge, über die alle abstimmen. <b>Support</b>: Tickets für Fragen und Probleme.'],
                ['Kann ich meine Nachricht löschen?', 'Ja, deine eigenen Nachrichten. Fremde Beiträge löscht nur die Administration.'],
                ['Wer richtet neue Kanäle ein?', 'Die Administration unter Administration → Austausch-Kanäle.'],
            ],
        ],
        'chat-private' => [
            'area' => 'chat', 'title' => 'Private Chats und Rückfragen', 'routes' => ['chat.private.index', 'chat.private.show', 'chat.private.create'],
            'intro' => 'Hier schreibst du einer oder mehreren Personen direkt. Auch Rückfragen zu einer Reservation stehen hier. Nur die Beteiligten sehen einen Chat.',
            'faq' => [
                ['Wie beginne ich einen neuen Chat?', 'Klick links unter «Privat» auf <b>Neuer Chat</b>. Gib einen Namen ein und wähle die Person aus der Liste. Für einen Chat zu mehreren wählst du weitere Personen. Schreib deine Nachricht und klick auf «Senden». Neue Chats beginnen kannst du ab Stufe Mitglied, wenn der Austausch für dich freigeschaltet ist.'],
                ['Wozu dient das Thema?', 'Das Thema ist freiwillig und wird zum Titel des Chats. Ohne Thema heisst der Chat wie die beteiligten Personen. Schreibst du einer einzelnen Person ohne Thema, geht euer bisheriger Chat weiter.'],
                ['Warum finde ich eine Person nicht?', 'Du kannst nur Personen wählen, die ein Konto haben und mindestens Mitglied sind. Gäste und gesperrte Konten erscheinen nicht.'],
                ['Woher weiss ich, dass eine Nachricht auf mich wartet?', 'Die <b>Glocke</b> oben rechts zeigt eine rote Zahl. Klick darauf, um die neuen Nachrichten zu sehen. Ohne Zahl gibt es nichts Neues. Zusätzlich bekommst du eine E-Mail, wenn du die Nachricht nicht vorher gelesen hast.'],
                ['Wie oft bekomme ich E-Mails?', 'easychurch sammelt neue Nachrichten und schickt dir spätestens nach der Zeit, die du unter <b>Mein Profil → Benachrichtigung per E-Mail</b> wählst, eine E-Mail: 5, 15 oder 30 Minuten, 1 oder 3 Stunden (Standard: 1 Stunde). Die Nachricht selbst steht nicht im Mail; du liest und beantwortest sie hier.'],
                ['Wie antworte ich?', 'Schreib unten ins Feld und drück <kbd>Enter</kbd>. Für eine neue Zeile drückst du <kbd>Umschalt</kbd>+<kbd>Enter</kbd>.'],
                ['Wie gebe ich einem Chat einen anderen Namen?', 'Klick oben im Chat auf <b>Umbenennen</b>, schreib den Namen und klick auf «Speichern». Der neue Name gilt für alle Beteiligten. Lässt du das Feld leer, heisst der Chat wieder wie die beteiligten Personen.'],
                ['Wie hole ich weitere Personen in einen Chat?', 'Tipp im Nachrichtenfeld <b>@</b> und den Namen und wähle die Person aus der Liste. Steht dort «wird hinzugefügt», gehört sie dazu, sobald du die Nachricht sendest. Sie sieht den Chat ab dieser Nachricht, nicht den früheren Verlauf.'],
                ['Wie verlinke ich eine Gruppe oder einen Raum?', 'Tipp <b>#</b> und den Namen eines Teams, einer Gruppe, eines Raums oder von Material und wähle den Eintrag aus der Liste. Das ist nur ein Link; niemand bekommt deswegen eine Nachricht. Das geht auch in den Kanälen, bei Ideen und in Tickets.'],
                ['Warum kann ich einen Link mit # nicht anklicken?', 'Dann darfst du diese Gruppe nicht ansehen, oder es gibt sie nicht mehr. Du siehst nur den Namen, den jemand geschrieben hat.'],
                ['Was passiert beim Archivieren?', 'Der Chat verschwindet aus deiner Liste und liegt unten im <b>Archiv</b>. Das gilt nur für dich, die anderen sehen ihn weiterhin. Schreibt jemand eine neue Nachricht, erscheint er wieder in deiner Liste.'],
                ['Kann die Administration meine privaten Nachrichten lesen?', 'Nein, in easychurch sehen nur die Beteiligten eine Unterhaltung.'],
            ],
        ],
        'chat-ideas' => [
            'area' => 'chat', 'title' => 'Ideen', 'menu' => 'chat',
            'intro' => 'Hier sammeln wir Vorschläge, was easychurch (oder die Gemeinde) besser machen kann. Alle können abstimmen.',
            'faq' => [
                ['Wie bringe ich eine Idee ein?', 'Gib einen Titel in einem Satz ein, beschreibe die Idee kurz und klick auf «Idee speichern».'],
                ['Wie stimme ich ab?', 'Mit 👍 oder 👎. Jede Person hat eine Stimme; nochmals drücken nimmt sie zurück.'],
                ['Was bedeuten die Status Erkannt, Eingeplant, Umgesetzt, Abgelehnt?', 'So weit ist die Idee. Fahr mit der Maus über den Status, um den Kommentar der Administration dazu zu lesen.'],
                ['Wie sortiere ich?', 'Wähle «Beliebteste» oder «Neueste».'],
            ],
        ],
        'chat-tickets' => [
            'area' => 'chat', 'title' => 'Support-Tickets', 'menu' => 'chat', 'routes' => ['chat.items.show', 'chat.tickets.list'],
            'intro' => 'Hast du ein Problem oder eine Frage, eröffnest du ein Ticket. Die zuständigen Personen kümmern sich darum und antworten dir im Ticket.',
            'faq' => [
                ['Wie eröffne ich ein Ticket?', 'Wähle die Kategorie, beschreibe in einem Satz, worum es geht, und erkläre in der Beschreibung: Was hast du gemacht? Was ist passiert? Was hast du erwartet? Dann «Ticket eröffnen».'],
                ['Wer sieht mein Ticket?', 'Nur du, die zuständigen Personen der Kategorie (Moderatoren) und die Administration.'],
                ['Was bedeuten die Status?', '<b>Offen</b>: noch nicht bearbeitet. <b>In Arbeit</b>: jemand kümmert sich. <b>Rückfrage</b>: Wir brauchen eine Antwort von dir – schau ins Ticket. <b>Erledigt</b>: abgeschlossen.'],
                ['Was bedeutet die Nummer wie #20270001?', 'Jahr und laufende Nummer. Nenn sie, wenn du jemanden auf das Ticket ansprichst.'],
                ['Was sehe ich als Moderator?', 'Alle Tickets deiner Kategorien als Board. Zieh eine Karte in eine andere Spalte, um den Status zu ändern, oder schalte auf die Liste um.'],
            ],
        ],

        // ------------------------------------------------------------------ Weitere Seiten
        'info' => [
            'area' => 'more', 'title' => 'Infoseiten', 'routes' => ['info.show'],
            'intro' => 'Infoseiten enthalten wichtige Informationen und Anleitungen der Gemeinde.',
            'faq' => [
                ['Wer schreibt die Infoseiten?', 'Das Sekretariat unter Administration → Infoseiten.'],
                ['Eine Angabe stimmt nicht mehr. Wem melde ich das?', 'Dem Sekretariat oder mit einem Ticket im Austausch.'],
            ],
        ],
        'embedded' => [
            'area' => 'more', 'title' => 'Eingebettete Seiten und Dateiablage', 'menu' => 'member', 'routes' => ['links.show', 'synology.show'],
            'intro' => 'Manche Menüpunkte zeigen Seiten ausserhalb von easychurch, zum Beispiel die Dateiablage. Sie erscheinen im Rahmen von easychurch.',
            'faq' => [
                ['Die Seite bleibt leer oder verlangt eine Anmeldung.', 'Melde dich einmal über das Gemeinde-Login an. Hilft das nicht, öffne die Seite über das Symbol «in neuem Fenster» und melde den Fehler mit einem Ticket.'],
                ['Warum sehe ich die Dateiablage nicht?', 'Die Dienste der Dateiablage sieht nur, wer sich schon einmal über das Gemeinde-Login angemeldet hat.'],
            ],
        ],
        'apps' => [
            'area' => 'more', 'title' => 'Zusatz-Apps (Plugins)', 'menu' => 'member', 'routes' => ['apps.show'],
            'intro' => 'Plugins sind Zusatz-Apps, die in easychurch eingebaut sind, zum Beispiel für den Kartendruck. Wo sie im Menü stehen, legt die Administration fest.',
            'faq' => [
                ['Warum sehe ich ein Plugin nicht?', 'Jedes Plugin braucht ein eigenes Recht. Brauchst du es für deine Aufgabe, frag die Administration.'],
                ['Muss ich mich im Plugin nochmals anmelden?', 'Nein, du bist automatisch mit deinem easychurch-Konto angemeldet.'],
            ],
        ],

        // ------------------------------------------------------------------ Administration
        'admin-pages' => [
            'area' => 'admin', 'title' => 'Infoseiten und Links verwalten', 'menu' => 'admin', 'can' => ['portal.pages.manage'], 'routes' => ['admin.pages', 'admin.pages.create', 'admin.pages.edit'],
            'intro' => 'Seiten und externe Links erscheinen als Kacheln im Portal – je nach Sichtbarkeit für alle, für Angemeldete oder für Mitarbeiter.',
            'faq' => [
                ['Wie formatiere ich den Text?', 'Mit Markdown: <code>**fett**</code>, <code>*kursiv*</code>, <code># Titel</code>, <code>- Aufzählung</code>. Mit «Vorschau» siehst du das Ergebnis vor dem Speichern.'],
                ['Wie füge ich einen Link als Kachel ins Portal ein?', 'Unter «Neuer Link»: Titel, Adresse und kurze Beschreibung. Jeder Link wird eine eigene Kachel.'],
            ],
        ],
        'admin-news' => [
            'area' => 'admin', 'title' => 'News', 'menu' => 'admin', 'can' => ['portal.pages.manage'], 'routes' => ['admin.news'],
            'intro' => 'News erscheinen auf der Übersicht und als Kachel im Portal.',
            'faq' => [
                ['Wie schreibe ich eine News?', 'Leg eine neue an und gib Titel, Untertitel, Datum und Text ein. Einfaches HTML ist erlaubt, zum Beispiel &lt;b&gt; für fett oder &lt;a&gt; für Links.'],
                ['Wie lange bleibt eine News sichtbar?', 'Bis du sie ausblendest oder löschst. Mit «Reihenfolge» bestimmst du, welche News zuerst erscheint.'],
            ],
        ],
        'admin-users' => [
            'area' => 'admin', 'title' => 'Benutzer', 'menu' => 'admin', 'can' => ['admin.users'], 'routes' => ['admin.users', 'admin.users.show', 'admin.users.synology'],
            'intro' => 'Alle Konten, die sich schon einmal angemeldet haben, mit Stufe, verknüpfter Person und Rollen.',
            'faq' => [
                ['Warum hat ein Benutzer nur die Stufe «Registriert»?', 'Mit dem Konto ist keine Person verknüpft. Verknüpfe es bei der Person unter «Benutzer». Danach ergibt sich die Stufe automatisch aus ihren Gruppen.'],
                ['Kann ich die Stufe von Hand setzen?', 'Nein, nur «Administrator». Alle anderen Stufen kommen aus den Gruppen der verknüpften Person.'],
                ['Warum kann ich eine Rolle oder einen Zugang nicht ändern?', 'Niemand gibt mehr Rechte weiter, als er selbst hat, und niemand ändert die eigenen. Enthält eine Rolle Rechte, die dir fehlen, oder hat eine Person mehr Rechte als du, macht das ein Administrator.'],
                ['Jemand hat das Handy für den zweiten Faktor verloren. Was tun?', 'Administratoren sehen beim Konto den Knopf «Zweiten Faktor entfernen». Prüf vorher persönlich, ob die Anfrage wirklich von dieser Person kommt. Beim eingebauten Administrator geht es über ein neues Passwort in der <code>.env</code> (siehe Installationsanleitung).'],
                ['Was ist eine E-Mail-Abweichung?', 'Die E-Mail in easychurch unterscheidet sich von der im Gemeinde-Login. Entscheide auf der Benutzerseite, welche gilt.'],
                ['Was macht «Identität annehmen»?', 'Du siehst easychurch so, wie dieser Benutzer es sieht – hilfreich beim Support. Vor jeder Änderung kommt eine Warnung, und im Protokoll steht, dass du im Namen der Person gehandelt hast. Mit «Zurück zu meinem Konto» beendest du das.'],
                ['Was zeigt der Tab «Synology-Benutzer»?', 'Alle Konten auf der Synology mit ihrem letzten Login. Der Tab erscheint nur, wenn die Anmeldung über eine Synology läuft. Eingelesen wird jede Nacht oder mit «Jetzt einlesen».'],
                ['Wie finde ich Synology-Konten, die niemand mehr braucht?', 'Setz im Tab «Synology-Benutzer» den Filter «Empfehlung» auf «Löschen: kein Home-Ordner». Das sind Konten ohne Home-Ordner auf der Synology und ohne erfasstes Login. Weitere findest du mit dem Filter «Zuletzt aktiv» auf «vor über einem Jahr» oder «nie erfasst». Prüf solche Konten vor dem Löschen, denn auch Dienste und Geräte können ein Konto brauchen.'],
                ['Woher kommt der letzte Login?', 'Zuerst aus dem Protokoll der Synology und aus den Anmeldungen in easychurch. Das Protokoll reicht aber nur eine gewisse Zeit zurück. Fehlt dort ein Login, nimmt easychurch das jüngste Datum aller Dateien und Ordner im Home-Ordner. «Herkunft» zeigt, was gilt. Das Dateidatum ist ein Hinweis, kein Beweis: Auch ein Programm oder ein Administrator kann dort etwas geändert haben. Gespeichert wird nur das Datum, kein Dateiname.'],
                ['Was heisst «Konto seit»?', 'An diesem Tag wurde der Home-Ordner auf der Synology erstellt. Wurden die Ordner einmal auf ein anderes Gerät gezügelt, kann es der Tag des Umzugs sein.'],
                ['Wie bearbeite ich mehrere Benutzer auf einmal?', 'Kreuz sie links in der Liste an; das Kästchen oben wählt alle auf dieser Seite. Darüber erscheinen die Aktionen. Bei easychurch-Benutzern: sperren, entsperren, austragen. Bei Synology-Benutzern: zur Anmeldung einladen und löschen.'],
                ['Wie lösche ich Synology-Benutzer?', 'Ankreuzen und «Auf der Synology löschen» wählen. Danach siehst du nochmals, wen es betrifft, und bestätigst. Das Löschen ist endgültig, und persönliche Dateien auf der Synology können verloren gehen. Löschen können nur Administratoren. Administratoren der Synology, Systemkonten und dein eigenes Konto sind geschützt.'],
                ['Was passiert bei «Zur Anmeldung einladen»?', 'Die Person bekommt ein E-Mail mit der Adresse von easychurch und ihrem Benutzernamen. Verwendet wird die Adresse von der Synology, sonst die der gefundenen Person. Wer sich schon angemeldet hat, deaktiviert ist oder keine Adresse hat, wird übersprungen. «Eingeladen am» zeigt die letzte Einladung.'],
                ['Wie findet easychurch die «Person in Datenbank»?', 'Über das verknüpfte Konto, sonst über E-Mail-Adresse und/oder Vor- und Nachname. «Treffer über» zeigt, woran es liegt. Bei «mehrere möglich» passen mehrere Personen. Es wird nur angezeigt, nicht verknüpft.'],
                ['Was bewirkt «Sperren»?', 'Die Person kann sich nicht mehr anmelden. Die Daten bleiben erhalten; Entsperren ist jederzeit möglich.'],
            ],
        ],
        'admin-registrations' => [
            'area' => 'admin', 'title' => 'Registrierungen', 'menu' => 'admin', 'can' => ['admin.users'], 'routes' => ['admin.registrations'],
            'intro' => 'Personen, die sich selbst registriert haben und nicht automatisch einer erfassten Person zugeordnet werden konnten.',
            'faq' => [
                ['Was passiert beim Freischalten?', 'Das Konto wird angelegt und du siehst einmalig ein vorläufiges Passwort. Teile es der Person persönlich mit; sie ändert es danach im Profil. Verknüpfe das Konto anschliessend bei der Person unter «Benutzer», damit die richtige Stufe gilt.'],
                ['Warum wurde diese Registrierung nicht automatisch zugeordnet?', 'Vorname, Nachname und E-Mail passten nicht eindeutig zu einer Person. Prüf, ob es die Person schon gibt, bevor du eine neue anlegst.'],
                ['Was heisst «Bitte zuerst nachfragen»?', 'Die Angaben passen zu einer Person mit besonderen Rechten (ab Stufe «Leiter») oder mit einer E-Mail-Adresse, die eine Gruppenleitung vor Kurzem eingetragen hat. Frag die Person kurz an, am besten telefonisch, ob sie sich selbst registriert hat. Erst dann freischalten und mit der Person verknüpfen.'],
            ],
        ],
        'admin-audit' => [
            'area' => 'admin', 'title' => 'Protokoll', 'menu' => 'admin', 'can' => ['admin.audit', 'admin.system'], 'routes' => ['admin.audit'],
            'intro' => 'Wer hat wann was geändert? Jede Änderung an Personen, Gruppen, Terminen, Rechten und jeder Export ist hier festgehalten.',
            'faq' => [
                ['Wie finde ich eine bestimmte Änderung?', 'Nutze Suche und Filter der Liste, zum Beispiel nach Person, Bereich oder Datum.'],
                ['Wie lange wird protokolliert?', 'So lange, wie unter «Aufbewahrung» eingestellt ist. Ältere Einträge werden automatisch gelöscht.'],
            ],
        ],
        'admin-system' => [
            'area' => 'admin', 'title' => 'System: Übersicht', 'menu' => 'admin', 'routes' => ['admin.system'],
            'intro' => 'Version, Updates, Verbindungen, Wartungsmodus und Sicherungen.',
            'faq' => [
                ['Wie spiele ich ein Update ein?', 'Bei «Updates» auf «Jetzt prüfen». Ist eine neue Version da, klick auf «Version … einspielen». easychurch sichert vorher die Datenbank und passt sie nach dem Update an.'],
                ['Was macht der Wartungsmodus?', 'Alle ausser den Administratoren sehen die Seite «Wir sind gleich wieder da». Nützlich bei grösseren Arbeiten.'],
                ['Wo finde ich die Sicherungen?', 'Unter «Sicherungen» kannst du eine Sicherung erstellen und herunterladen.'],
                ['Was ist die «Danger Zone»?', 'Der rote Tab fasst die Seiten zusammen, auf denen ein Fehler grosse Folgen haben kann: Anmeldung & SSO, Import & Export, Migration und Werkreset. Du findest sie dort als Untertabs. Migration und Werkreset sehen nur Administratoren. Erstelle vorher am besten eine Sicherung.'],
            ],
        ],
        'admin-schedule' => [
            'area' => 'admin', 'title' => 'Geplante Aufgaben', 'menu' => 'admin', 'routes' => ['admin.schedule'],
            'intro' => 'Zeigt, was easychurch regelmässig im Hintergrund erledigt und ob das wirklich läuft.',
            'faq' => [
                ['Was heisst «Anstoss von aussen»?', 'easychurch kann nicht von selbst starten. Der Server muss es jede Minute anstossen, bei einer Synology macht das der Aufgabenplaner. Bei jedem Anstoss erledigt easychurch, was gerade fällig ist.'],
                ['Woran sehe ich, dass alles läuft?', 'Oben steht grün «Der Anstoss kommt», und die Karten der Aufgaben sind grün. Bleibt der Anstoss länger als eine Stunde aus, werden die Karten rot, und am Zahnrad erscheint eine rote Zahl. Die Zahl sieht nur, wer das Recht «System» hat.'],
                ['Was bedeuten die Farben der Karten?', 'Grün: Die Aufgabe läuft. Orange: Der Anstoss kommt seltener, als sie laufen sollte. Rot: Sie läuft nicht, ist überfällig oder fehlgeschlagen. Grau: Sie läuft gerade oder wartet auf ihren ersten Lauf, zum Beispiel das Backup auf die nächste Nacht. Solange du die Seite offen hast, führt sie die Farben die ersten 10 Minuten von selbst nach.'],
                ['Wie richte ich den Anstoss ein?', 'Unten auf der Seite steht unter «Anstoss einrichten» eine Zeile zum Kopieren. Trag sie im Aufgabenplaner der Synology als benutzerdefiniertes Skript ein und lass sie jede Minute laufen. Diesen Teil sieht nur, wer das Recht «System» hat.'],
                ['Welchen Benutzer wähle ich im Aufgabenplaner der Synology?', 'Mit der Adresse: dein eigenes Konto. Mit dem Befehl auf dem Server: «root», denn «http» fehlt in der Auswahl. Der Teil «sudo -u http» im Befehl sorgt dafür, dass easychurch trotzdem als Benutzer des Webservers läuft. Lass ihn darum nie weg.'],
                ['Was passiert, wenn der Server nachts aus war?', 'Verpasste Aufgaben holt easychurch beim nächsten Anstoss nach.'],
                ['Was bewirkt «Jetzt ausführen»?', 'Die Aufgabe läuft sofort einmal. Der Zeitplan bleibt gleich.'],
                ['Laufen auch die Aufgaben der Plugins?', 'Ja, sie stehen im Abschnitt «Aufgaben der Plugins», und easychurch stösst sie selbst an. Ein eigener Eintrag im Aufgabenplaner ist dafür nicht mehr nötig. Steht dort «nicht überwacht», meldet das Plugin seinen Lauf noch nicht an: Dann braucht es weiterhin den eigenen Eintrag.'],
                ['Warum fehlt bei einer Aufgabe «Jetzt ausführen»?', 'Manche Aufgaben dürfen nur zur vorgesehenen Zeit laufen. Der Nachtlauf der Projektoren würde sonst mitten im Anlass ausschalten. Verpasst easychurch so eine Aufgabe um mehr als 30 Minuten, fällt sie aus und läuft erst beim nächsten Mal.'],
            ],
        ],
        'admin-security' => [
            'area' => 'admin', 'title' => 'Sicherheitsprüfung', 'menu' => 'admin', 'can' => ['admin.system'], 'routes' => ['admin.security'],
            'intro' => 'Zeigt, wie gut eure Installation geschützt ist. Einen Teil prüft easychurch selbst, den Rest bestätigst du von Hand.',
            'faq' => [
                ['Wie fange ich an?', 'Wähl zuerst, wo easychurch läuft. Klick dann auf <b>«Jetzt prüfen»</b> und arbeite die roten Punkte zuerst ab, danach die orangen. Zum Schluss gehst du die Punkte zum Bestätigen durch.'],
                ['Was heisst «nicht prüfbar»?', 'easychurch konnte es nicht zuverlässig herausfinden. Das ist kein Fehler, aber auch keine Entwarnung. Beim Punkt steht, wie du selbst nachsiehst.'],
                ['Was passiert bei «Von aussen prüfen»?', 'Zwei fremde Dienste, portchecker.io und Shodan, melden, welche Ports eurer Adresse aus dem Internet erreichbar sind. Sie erfahren dabei nur die Adresse des Servers, keine Personendaten. Geprüft wird nur, wenn du auf den Knopf klickst.'],
                ['Was wird bei den Bibliotheken geprüft?', 'easychurch und die Plugins enthalten fertige Bausteine von anderen Entwicklern. easychurch fragt jeden Tag bei packagist.org nach, ob dazu eine Sicherheitslücke bekannt wurde. Packagist erfährt nur die Namen der Bausteine. Wird eine Lücke bekannt, erscheint in der Administration eine rote Zahl. Ein Update von easychurch oder vom Plugin behebt sie.'],
                ['Warum prüft easychurch die Synology nicht?', 'Dafür braucht es ein DSM-Konto unter Danger Zone → Anmeldung & SSO. Ohne dieses Konto erscheinen die Punkte zur Synology in der Liste zum Bestätigen. easychurch liest die Einstellungen nur und ändert nichts.'],
                ['Warum ist ein bestätigter Punkt wieder offen?', 'Manches muss man regelmässig wiederholen, zum Beispiel das Protokoll ansehen. Nach der angegebenen Zeit wird der Punkt wieder fällig.'],
                ['Was wähle ich bei Punkten, die uns nicht betreffen?', 'Setz das Häkchen bei <b>«trifft nicht zu»</b>. Der Punkt zählt dann als erledigt.'],
                ['Was mache ich mit der Zeile «disable_functions»?', 'Kopiere sie und trag sie im PHP-Profil des Webservers ein. Damit kann ein Angreifer über PHP keine Befehle auf dem Server starten. Die geplanten Aufgaben laufen damit weiter.'],
                ['Wer sieht diese Seite?', 'Nur wer das Recht «System» hat. Die Ergebnisse stehen nicht im Protokoll.'],
            ],
        ],
        'admin-settings' => [
            'area' => 'admin', 'title' => 'Einstellungen', 'menu' => 'admin', 'routes' => ['admin.settings'],
            'intro' => 'Name der Gemeinde, Logo, E-Mail-Versand und Betrieb.',
            'faq' => [
                ['Warum werden keine E-Mails verschickt?', 'Unter «E-Mail-Versand» müssen die Angaben des Mailservers (SMTP) stehen. Speichere sie zuerst und schick dann eine Testmail.'],
                ['Was ist der E-Mail-Testmodus?', 'Im Testmodus gehen alle E-Mails ausser Registrierung und E-Mail-Bestätigung an eine Testadresse. So kannst du gefahrlos ausprobieren.'],
                ['Welches Logo kann ich hochladen?', 'SVG, PNG, WebP oder JPG, höchstens 1 MB.'],
            ],
        ],
        'admin-auth' => [
            'area' => 'admin', 'title' => 'Anmeldung und SSO', 'menu' => 'admin', 'routes' => ['admin.auth'],
            'intro' => 'Hier richtest du die Anmeldung über das Gemeinde-Login (SSO), die Selbst-Registrierung und die eingebetteten Synology-Dienste ein.',
            'faq' => [
                ['Bestimmt das Gemeinde-Login die Rechte?', 'Nein. Es entscheidet nur, wer sich anmelden darf. Die Stufe in easychurch ergibt sich aus den Gruppen der verknüpften Person.'],
                ['Was ist «Selbst-Registrierung erlauben»?', 'Damit können sich Personen selbst ein Konto anlegen. Passen ihre Angaben zu einer erfassten Person, werden sie nach einer E-Mail-Bestätigung verknüpft; sonst landen sie unter Registrierungen zur Freigabe.'],
                ['Was bewirkt «E-Mail-Adresse bestätigen lassen»?', 'Eingeschaltet wird ein SSO-Konto nie nur wegen der E-Mail-Adresse mit einer Person verknüpft. Ausgeschaltet geschieht das von selbst, sobald die Adresse zu genau einer Person passt. Lass es nur ausgeschaltet, wenn niemand die eigene E-Mail-Adresse auf der Synology selbst ändern kann. Bei der Registrierung kommt der Link zum Passwort im Betrieb immer per E-Mail.'],
                ['Wozu braucht es ein DSM-Konto bei «Synology-Benutzer anzeigen»?', 'Damit liest easychurch die Benutzer der Synology und ihr letztes Login. Nimm ein eigenes Administratorkonto ohne Bestätigung in zwei Schritten. Geändert wird auf der Synology nur etwas, wenn ein Administrator in der Liste Benutzer löscht.'],
            ],
        ],
        'admin-import' => [
            'area' => 'admin', 'title' => 'Import und Export', 'menu' => 'admin', 'routes' => ['admin.import', 'admin.import.show', 'admin.import.wizard', 'admin.import.wizard.map', 'admin.import.profiles.create', 'admin.import.profiles.edit'],
            'intro' => 'Daten aus Excel/CSV-Dateien einlesen. Ein Profil merkt sich, welche Spalte in welches Feld gehört.',
            'faq' => [
                ['Wie lese ich eine neue Datei ein?', 'Mit «Neue Datei zuordnen (Assistent)». Du ordnest jeder Spalte ein Feld zu und speicherst das als Profil für das nächste Mal.'],
                ['Kann ich vorher sehen, was passiert?', 'Ja. Jeder Import zeigt zuerst eine Vorschau. Erst mit «Ausführen» wird gespeichert, und ein Import lässt sich rückgängig machen.'],
                ['Welches Format muss die Datei haben?', 'CSV mit Komma, Semikolon oder Tabulator, erste Zeile mit den Spaltennamen. Leere Vorlagen kannst du unter «Export: leere Vorlagen» herunterladen.'],
            ],
        ],
        'admin-migration' => [
            'area' => 'admin', 'title' => 'Migration aus kOOL', 'menu' => 'admin', 'routes' => ['admin.migration'],
            'intro' => 'Die Migration liest Personen, Haushalte, Gruppen und Termine aus der alten kOOL-Datenbank ein.',
            'faq' => [
                ['Was ist ein Probelauf?', 'Er prüft alles und zeigt, was passieren würde, ohne etwas zu speichern. Mach immer zuerst einen Probelauf.'],
                ['Was heisst «mit Leeren»?', 'Vorher werden die Fachdaten gelöscht und alles neu eingelesen. Spezialrechte bleiben erhalten und werden den neuen Gruppen wieder zugeordnet; was nicht eindeutig passt, erscheint unter Rollen &amp; Rechte zum Zuweisen.'],
                ['Gehen beim Leeren Feedback, Ideen und Tickets verloren?', 'Nein. Der Austausch bleibt samt Kanälen, ebenso die Spezialrechte. Nur was du unter «Vorher alle Fachdaten leeren» zusätzlich ankreuzt, wird auch geleert.'],
                ['Was passiert beim Leeren mit den Räumen?', 'Sie bleiben, ebenso Buchungseinheiten, Material, Verantwortliche, Raumordnungen, Pläne und Symbole. Fehlende Einträge werden aus kOOL angelegt. Bei bestehenden Buchungseinheiten und beim Material kommen Name, Farbe und Gruppe aus kOOL. Was es in kOOL nicht mehr gibt, bleibt und kann von Hand gelöscht oder deaktiviert werden. Die Reservationen selber werden geleert und neu eingelesen.'],
                ['Bleiben die Benutzer mit ihren Personen verknüpft?', 'Ja. Die Verknüpfungen werden vor dem Leeren gemerkt und danach wiederhergestellt. Findet sich eine Person nicht mehr, bleibt das Konto bestehen und erscheint unter «Benutzer» als offene Aufgabe.'],
                ['Was passiert mit Änderungen von Hand an Teams?', 'Bei Rollen-Gruppen und Teams bleiben von Hand hinzugefügte oder entfernte Mitglieder und geänderte Leiter so, wie du sie in easychurch gesetzt hast. Auch von Hand angelegte Rollen-Gruppen und Teams bleiben bestehen. Dasselbe gilt für Gruppen, die im Schliesssystem berechtigt sind.'],
                ['Wie kommen die Teams zu ihren Schliessgruppen?', 'Lade auf dieser Seite einmal die Zuordnung «Team;Schliessgruppe» hoch. Danach berechtigt jede Migration die Teams mit passendem Namen. Was du unter Infrastruktur → Schliessgruppen von Hand änderst, bleibt.'],
            ],
        ],
        'admin-reset' => [
            'area' => 'admin', 'title' => 'Werkreset', 'menu' => 'admin', 'routes' => ['admin.reset'],
            'intro' => 'Setzt das ganze System auf den Urzustand zurück. Das lässt sich nicht rückgängig machen.',
            'faq' => [
                ['Welche Möglichkeiten gibt es?', '<b>Leeren</b>: Alle Daten werden gelöscht, die Grundeinstellungen bleiben. <b>Datenbank löschen</b>: Alles wird entfernt und easychurch muss neu eingerichtet werden.'],
                ['Was soll ich vorher tun?', 'Erstelle unter System → Übersicht eine Sicherung und lade sie herunter.'],
            ],
        ],
        'admin-roles' => [
            'area' => 'admin', 'title' => 'Rollen und Rechte', 'menu' => 'admin', 'routes' => ['admin.roles', 'admin.roles.matrix'],
            'intro' => 'Standardrollen legen fest, was jede Stufe sehen und tun darf. Spezialrechte ergänzen einzelne Gruppen oder Teams.',
            'faq' => [
                ['Wie lese ich die Matrix?', 'Pro Zeile ein Recht oder Menüpunkt, pro Spalte eine Stufe. Ein Recht gilt für die gewählte Stufe und alle höheren.'],
                ['Was sind Spezialrechte?', 'Zusätzliche Rechte für die Mitglieder einer bestimmten Gruppe, zum Beispiel «Reservationen bestätigen» für das Sekretariats-Team.'],
                ['Wie gebe ich einer Gruppe ein zusätzliches Recht?', 'Öffne den Tab «Spezialrechte» und klappe bei der Gruppe «Rechte, Menüpunkte und Felder» auf. Zuerst siehst du nur die zusätzlichen Rechte. Mit «Alle einblenden» erscheinen auch die übrigen und die geerbten. Setze die Häkchen und klicke auf «Speichern».'],
                ['Wie lege ich eine Spezialrolle an?', 'Klicke im Tab «Spezialrollen» auf «Neue Rolle», gib ihr einen Namen und wähle die Rechte aus. Vergeben kannst du nur Rechte, die du selbst hast. Danach kannst du sie einzelnen Benutzern zuweisen. Bei bestehenden Rollen siehst du zuerst nur die zugewiesenen Rechte, mit «Alle einblenden» alle.'],
                ['Was bedeutet die orange Zahl bei Spezialrechten?', 'Nach einer Migration konnten nicht alle Spezialrechte eindeutig einer Gruppe zugeordnet werden. Weise sie der richtigen Gruppe zu oder verwirf sie.'],
            ],
        ],
        'admin-fields' => [
            'area' => 'admin', 'title' => 'Felder', 'menu' => 'admin', 'routes' => ['admin.fields'],
            'intro' => 'Zusatzfelder ergänzen Personen, Haushalte und andere Daten um eigene Angaben.',
            'faq' => [
                ['Was passiert, wenn ich ein Feld archiviere?', 'Es verschwindet aus den Formularen, die Werte bleiben aber erhalten. Du kannst es jederzeit zurückholen.'],
                ['Wo erscheint ein neues Feld?', 'Im Formular und auf der Detailseite des gewählten Bereichs (zum Beispiel Person oder Haushalt), im gewählten Abschnitt (leer = «Weitere Angaben»).'],
            ],
        ],
        'admin-event-groups' => [
            'area' => 'admin', 'title' => 'Termingruppen', 'menu' => 'admin', 'routes' => ['admin.event-groups'],
            'intro' => 'Termingruppen färben Termine im Kalender, steuern den Filter und legen Standards für neue Termine fest.',
            'faq' => [
                ['Warum sieht die Farbe im Kalender anders aus als die gewählte?', 'Du wählst die Grundfarbe. Daraus berechnet easychurch je einen gut lesbaren Ton für das helle und das dunkle Design: Zu blasse Farben werden kräftiger, zu dunkle heller. Der Farbton bleibt. Die Vorschau neben der Grundfarbe zeigt beide.'],
                ['Was bewirken die Standard-Dienste?', 'Neue Termine dieser Gruppe bekommen diese Dienste und erscheinen damit im Dienstplan. Am einzelnen Termin lässt sich das ändern.'],
                ['Was heisst «publizieren» bei der Gruppe?', 'Neue Termine dieser Gruppe sind standardmässig für die öffentliche Webseite markiert.'],
            ],
        ],
        'admin-units' => [
            'area' => 'admin', 'title' => 'Buchungseinheiten', 'menu' => 'infrastructure', 'routes' => ['admin.units', 'admin.units.create', 'admin.units.edit'],
            'intro' => 'Eine Buchungseinheit ist das, was man reserviert: ein einzelner Raum oder mehrere Räume, die nur zusammen gebucht werden.',
            'faq' => [
                ['Was ist der Unterschied zwischen Raum und Buchungseinheit?', 'Der <b>Raum</b> ist der Raum im Gebäude, mit Verantwortlichen, Raumordnung und Plan. Die <b>Buchungseinheit</b> steht im Kalender und beim Reservieren. «O01+4 Cafeteria/Küche» ist eine Buchungseinheit aus zwei Räumen.'],
                ['Wie erfasse ich eine Buchungseinheit?', 'Mit «Neue Buchungseinheit». Gib ihr einen Namen und wähle die Räume, die man damit bucht. Fehlt ein Raum, erfasse ihn zuerst unter «Räume».'],
                ['Darf ein Raum in mehreren Buchungseinheiten vorkommen?', 'Ja. Dann lässt sich zur gleichen Zeit nur eine davon reservieren.'],
                ['Kann ich eine Buchungseinheit löschen?', 'Ja, die Räume bleiben. Hat sie schon Reservationen, wird sie nur deaktiviert und steht beim Reservieren nicht mehr zur Auswahl.'],
                ['Etwas steht hier, ist aber Material. Was nun?', 'Öffne den Eintrag und klick unten auf «Das ist kein Raum, sondern Material».'],
                ['Wozu dienen die Gruppen?', 'Sie ordnen Buchungseinheiten und Material im Kalender und im Filter, zum Beispiel «Räume» oder «Technik».'],
            ],
        ],
        'admin-access-groups' => [
            'area' => 'admin', 'title' => 'Schliessgruppen', 'menu' => 'infrastructure', 'routes' => ['admin.access-groups', 'admin.access-groups.create', 'admin.access-groups.show'],
            'intro' => 'Hier steht, welche Gruppen und Teams im Schliesssystem worauf berechtigt sind. Berechtigt sind immer die Mitglieder, die eine Gruppe gerade hat.',
            'faq' => [
                ['Wie berechtige ich ein Team?', 'Öffne die Schliessgruppe, wähle das Team und klick auf «Berechtigen». Das geht auch auf der Seite des Teams, rechts unter «Schliesssystem». Ein Team kann auf mehrere Schliessgruppen berechtigt sein und umgekehrt.'],
                ['Zählen auch die Mitglieder der Untergruppen?', 'Nur wenn du «auch Mitglieder der Untergruppen» wählst. Sonst gelten nur Personen, die direkt in der Gruppe sind.'],
                ['Öffnet das schon die Türen?', 'Nein. easychurch hält fest, wer berechtigt ist. Karten und Schlösser werden weiterhin im Schliesssystem programmiert.'],
                ['Was ist die Zuordnung, die ich hinterlegen kann?', 'Eine Liste «Team;Schliessgruppe», eine Zeile je Berechtigung. Du lädst sie einmal hoch, am besten vor der ersten Migration aus kOOL. Die Schliessgruppen werden angelegt und die Teams mit passendem Namen berechtigt. Eine Beispieldatei findest du beim Hochladen.'],
                ['Muss ich die Zuordnung vor jeder Migration neu hochladen?', 'Nein. Sie bleibt gespeichert, auch bei Updates und wenn du vor der Migration alle Fachdaten leerst. Kommt ein Team erst später dazu, wird es bei der nächsten Migration berechtigt.'],
                ['Überschreibt die Migration, was ich von Hand geändert habe?', 'Nein. Entfernte Berechtigungen kommen nicht zurück und zusätzliche bleiben. Nur wenn du selber wieder eine Datei hochlädst, werden die Berechtigungen daraus erneut gesetzt.'],
                ['Was heisst «ohne passende Gruppe»?', 'In der Zuordnung steht ein Name, den es in easychurch nicht oder mehrmals gibt. Öffne die Schliessgruppe und wähle die richtige Gruppe, oder entferne den Eintrag.'],
            ],
        ],
        'admin-resources' => [
            'area' => 'admin', 'title' => 'Räume und Material', 'menu' => 'infrastructure', 'routes' => ['admin.resources', 'admin.resources.list', 'admin.resources.create', 'admin.material', 'admin.material.list', 'admin.material.create'],
            'intro' => 'Alle Räume im Gebäude nach Stockwerk, auch solche, die man nicht buchen kann, daneben das Material wie Beamer oder Fahrzeuge. Klick auf eine Kachel für alle Angaben.',
            'faq' => [
                ['Wie erfasse ich einen Raum oder ein Material?', 'Mit dem Knopf «Neuer Raum» bzw. «Neues Material» oben rechts. Nach dem Anlegen kannst du auf der Seite Raumordnung, Fotos und Pläne hinterlegen.'],
                ['Kann ich einen Raum erfassen, den niemand buchen soll?', 'Ja, zum Beispiel Heizung oder Lager. Lass beim Erfassen «einzeln buchbar» weg. Buchbar wird ein Raum erst über eine <b>Buchungseinheit</b>.'],
                ['Was heisst «Name ergänzen»?', 'Der Raum stammt aus einer Buchungseinheit mit mehreren Räumen, zum Beispiel «O01+4 Cafeteria/Küche». Welcher Raum was ist, weisst nur du. Öffne ihn und trag den Namen ein.'],
                ['Wer muss verantwortlich sein?', 'Jeder Raum und jedes Material braucht eine verantwortliche Person, auf Wunsch mit Stellvertretung, oder eine Gruppe. Das gilt auch für Räume, die man nicht buchen kann. Fehlt jemand, steht das orange auf der Kachel und als Zahl im Menü.'],
                ['Kann ich einen Raum löschen?', 'Ja, auf seiner Seite unter «Verwalten», sobald er in keiner Buchungseinheit mehr steckt. Material mit Reservationen wird nur deaktiviert.'],
                ['Wie lade ich Pläne und Raumsymbole für viele Räume hoch?', 'Unten auf der Seite «Räume» unter «Pläne und Raumsymbole für mehrere Räume hochladen». Der Dateiname beginnt mit der Raumnummer, zum Beispiel «U11 Jugiraum.png». PDF und Bilder werden als <b>Situationsplan</b> hinterlegt, SVG-Dateien als <b>Raumsymbol</b>. Das Symbol steht auf der Kachel, auch wenn der Raum Fotos hat.'],
                ['Etwas steht beim Material, ist aber ein Raum. Was nun?', 'Öffne die Seite und ändere unter «Verwalten» die Art. Umgekehrt geht es bei der Buchungseinheit.'],
                ['Wie kommt ein Raum ins richtige Stockwerk?', 'Beim Reservieren erscheinen die Räume als Haus. Beginnt der Name mit einer Raumnummer, geht das von selbst: <b>U</b> für Untergeschoss, <b>E</b> für Erdgeschoss, <b>O</b> für Obergeschoss, zum Beispiel «E12 Saal». Sonst trägst du das Geschoss beim Raum ein, auch «2. Obergeschoss» oder «Dachgeschoss». Räume ohne Geschoss stehen unter dem Haus.'],
                ['Wie gebe ich einem Team die Verantwortung für die Infrastruktur?', 'Ein Administrator öffnet Rollen & Rechte → «Spezialrechte» und fügt die Gruppe oder das Team hinzu, falls es dort noch fehlt. Dann «Rechte, Menüpunkte und Felder» aufklappen, «Alle einblenden» wählen, unter «Infrastruktur» das Häkchen bei «Infrastruktur verwalten» setzen und speichern. Die Mitglieder sehen danach das Zahnrad mit dem Abschnitt «Infrastruktur», sonst nichts Neues.'],
                ['Warum kann ich hier nichts ändern?', 'Dann darfst du die Seite nur ansehen. Zum Ändern brauchst du das Recht «Infrastruktur verwalten».'],
            ],
        ],
        'keys' => [
            'area' => 'more', 'title' => 'Schlüssel', 'can' => ['keys.view'], 'routes' => ['keys.index', 'keys.issued', 'keys.show', 'keys.create'],
            'intro' => 'Hier siehst du, wer welchen Schlüssel hat. Mit dem nötigen Recht gibst du Schlüssel aus und nimmst sie zurück.',
            'faq' => [
                ['Wie gebe ich einen Schlüssel aus?', 'Klick auf <b>«Schlüssel ausgeben»</b>, such die Person und kreuz einen oder mehrere Schlüssel an. Das geht auch direkt bei der Person: in der Liste aufklappen oder auf ihrer Karte.'],
                ['Wie sehe ich alle Schlüssel einer Person?', 'Im Tab <b>«Personen»</b> steht jede Person einmal. Klick auf die Zeile, um ihre Schlüssel aufzuklappen; der Pfeil im Tabellenkopf klappt alle auf. Oben wechselst du zwischen <b>«Liste»</b> und <b>«Karten»</b>. Auch eine gespeicherte Ansicht merkt sich das.'],
                ['Was ist der Primärschlüssel?', 'Der Hauptschlüssel einer Person: der, der bei ihr zuerst eingetragen wurde. Alle weiteren sind Zweitschlüssel. Stimmt das nicht, klick beim richtigen auf <b>«Als Primärschlüssel»</b>. Gibt die Person den Primärschlüssel zurück, rückt der nächste nach.'],
                ['Warum heisst der Primärschlüssel anders als die Person?', 'Er trägt den Namen, den er im Schliesssystem hat, zum Beispiel «Muster, Anna (Kirche)», darunter steht seine Nummer. So vergleichst du beide Systeme direkt. Festgelegt ist der Name unter Zahnrad → Infrastruktur → Schlüsselverwaltung im Tab «Namenschablone».'],
                ['Wie nehme ich einen Schlüssel zurück?', 'Klapp die Person auf und klick beim Schlüssel auf <b>«Zurücknehmen»</b>. Mehrere miteinander kreuzt du im Tab «Einzelne Schlüssel» an. Der Knopf steht auch auf der Seite des Schlüssels und der Person. Es gilt das heutige Datum.'],
                ['Wo sehe ich, wer einen Schlüssel früher hatte?', 'Auf der Seite des Schlüssels unter «Zurückgegeben». Im Tab «Einzelne Schlüssel» blendest du die Spalte «Stand» ein und filterst nach «zurück».'],
                ['Was bedeutet die orange Zahl?', 'So viele Schlüssel sind noch bei Personen, die ehemalig oder gelöscht sind. Verlang sie zurück und klick dann auf «Zurücknehmen».'],
                ['Warum fehlt bei manchen das Datum?', 'Diese Schlüssel standen früher als Text bei der Person oder kommen aus kOOL. Dort war nicht festgehalten, seit wann die Person den Schlüssel hat.'],
                ['Der gesuchte Schlüssel steht nicht zur Auswahl. Was nun?', 'Er muss zuerst in der Schlüsselverwaltung erfasst sein (Zahnrad → Infrastruktur). Das macht, wer die Infrastruktur verwaltet.'],
            ],
        ],
        'admin-keys' => [
            'area' => 'admin', 'title' => 'Schlüsselverwaltung', 'menu' => 'infrastructure', 'routes' => ['admin.keys', 'admin.keys.people', 'admin.keys.name', 'admin.keys.create', 'admin.keys.edit'],
            'intro' => 'Hier erfasst du, welche Schlüssel es gibt. Wer sie hat, steht im Tab «Personen» und im Hauptmenü unter «Schlüssel».',
            'faq' => [
                ['Wie erfasse ich einen Schlüssel?', 'Mit <b>«Neuer Schlüssel»</b> oben rechts. Trag die Bezeichnung ein, wofür er ist und, wenn du es weisst, wie viele Exemplare es gibt. easychurch zeigt dann, wie viele noch da sind, und gibt nicht mehr aus als vorhanden.'],
                ['Was ist die «Namenschablone»?', 'So heissen die Karten und Schlüssel einer Person in den Schliesssystemen. Du legst das einmal im Tab <b>«Namenschablone»</b> fest, zum Beispiel «{Nachname}, {Vorname} (Kirche)». Für Anna Muster ergibt das «Muster, Anna (Kirche)». Name und Nummer zusammen bezeichnen die Karte, darum muss die Schablone genau so aussehen, wie die Karten im Schliesssystem heute heissen. easychurch speichert den Namen zu jeder ausgegebenen Nummer. Änderst du die Schablone oder den Namen einer Person, rechnet easychurch ihn neu; im Schliesssystem ändert sich dadurch nichts.'],
                ['Derselbe Schlüssel steht zweimal in der Liste. Was nun?', 'Das kommt vor, wenn er früher verschieden geschrieben wurde. Öffne den einen, klick auf «Bearbeiten» und wähl unten bei <b>«Ist derselbe Schlüssel wie»</b> den anderen. Die Personen werden übernommen.'],
                ['Bringt eine neue Migration aus kOOL meine Änderungen durcheinander?', 'Nein. Umbenannte, zusammengelegte und gelöschte Schlüssel bleiben so, und was du ausgegeben oder zurückgenommen hast, auch. Die Migration ergänzt nur, was in kOOL neu dazugekommen ist.'],
                ['Ein Schlüssel soll nicht mehr ausgegeben werden. Muss ich ihn löschen?', 'Nein, nimm beim Bearbeiten das Häkchen bei «wird ausgegeben» weg. Beim Löschen geht auch verloren, wer ihn hat und hatte.'],
                ['Wer darf Schlüssel ausgeben?', 'Wer das Recht «Schlüssel ausgeben und zurücknehmen» oder «Infrastruktur verwalten» hat. Beides steht unter Rollen & Rechte beim Thema «Infrastruktur» und lässt sich auch einem Team geben.'],
            ],
        ],
        'admin-support' => [
            'area' => 'admin', 'title' => 'Austausch-Kanäle', 'menu' => 'admin', 'can' => ['chat.manage'], 'routes' => ['admin.support'],
            'intro' => 'Kanäle einrichten, umbenennen und löschen. Bei Ticket-Kanälen legst du Kategorien und deren Moderatoren fest.',
            'faq' => [
                ['Wer bearbeitet die Tickets einer Kategorie?', 'Die Gruppe oder das Team, das du bei der Kategorie als Moderatoren wählst.'],
            ],
        ],
        'admin-views' => [
            'area' => 'admin', 'title' => 'Ansichten bewilligen', 'menu' => 'admin', 'routes' => ['admin.views'],
            'intro' => 'Benutzer schlagen gespeicherte Listen-Ansichten «für alle» vor. Erst mit deiner Bewilligung sehen alle sie.',
            'faq' => [
                ['Worauf achte ich beim Bewilligen?', 'Der Name folgt dem Muster «Gegenstand – Zweck», die Ansicht ist für mehrere nützlich und zeigt keine Daten, die nicht alle sehen sollen.'],
            ],
        ],
        'admin-design' => [
            'area' => 'admin', 'title' => 'Design', 'menu' => 'admin', 'routes' => ['admin.design'],
            'intro' => 'Drei Markenfarben für die ganze Instanz: Seitenleiste, Kopfbereich, Kacheln und Knöpfe werden daraus gemischt.',
            'faq' => [
                ['Sieht das Design im Dunkelmodus anders aus?', 'Ja, easychurch passt die Farben für den Dunkelmodus automatisch an. Prüf beide Varianten mit dem Mond oben rechts.'],
            ],
        ],
        'admin-menu' => [
            'area' => 'admin', 'title' => 'Menü zusammenstellen', 'menu' => 'admin', 'routes' => ['admin.menu'],
            'intro' => 'Hier stellst du das Hauptmenü durch Ziehen zusammen: die Punkte von easychurch, Plugins, Synology-Dienste und eigene Menüpunkte für Seiten ausserhalb von easychurch.',
            'faq' => [
                ['Wie verschiebe ich einen Menüpunkt?', 'Zieh die Zeile mit der Maus an die gewünschte Stelle, auch in einen anderen Abschnitt. Auf dem Handy ziehst du am Griff mit den Punkten links. Danach auf <b>«Speichern»</b> klicken.'],
                ['Wie ordne ich einen Menüpunkt einem anderen unter?', 'Zieh ihn unter den gewünschten Punkt und dabei etwas <b>nach rechts</b>, oder klick rechts auf den kleinen Pfeil. So stehen zum Beispiel zwei Plugins eingerückt unter «Schlüssel». Im Menü klappt man sie mit dem Pfeil neben dem Hauptpunkt auf. Sieht jemand den Hauptpunkt nicht, erscheint der untergeordnete als normaler Punkt.'],
                ['Wie ändere ich die Reihenfolge der Abschnitte?', 'Zieh den Abschnitt am Griff links neben der Überschrift.'],
                ['Wie mache ich einen neuen Abschnitt wie «Infrastruktur»?', 'Oben auf <b>«Neuer Abschnitt»</b> klicken, eine Überschrift eintragen und speichern. Danach ziehst du Menüpunkte hinein.'],
                ['Wie mache ich einen eigenen Menüpunkt?', 'Oben auf <b>«Neuer Menüpunkt»</b> klicken, Name und mindestens einen Tab eintragen und speichern. Zum Ändern klickst du in der Zeile auf den Stift.'],
                ['Wie entferne ich einen Menüpunkt oder Abschnitt?', 'Einen eigenen Menüpunkt öffnest du mit dem Stift und klickst auf <b>«Entfernen»</b>. Einen Abschnitt entfernst du mit dem Papierkorb neben der Überschrift; seine Punkte rücken in den obersten Teil. Punkte von easychurch und Plugins lassen sich hier nicht entfernen: Wer sie sieht, bestimmst du unter Rollen & Rechte.'],
                ['Warum sehe ich meinen Abschnitt nicht im Menü?', 'Ein Abschnitt erscheint erst, wenn Menüpunkte darin sind, die die Person sehen darf.'],
                ['Wo erscheint ein neu installiertes Plugin?', 'Zuunterst im obersten Teil. Den Platz wählst du hier durch Ziehen oder direkt beim Plugin unter «Platz im Menü». Im Portal gibt es pro Abschnitt eine Kachel mit allen Plugins darin; ohne Abschnitt stehen sie in der Kachel «Weitere Apps».'],
                ['Welche Punkte stehen auf dem Handy in der unteren Leiste?', 'Die ersten sechs des obersten Teils nach «Portal». Alles andere steht unter «Mehr».'],
                ['Die eingebettete Seite bleibt leer.', 'Die Seite muss das Einbetten erlauben. Seiten auf demselben Server gehen meist ohne Weiteres; bei fremden Seiten hilft nur, sie in einem neuen Fenster zu öffnen.'],
                ['Wie mache ich mehrere Tabs?', 'Je Zeile «Name | Adresse». Jeder Tab öffnet eine eigene Seite.'],
            ],
        ],
        'admin-plugins' => [
            'area' => 'admin', 'title' => 'Plugins verwalten', 'menu' => 'admin', 'routes' => ['admin.plugins', 'admin.plugins.show', 'admin.plugins.confirm'],
            'intro' => 'Zusatz-Apps aus einem GitHub-Repository oder einer ZIP-Datei installieren, konfigurieren, aktualisieren und entfernen.',
            'faq' => [
                ['Wo im Menü erscheint ein Plugin?', 'Öffne das Plugin in der Liste und wähl bei <b>«Platz im Menü»</b> den Abschnitt oder den Menüpunkt, unter dem es eingerückt stehen soll. Die genaue Reihenfolge legst du unter Darstellung → Menü durch Ziehen fest.'],
                ['Was sind offizielle Plugins?', 'Die Box «Offizielle Plugins» listet die Plugins von easychurch auf GitHub (Organisation easychurch-ch, Topic «easychurch-plugin»). Noch nicht veröffentlichte Plugins (private Repositories) sind dabei, wenn der GitHub-Token in der .env sie lesen darf. Mit «Installieren» lädst du das neueste Release; vor der Installation bestätigst du wie immer den Datenzugriff. Die Liste wird täglich und mit «Neu prüfen» aktualisiert.'],
                ['Wie sehe ich Plugins, die noch nicht veröffentlicht sind?', 'Sie erscheinen von selbst in der Liste mit dem Vermerk «nicht veröffentlicht», wenn in der .env ein GitHub-Token steht (EASYCHURCH_PLUGIN_TOKEN), der diese Repositories lesen darf. Danach einmal «Neu prüfen» drücken. Sieht der Token keine privaten Repositories, steht das unter der Liste.'],
                ['Wie erfahre ich von einer neuen Version?', 'easychurch prüft täglich. Gibt es eine neuere Version, erscheint eine Zahl beim Menüpunkt und oben auf der Seite die Box «Neue Versionen» mit dem Knopf «Update». Das gilt auch für Plugins, die du aus einer ZIP-Datei installiert hast, sobald es sie offiziell gibt: Das Update kommt dann aus der offiziellen Quelle.'],
                ['Was muss ich bei der Installation bestätigen?', 'Jeden Datenzugriff (Scope) einzeln, zum Beispiel «Benutzer lesen» oder «E-Mails senden». Plugins erreichen nie Personendaten, Gruppen oder sensible Felder.'],
                ['Warum sieht niemand das neue Plugin?', 'Plugins haben anfangs keine Rechte. Gib unter Rollen &amp; Rechte im Block «Plugins» das Recht «ansehen» an die gewünschten Stufen.'],
                ['Was ist der Unterschied zwischen Ausschalten und Entfernen?', '<b>Ausschalten</b> sperrt das Plugin, die Daten bleiben. <b>Entfernen</b> löscht Rechte, Einstellungen und Schlüssel; den Ordner kannst du vorher sichern lassen.'],
            ],
        ],
    ],
];
