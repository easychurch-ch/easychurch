<?php

/*
 * Importziele (ADR-0008). Reihenfolge = Reihenfolge in der Auswahl.
 * Module melden hier ihre Ziele an (Klassen, die App\Support\Import\Target erweitern).
 */

return [
    'targets' => [
        App\Modules\People\Import\HouseholdTarget::class,
        App\Modules\People\Import\PersonTarget::class,
        App\Modules\People\Import\ContactTarget::class,
        App\Modules\People\Import\AddressTarget::class,
        App\Modules\People\Import\RelationshipTarget::class,
    ],

    // Hochgeladene Dateien bis zur Ausführung (storage/app/private/imports), danach gelöscht
    'max_file_mb' => 20,
];
