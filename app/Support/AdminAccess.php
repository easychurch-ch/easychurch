<?php

namespace App\Support;

use Illuminate\Support\Facades\Gate;

/**
 * Systemadministration: Ansehen und Ändern sind getrennt. Wer den Menüpunkt in der Matrix hat (Stufe Mitarbeiter oder höher),
 * sieht die Seite und weiss, was es dort gibt – ändern darf nur, wer das zugehörige Recht hat. Ohne Recht ist die Seite schreibgeschützt
 * (Layout sperrt alle Eingaben), die Änderungs-Routen prüfen das Recht weiterhin selbst.
 */
class AdminAccess
{
    /** Seite öffnen ($menuRoute: Menüpunkt, zu dem eine Unterseite gehört). Gibt zurück, ob die Person auch ändern darf; sonst 403 oder Nur-Lesen-Modus. */
    public static function view(string $right, ?string $menuRoute = null): bool
    {
        if (Gate::allows($right)) {
            return true;
        }
        $user = auth()->user();
        $route = $menuRoute ?? request()->route()?->getName();
        abort_unless($user && $route && $user->hasTier('staff') && Permissions::can($user, 'menu.'.$route), 403);
        request()->attributes->set('admin.readonly', true);

        return false;
    }
}
