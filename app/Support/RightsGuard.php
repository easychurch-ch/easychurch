<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Niemand vergibt über Gruppen mehr Rechte, als er selbst hat. In Gruppen, die als Rolle markiert sind, nimmt nur auf, wer Rollen
 * festlegen darf (people.groups.roles); alle anderen schlagen vor. Dasselbe gilt, wenn die Mitgliedschaft über die Regeln der
 * Standardrollen (LevelRules) eine höhere Stufe gäbe als die eigene.
 * Dieselbe Grenze gilt für Spezialrollen, die Stufe einer Person und das Verknüpfen von Konten: Ausser der Stufe Administration
 * ändert niemand die eigenen Rechte oder gibt jemandem mehr, als er selbst hat.
 */
class RightsGuard
{
    public static function mayAssignRoles(User $by): bool
    {
        return Gate::forUser($by)->allows('people.groups.roles');
    }

    /** Darf der Benutzer die Person NICHT selbst in die Gruppe aufnehmen bzw. ihr dort diese Funktion geben? */
    public static function blocksMember(User $by, string $groupId, string $personId, string $role): bool
    {
        if (self::mayAssignRoles($by)) {
            return false;
        }

        return DB::table('people_groups')->where(['id' => $groupId, 'is_role' => true])->exists() || self::raisesLevel($by, $groupId, $personId, $role);
    }

    /** Bekäme die Person durch diese Mitgliedschaft über die Regeln eine höhere Stufe als der Benutzer selbst? */
    public static function raisesLevel(User $by, string $groupId, string $personId, string $role): bool
    {
        if (self::mayAssignRoles($by)) {
            return false;
        }
        $after = self::rank(LevelRules::levelsFor($personId, [$groupId, $role]));

        return $after > self::rank(LevelRules::levelsFor($personId)) && $after > self::ownRank($by);
    }

    /**
     * Änderung an einer Gruppe (Name, übergeordnete Gruppe, aktiv) ausführen und zurücknehmen, wenn Mitglieder dadurch mehr Rechte
     * erhielten, als der Benutzer selbst hat.
     */
    public static function changeGroup(User $by, object $group, array $values, callable $change): void
    {
        if (self::mayAssignRoles($by)) {
            $change();

            return;
        }
        if ($group->is_role && ! $group->is_active && ($values['is_active'] ?? false)) {
            throw ValidationException::withMessages(['is_active' => 'Diese Gruppe ist eine Rolle. Aktivieren kann sie nur die Systemadministration.']);
        }
        $persons = self::membersOfTree($group->id);
        DB::transaction(function () use ($by, $persons, $change) {
            $before = LevelRules::levelsForMany($persons);
            $own = self::ownRank($by);   // vor der Änderung: sie könnte auch die eigene Stufe anheben
            $change();
            foreach (LevelRules::levelsForMany($persons) as $id => $levels) {
                if (self::rank($levels) > max($own, self::rank($before[$id] ?? []))) {
                    throw ValidationException::withMessages(['name' => 'Mit dieser Änderung erhielten Mitglieder höhere Rechte als du selbst hast. Bitte wende dich an die Systemadministration.']);
                }
            }
        });
    }

    /**
     * Hat der Benutzer alle diese Rechte selbst? Sensible Rechte vergibt nur die Stufe Administration.
     *
     * @param  iterable<string>  $keys
     */
    public static function holdsAll(User $by, iterable $keys): bool
    {
        if ($by->tier === 'admin') {
            return true;
        }
        foreach ($keys as $key) {
            if ((config('permissions')[$key]['sensitive'] ?? false) || ! Permissions::can($by, $key)) {
                return false;
            }
        }

        return true;
    }

    /** Darf der Benutzer diese Spezialrolle zuweisen oder entziehen? */
    public static function mayAssignRole(User $by, string $roleId): bool
    {
        return self::holdsAll($by, DB::table('core_role_permissions')->where('role_id', $roleId)->pluck('permission_key'));
    }

    /**
     * Darf der Benutzer Stufe und Konto dieser Person ändern? null = ja, sonst der Grund.
     *
     * @param  string|null  $level  neue Stufe der Person
     * @param  int|null  $account  Konto, das verknüpft wird
     */
    public static function accessBlock(User $by, string $personId, ?string $level = null, ?int $account = null): ?string
    {
        if ($by->tier === 'admin') {
            return null;
        }
        if ($account === (int) $by->id || DB::table('people_persons')->where(['id' => $personId, 'user_id' => $by->id])->exists()) {
            return 'Den eigenen Zugang ändert nur ein Administrator.';
        }
        $groupKeys = DB::table('people_group_members as m')->join('people_groups as g', 'g.id', '=', 'm.group_id')->join('people_group_grants as gg', 'gg.group_id', '=', 'g.id')
            ->where('m.person_id', $personId)->where('g.is_role', true)->where('g.is_active', true)->distinct()->pluck('gg.key')
            ->filter(fn ($k) => array_key_exists($k, config('permissions')));   // Menüpunkte und Felder zählen nicht als Rechte
        if (self::rank([$level ?? 'visitor', ...AccessLevel::heldByPerson($personId)]) > self::ownRank($by) || ! self::holdsAll($by, $groupKeys)) {
            return 'Diese Person hat oder erhielte damit mehr Rechte als du selbst. Das ändert nur ein Administrator.';
        }

        return null;
    }

    /** @return list<string> Mitglieder der Gruppe und aller Untergruppen */
    private static function membersOfTree(string $groupId): array
    {
        $children = DB::table('people_groups')->whereNotNull('parent_id')->get(['id', 'parent_id'])->groupBy('parent_id');
        $seen = [];
        $stack = [$groupId];
        while ($stack) {
            $id = array_pop($stack);
            if (! isset($seen[$id])) {
                $seen[$id] = true;
                array_push($stack, ...($children[$id] ?? collect())->pluck('id')->all());
            }
        }

        return DB::table('people_group_members')->whereIn('group_id', array_keys($seen))->distinct()->pluck('person_id')->all();
    }

    private static function ownRank(User $by): int
    {
        return self::rank([$by->level ?? 'visitor', ...AccessLevel::held((int) $by->id)]);
    }

    /** @param list<string> $levels */
    private static function rank(array $levels): int
    {
        return LevelMatrix::rank(AccessLevel::highest($levels));
    }
}
