<?php

namespace App\Support;

use App\Models\User;

/**
 * Hinweis zum Schutz von Personendaten: Ab «Mitglied» (oder mit einem Recht auf Kontaktangaben) ist die Personensuche erst nutzbar,
 * wenn der Benutzer den Hinweis gelesen und bestätigt hat. Wer nur Namen sieht, braucht keine Bestätigung.
 */
class Nda
{
    public static function required(User $user): bool
    {
        return $user->hasLevel('member')
            || Permissions::can($user, 'people.directory.address')
            || Permissions::can($user, 'people.directory.phone')
            || Permissions::can($user, 'people.contact.request');
    }

    /** Darf die Suche benutzt werden? Beim Support mit angenommener Identität genügt die Bestätigung des Administrators. */
    public static function satisfied(User $user): bool
    {
        return ! self::required($user) || $user->nda_accepted_at !== null || Impersonation::impersonator()?->nda_accepted_at !== null;
    }
}
