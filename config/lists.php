<?php

/*
 * Alle Listen der Anwendung mit dem Recht, das zum Ansehen nötig ist (eines genügt).
 * Gespeicherte Ansichten (core_views) hängen an diesen IDs – nie umbenennen.
 * Eine neue Liste (ListDefinition mit <x-list-view>) wird hier angemeldet; ein Test prüft die Vollständigkeit.
 */

return [
    'people.people' => ['label' => 'Personen', 'permission' => ['people.read']],
    'people.trash' => ['label' => 'Papierkorb Personen', 'permission' => ['people.restore']],
    'admin.users' => ['label' => 'Benutzer', 'permission' => ['admin.users']],
    'admin.synology-users' => ['label' => 'Synology-Benutzer', 'permission' => ['admin.users']],
    'admin.audit' => ['label' => 'Protokoll', 'permission' => ['admin.audit', 'admin.system']],
    'events.events' => ['label' => 'Termine', 'permission' => []],
    'reservations.reservations' => ['label' => 'Reservationen', 'permission' => []],
    'reservations.rooms' => ['label' => 'Räume', 'permission' => ['reservations.resources', 'menu.admin.resources']],
    'reservations.units' => ['label' => 'Buchungseinheiten', 'permission' => ['reservations.resources', 'menu.admin.units']],
    'reservations.material' => ['label' => 'Material', 'permission' => ['reservations.resources', 'menu.admin.material']],
    'access.groups' => ['label' => 'Schliessgruppen', 'permission' => ['reservations.resources', 'menu.admin.access-groups']],
    'keys.keys' => ['label' => 'Schlüsselverwaltung', 'permission' => ['reservations.resources', 'menu.admin.keys']],
    'keys.people' => ['label' => 'Schlüssel nach Personen', 'permission' => ['keys.view']],
    'keys.assignments' => ['label' => 'Ausgegebene Schlüssel', 'permission' => ['keys.view']],
    'rota.rota' => ['label' => 'Dienstplan', 'permission' => []],
    'rota.duties' => ['label' => 'Dienste', 'permission' => ['rota.write']],
    'people.groups' => ['label' => 'Gruppen', 'permission' => ['people.read']],
    'portal.pages' => ['label' => 'Infoseiten', 'permission' => ['portal.pages.manage']],
    'people.groups.teams' => ['label' => 'Teams', 'permission' => ['people.read']],
    'people.groups.small' => ['label' => 'Kleingruppen', 'permission' => ['people.read']],
    'chat.tickets' => ['label' => 'Support-Tickets', 'permission' => ['chat.use']],
    'admin.plugins' => ['label' => 'Plugins', 'permission' => ['admin.plugins', 'menu.admin.plugins']],
];
