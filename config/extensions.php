<?php

/*
 * Erweiterbare Entitäten (ADR-0009): an diesen Datensätzen kann die Administration Zusatzfelder anlegen.
 * Schlüssel `<modul>.<objekt>` nie umbenennen (daran hängen Felder, Werte und Importprofile).
 */

return [
    'people.person' => [
        'module' => 'people',
        'label' => 'people.entities.person',
        'rights' => ['read' => 'people.read', 'write' => 'people.write', 'sensitive' => 'people.fields.sensitive'],
    ],
    'people.household' => [
        'module' => 'people',
        'label' => 'people.entities.household',
        'rights' => ['read' => 'people.read', 'write' => 'people.write', 'sensitive' => 'people.fields.sensitive'],
    ],
];
