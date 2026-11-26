<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Rechte aus der Leitung einer Gruppe: Wer in einer Gruppe als Leiter oder Stellvertreter eingetragen ist, sieht diese Gruppe samt Untergruppen und ihre
 * Mitglieder (ohne sensible Felder), trägt Mitglieder aus, ändert Rollen und schlägt neue Personen vor (das Sekretariat bestätigt). Dazu darf er die Kontaktdaten
 * der Mitglieder bearbeiten. Kleingruppen-Leiter dürfen zusätzlich genau ihre Kleingruppen bearbeiten (Stammdaten).
 * Alles gilt nur für bestätigte Mitglieder; offene Vorschläge (people_member_requests) geben keinen Zugang.
 */
class GroupAccess
{
    /** @var array<int, array{groups: list<string>, small: list<string>}> */
    private static array $cache = [];

    public static function flush(): void
    {
        self::$cache = [];
    }

    /** @return array{groups: list<string>, small: list<string>} */
    private static function led(User $user): array
    {
        if (isset(self::$cache[$user->id])) {
            return self::$cache[$user->id];
        }
        $pid = DB::table('people_persons')->where('user_id', $user->id)->whereNull('deleted_at')->value('id');
        $groups = [];
        $small = [];
        if ($pid) {
            $roots = DB::table('people_group_members')->where('person_id', $pid)->whereIn('role', ['leader', 'deputy'])->pluck('group_id')->all();
            if ($roots) {
                $parents = DB::table('people_groups')->pluck('parent_id', 'id')->all();
                $children = [];
                foreach ($parents as $child => $parent) {
                    if ($parent) {
                        $children[$parent][] = $child;
                    }
                }
                $stack = $roots;
                while ($stack) {
                    $id = array_pop($stack);
                    if (isset($groups[$id])) {
                        continue;
                    }
                    $groups[$id] = true;
                    array_push($stack, ...($children[$id] ?? []));
                }
            }
            $small = DB::table('people_small_group_members')->where('person_id', $pid)->whereIn('role', ['leader', 'deputy'])->pluck('small_group_id')->all();
        }

        return self::$cache[$user->id] = ['groups' => array_keys($groups), 'small' => array_values($small)];
    }

    /** @return list<string> Gruppen (mit Untergruppen), die der Benutzer leitet */
    public static function ledGroups(User $user): array
    {
        return self::led($user)['groups'];
    }

    /** @return list<string> */
    public static function ledSmallGroups(User $user): array
    {
        return self::led($user)['small'];
    }

    public static function leadsAny(?User $user): bool
    {
        return $user && (self::led($user)['groups'] || self::led($user)['small']);
    }

    public static function leadsGroup(User $user, string $id): bool
    {
        return in_array($id, self::led($user)['groups'], true);
    }

    public static function leadsSmall(User $user, string $id): bool
    {
        return in_array($id, self::led($user)['small'], true);
    }

    /** Mitglieder einer Gruppe verwalten: Recht «Gruppen verwalten» oder Leitung der Gruppe. */
    public static function managesGroup(User $user, string $id): bool
    {
        return Gate::forUser($user)->allows('people.groups') || self::leadsGroup($user, $id);
    }

    public static function managesSmall(User $user, string $id): bool
    {
        return Gate::forUser($user)->allows('people.groups') || self::leadsSmall($user, $id);
    }

    /** Die Person ist bestätigtes Mitglied einer Gruppe oder Kleingruppe, die der Benutzer leitet. */
    public static function ledPerson(User $user, string $personId): bool
    {
        $l = self::led($user);

        return ($l['groups'] && DB::table('people_group_members')->where('person_id', $personId)->whereIn('group_id', $l['groups'])->exists())
            || ($l['small'] && DB::table('people_small_group_members')->where('person_id', $personId)->whereIn('small_group_id', $l['small'])->exists());
    }

    /** Personendaten ansehen: Recht «Personen ansehen» oder Leitung einer Gruppe der Person. */
    public static function seesPerson(User $user, string $personId): bool
    {
        return Gate::forUser($user)->allows('people.read') || self::ledPerson($user, $personId);
    }

    /** Kontakte und Adresse bearbeiten: Recht «Personen bearbeiten» oder Leitung einer Gruppe der Person. */
    public static function editsContacts(User $user, string $personId): bool
    {
        return Gate::forUser($user)->allows('people.write') || self::ledPerson($user, $personId);
    }
}
