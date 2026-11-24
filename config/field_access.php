<?php

/*
 * Felder, deren Sehen und Ändern pro Freischaltstufe in der Matrix (Administration → Rollen & Rechte) festgelegt wird.
 * Schlüssel `<entity>` wie in config/extensions.php; je Feld: Spalte in der Datenbank, Bezeichnung, sensibel ja/nein.
 *
 * Sensible Felder sind zusätzlich über das Recht `people.fields.sensitive` freigegeben (bisheriges Verhalten bleibt gültig).
 * Vorname und Nachname gehören nicht dazu: Sie identifizieren die Person und sind immer sichtbar.
 * Die Rechte-Schlüssel der Matrix lauten `field.<entity>.<feld>.read` und `field.<entity>.<feld>.write`.
 */

return [
    'people.person' => [
        'label' => 'Person',
        'sensitive_right' => 'people.fields.sensitive',
        'fields' => [
            'salutation' => ['label' => 'Anrede'],
            'gender' => ['label' => 'Geschlecht'],
            'birth_date' => ['label' => 'Geburtsdatum', 'sensitive' => true],
            'marital_status' => ['label' => 'Zivilstand'],
            'letter_salutation' => ['label' => 'Briefanrede'],
            'household_role' => ['label' => 'Rolle im Haushalt'],
            'mailing_preference' => ['label' => 'Versandweg'],
            'monthly_mailing' => ['label' => 'Monatsversand'],
            'mailing_items' => ['label' => 'Versand-Objekte'],
            'export_address' => ['label' => 'Adresse für Export'],
            'company' => ['label' => 'Firma'],
            'department' => ['label' => 'Abteilung'],
            'joined_on' => ['label' => 'Eintritt'],
            'left_on' => ['label' => 'Austritt'],
            'baptized_on' => ['label' => 'Taufe'],
            'died_on' => ['label' => 'Todestag'],
            'key_codes' => ['label' => 'Schlüssel', 'sensitive' => true],
            'notes' => ['label' => 'Bemerkungen', 'sensitive' => true],
        ],
    ],
];
