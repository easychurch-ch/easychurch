<?php

return [
    'events' => [
        'title' => 'Titel', 'group' => 'Termingruppe', 'startsAt' => 'Beginn', 'endsAt' => 'Ende', 'allDay' => 'Ganztägig',
        'location' => 'Ort', 'published' => 'Publiziert', 'description' => 'Beschreibung',
    ],
    'reservations' => [
        'resource' => 'Raum / Material', 'group' => 'Raumgruppe', 'usage' => 'Für', 'forGroup' => 'Gruppe / Team', 'mine' => 'Meine', 'startsAt' => 'Beginn', 'endsAt' => 'Ende', 'purpose' => 'Zweck',
        'status' => 'Status', 'contactName' => 'Gebucht von', 'enteredBy' => 'Eingetragen von', 'contactEmail' => 'E-Mail', 'contactPhone' => 'Telefon',
        'statuses' => ['pending' => 'Anfrage', 'confirmed' => 'Bestätigt', 'rejected' => 'Abgelehnt'],
        'who' => ['me' => 'Meine', 'groups' => 'Meine Gruppen'],
        'usages' => ['church' => 'Gemeinde', 'private' => 'Privat'],
    ],
    'resources' => ['name' => 'Name', 'floor' => 'Geschoss', 'capacity' => 'Plätze', 'group' => 'Gruppe', 'owner' => 'Verantwortlich', 'deputy' => 'Stellvertretung', 'hasOwner' => 'Hat Verantwortliche',
        'rules' => 'Raumordnung', 'manual' => 'Anleitung', 'plan' => 'Plan', 'description' => 'Beschreibung', 'active' => 'Reservierbar',
        'units' => 'Buchungseinheiten', 'rooms' => 'Räume', 'roomCount' => 'Anzahl Räume', 'nameMissing' => 'Name fehlt noch'],
    'access' => ['name' => 'Schliessgruppe', 'teams' => 'Berechtigte Gruppen und Teams', 'teamCount' => 'Anzahl Gruppen', 'description' => 'Beschreibung', 'open' => 'Gruppe fehlt'],
    'keys' => ['key' => 'Schlüssel', 'description' => 'Wofür', 'person' => 'Person', 'issuedOn' => 'Ausgegeben am', 'returnedOn' => 'Zurück am', 'state' => 'Stand', 'states' => ['issued' => 'ausgegeben', 'returned' => 'zurück'],
        'note' => 'Bemerkung', 'gone' => 'Person ehemalig oder gelöscht', 'source' => 'Früherer Freitext', 'quantity' => 'Exemplare', 'issued' => 'Ausgegeben', 'free' => 'Noch da', 'people' => 'Bei', 'active' => 'Wird ausgegeben',
        'primary' => 'Primärschlüssel', 'secondary' => 'Zweitschlüssel', 'number' => 'Nummer', 'keyName' => 'Name im Schliesssystem', 'amount' => 'Anzahl'],
    'duties' => ['name' => 'Dienst', 'teams' => 'Teams', 'eventGroups' => 'Termingruppen', 'people' => 'Direkt zugeteilt', 'slots' => 'Einteilungen', 'description' => 'Beschreibung'],
    'rota' => [
        'event' => 'Termin', 'startsAt' => 'Datum', 'team' => 'Dienst', 'person' => 'Eingeteilt', 'group' => 'Termingruppe',
    ],
];
