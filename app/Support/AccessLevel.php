<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Freischaltstufe eines Kontos: Registriert (Grundrecht nach der Registrierung), Mitglied, Mitarbeiter, Leiter, Gemeindeleitung, Angestellte.
 * Die Rollen ab Mitglied kommen aus den Regeln (LevelRules), dem Personendatensatz und aus Gruppen/Teams, die eine Rolle erteilen (people_groups.grants_level);
 * mehrere Rollen addieren sich. Die höchste bestimmt die grobe Stufe. Ohne verknüpfte Person ist ein Konto nur registriert. Die grobe Stufe (tier) folgt daraus: Besucher/Mitglied → community, ab Mitarbeiter → staff.
 * Administrator (admin) kommt aus der Plattform-Admin-Gruppe (SSO), wird unter «Benutzer» vergeben (users.admin_manual) oder ist der eingebaute Administrator.
 */
class AccessLevel
{
    public const TIER = ['visitor' => 'community', 'member' => 'community', 'staff' => 'staff', 'leader' => 'staff', 'employee' => 'staff', 'leadership' => 'staff'];

    /**
     * Alle Rollen eines Kontos: Stufe der verknüpften Person plus Rollen der Gruppen/Teams, in denen die Person Mitglied ist.
     *
     * @return list<string>
     */
    public static function held(int $userId): array
    {
        $id = DB::table('people_persons')->where('user_id', $userId)->whereNull('deleted_at')->value('id');

        return $id ? self::heldByPerson($id) : ['visitor'];
    }

    /** Rollen, die eine Person mitbringt, auch ohne Konto. @return list<string> */
    public static function heldByPerson(string $personId): array
    {
        $person = DB::table('people_persons')->where('id', $personId)->whereNull('deleted_at')->first(['id', 'level']);
        if (! $person) {
            return ['visitor'];
        }
        $levels = DB::table('people_group_members as m')->join('people_groups as g', 'g.id', '=', 'm.group_id')
            ->where('m.person_id', $person->id)->where('g.is_active', true)->where('g.is_role', true)->whereNotNull('g.grants_level')->pluck('g.grants_level')->all();
        $levels[] = $person->level ?: 'visitor';
        $levels = array_merge($levels, LevelRules::levelsFor($person->id));   // Regeln der Standardrollen (Felder, Gruppen, Leitung)

        return array_values(array_unique(array_filter($levels, fn ($l) => in_array($l, User::LEVELS, true))));
    }

    /**
     * Bringt die Person Rechte mit, die eine reine E-Mail-Bestätigung nicht freischalten soll? Ab «Leiter» oder mit Rechten aus einer
     * Rollen-Gruppe verknüpft das Sekretariat das Konto von Hand.
     */
    public static function isElevated(string $personId): bool
    {
        return LevelMatrix::rank(self::highest(self::heldByPerson($personId))) >= LevelMatrix::rank('leader')
            || DB::table('people_group_members as m')->join('people_groups as g', 'g.id', '=', 'm.group_id')->join('people_group_grants as gg', 'gg.group_id', '=', 'g.id')
                ->where('m.person_id', $personId)->where('g.is_role', true)->exists();
    }

    /** Höchste der Rollen (bestimmt die grobe Stufe). @param list<string> $levels */
    public static function highest(array $levels): string
    {
        usort($levels, fn ($a, $b) => array_search($b, User::LEVELS, true) <=> array_search($a, User::LEVELS, true));

        return $levels[0] ?? 'visitor';
    }

    /** Stufe der Konten neu bestimmen, wenn sich Mitglieder oder die Rolle einer Gruppe ändern. @param list<string> $personIds */
    public static function reapplyPersons(array $personIds): void
    {
        foreach (DB::table('people_persons')->whereIn('id', $personIds)->whereNotNull('user_id')->pluck('user_id') as $uid) {
            if ($user = User::find($uid)) {
                self::apply($user);
            }
        }
    }

    /** Stufe aller Mitglieder einer Gruppe neu bestimmen. */
    public static function reapplyGroup(string $groupId): void
    {
        self::reapplyPersons(DB::table('people_group_members')->where('group_id', $groupId)->pluck('person_id')->all());
    }

    /** Mail bei Rollenwechsel (in Anmeldung & SSO einschaltbar). Nur an Konten, die sich schon angemeldet haben: still angelegte Konten (Migration) bekommen nie Post. */
    private static function notify(User $user, ?string $from, string $to): void
    {
        if (! \App\Http\Controllers\Admin\AuthSettingsController::get('notify_role_change', false) || ! $user->email || ! $user->email_verified_at) {
            return;
        }
        try {
            $site = site_name();
            $lv = fn (?string $l) => $l ? __("tier.level.$l") : '–';
            \Illuminate\Support\Facades\Mail::raw("Hallo {$user->name}\n\nDeine Rolle bei {$site} hat sich geändert: {$lv($from)} → {$lv($to)}.\n\nDie Änderung gilt ab sofort.", fn ($m) => $m->to($user->email)->subject("Deine Rolle bei {$site} hat sich geändert"));
        } catch (\Throwable) {
            // Mail nicht zustellbar: die Stufe ist trotzdem gesetzt
        }
    }

    /**
     * Stufe aus der verknüpften Person übernehmen (Regeln, Gruppen, Personendatensatz); fällt eine Rolle weg, gilt die nächsttiefere zutreffende.
     *
     * @param  bool|null  $platformAdmin  true/false beim SSO-Login (Plattform-Admin-Gruppe), null = Admin-Stufe unverändert lassen
     */
    public static function apply(User $user, ?bool $platformAdmin = null): void
    {
        if ($user->is_local) {
            return;
        }
        $level = self::highest(self::held($user->id));
        $admin = $user->admin_manual || ($platformAdmin ?? ($user->tier === 'admin'));
        $tier = $admin ? 'admin' : self::TIER[$level];
        if ($user->level === $level && $user->tier === $tier) {
            return;
        }
        $before = ['level' => $user->level, 'tier' => $user->tier];
        $user->forceFill(['level' => $level, 'tier' => $tier])->save();
        Audit::log('user', (string) $user->id, 'level_changed', ['level' => ['from' => $before['level'], 'to' => $level], 'tier' => ['from' => $before['tier'], 'to' => $tier]]);
        if ($before['level'] !== $level) {
            self::notify($user, $before['level'], $level);
        }
    }
}
