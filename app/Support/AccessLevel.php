<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Freischaltstufe eines Kontos aus dem Personendatensatz: Besucher, Mitglied, Mitarbeiter, Leiter, Angestellte, Gemeindeleitung.
 * Ohne verknüpfte Person ist ein Konto Besucher. Die grobe Stufe (tier) folgt daraus: Besucher/Mitglied → community, ab Mitarbeiter → staff.
 * Administrator (admin) kommt nur aus der Plattform-Admin-Gruppe (SSO) bzw. ist der eingebaute Administrator.
 */
class AccessLevel
{
    public const TIER = ['visitor' => 'community', 'member' => 'community', 'staff' => 'staff', 'leader' => 'staff', 'employee' => 'staff', 'leadership' => 'staff'];

    /**
     * Stufe aus der verknüpften Person übernehmen.
     *
     * @param  bool|null  $platformAdmin  true/false beim SSO-Login (Plattform-Admin-Gruppe), null = Admin-Stufe unverändert lassen
     */
    public static function apply(User $user, ?bool $platformAdmin = null): void
    {
        if ($user->is_local) {
            return;
        }
        $level = (string) (DB::table('people_persons')->where('user_id', $user->id)->whereNull('deleted_at')->value('level') ?: 'visitor');
        $level = in_array($level, User::LEVELS, true) ? $level : 'visitor';
        $admin = $platformAdmin ?? ($user->tier === 'admin');
        $tier = $admin ? 'admin' : self::TIER[$level];
        if ($user->level === $level && $user->tier === $tier) {
            return;
        }
        $before = ['level' => $user->level, 'tier' => $user->tier];
        $user->forceFill(['level' => $level, 'tier' => $tier])->save();
        Audit::log('user', (string) $user->id, 'level_changed', ['level' => ['from' => $before['level'], 'to' => $level], 'tier' => ['from' => $before['tier'], 'to' => $tier]]);
    }
}
