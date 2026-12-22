<?php

namespace App\Support;

use App\Modules\Access\AccessGroups;
use App\Modules\Kool\KoolPeopleMigration;
use Illuminate\Support\Facades\DB;

/**
 * Spezialrechte (Rollen-Gruppen mit Basisrolle und Zusatzrechten) über eine Migration mit Leeren retten.
 *
 * Gerettet wird auch, was sonst noch von Hand an Rollen-Gruppen, Teams, Moderatoren-Gruppen (Support-Kategorien) und im Schliesssystem berechtigten Gruppen hängt: das Kennzeichen «Team»,
 * inaktiv gesetzte Gruppen, von Hand hinzugefügte, entfernte und zum Leiter gemachte Mitglieder. Von Hand angelegte Gruppen dieser Art (ohne kOOL-ID)
 * kennt kOOL nicht; sie werden wieder angelegt. Das gilt bei jeder Migration, mit und ohne Leeren.
 *
 * Vor dem Leeren merkt sich snapshot() jede Rollen-Gruppe mit kOOL-ID, Pfad und Namen. Nach dem Einlesen ordnet restore() die Rechte
 * der neuen Gruppe zu: zuerst über die kOOL-ID, sonst über den Pfad (Obergruppen / Gruppe), sonst über den Namen – jeweils nur,
 * wenn genau eine Gruppe passt. Was nicht passt, bleibt in people_role_rights_kept stehen (Administration → Rollen & Rechte →
 * Spezialrechte) und kann dort von Hand einer Gruppe zugewiesen oder verworfen werden. Bei der nächsten Migration wird es erneut versucht.
 */
class RoleRightsKeeper
{
    /** @return list<array<string, mixed>> Rollen-Gruppen, Teams, Moderatoren-Gruppen und im Schliesssystem berechtigte Gruppen */
    public static function snapshot(): array
    {
        $grants = DB::table('people_group_grants')->get()->groupBy('group_id');
        $koolIds = DB::table('core_external_ids')->where(['source' => KoolPeopleMigration::SOURCE, 'entity' => 'people.group'])->pluck('external_id', 'local_id');
        $moderators = DB::table('chat_categories')->whereNotNull('moderator_group_id')->pluck('moderator_group_id')->all();
        $groups = DB::table('people_groups')->where(fn ($w) => $w->where('is_role', true)->orWhere('is_team', true)->orWhereIn('id', $moderators)->orWhereIn('id', AccessGroups::grantedGroupIds()))->get();
        $members = self::manualMembers($groups->pluck('id')->all());
        $out = [];
        foreach ($groups as $g) {
            $out[] = [
                'group_name' => (string) $g->name, 'group_path' => self::path($g->id), 'kool_id' => isset($koolIds[$g->id]) ? (string) $koolIds[$g->id] : null,
                'is_team' => (bool) $g->is_team, 'grants_level' => $g->grants_level, 'grant_keys' => ($grants[$g->id] ?? collect())->pluck('key')->values()->all(),
                'group_id' => $g->id, 'is_role' => (bool) $g->is_role, 'row' => (array) $g, 'members' => $members[$g->id] ?? [],
            ];
        }

        return $out;
    }

    /**
     * Was an den Mitgliedern von Hand geändert wurde. Hinzugefügt und entfernt steht im Protokoll (der letzte Eintrag je Person zählt).
     * Eine geänderte Rolle (Leiter, Stellvertreter) erkennt man am späteren updated_at: Die Migration setzt beide Zeitpunkte gleich.
     *
     * @param  list<string>  $groupIds
     * @return array<string, array<string, ?array<string, mixed>>> Gruppe → Person → Zeile (null = von Hand entfernt)
     */
    private static function manualMembers(array $groupIds): array
    {
        $rows = [];
        $out = [];
        foreach (DB::table('people_group_members')->whereIn('group_id', $groupIds)->get() as $m) {
            $rows[$m->group_id][$m->person_id] = (array) $m;
            if ($m->updated_at > $m->created_at) {
                $out[$m->group_id][$m->person_id] = (array) $m;
            }
        }
        $last = [];
        foreach (DB::table('core_audit_log')->where('entity', 'people_group')->whereIn('action', ['member_added', 'member_removed'])->whereIn('entity_id', $groupIds)->orderBy('id')->get(['entity_id', 'action', 'diff']) as $a) {
            $person = json_decode((string) $a->diff, true)['person'] ?? [];
            if ($id = $person['to'] ?? $person['from'] ?? null) {
                $last[$a->entity_id][$id] = $a->action;
            }
        }
        foreach ($last as $group => $persons) {
            foreach ($persons as $person => $action) {
                $row = $rows[$group][$person] ?? null;
                if (($action === 'member_added') === ($row !== null)) {
                    $out[$group][$person] = $row;
                }
            }
        }

        return $out;
    }

    /**
     * Gemerkte Spezialrechte und früher nicht zugeordnete wieder Gruppen zuweisen.
     *
     * @param  list<array<string, mixed>>  $snapshot
     * @param  array<string, string>  $personMap  frühere Personen-ID → neue, falls sie sich geändert hat (UserLinkKeeper)
     * @return array{restored: int, kept: int}
     */
    public static function restore(array $snapshot, array $personMap = []): array
    {
        $restored = 0;
        foreach (DB::table('people_role_rights_kept')->get() as $k) {
            $item = ['group_name' => $k->group_name, 'group_path' => $k->group_path, 'kool_id' => $k->kool_id, 'is_team' => (bool) $k->is_team,
                'grants_level' => $k->grants_level, 'grant_keys' => json_decode($k->grant_keys, true) ?: []];
            if ($gid = self::match($item)) {
                self::apply($gid, $item['grants_level'], $item['grant_keys']);
                DB::table('people_role_rights_kept')->where('id', $k->id)->delete();
                $restored++;
            }
        }
        $matched = [];
        foreach ($snapshot as $i => $item) {
            $matched[$i] = self::match($item) ?? ($item['kool_id'] === null ? self::recreate($item) : null);
        }
        foreach ($snapshot as $i => $item) {
            $gid = $matched[$i];
            if ($gid) {
                self::restoreGroup($gid, $item, $personMap);
            }
            if (! $item['is_role']) {
                continue;
            }
            if ($gid) {
                self::apply($gid, $item['grants_level'], $item['grant_keys']);
                $restored++;
            } else {
                DB::table('people_role_rights_kept')->insert([
                    'group_name' => $item['group_name'], 'group_path' => $item['group_path'], 'kool_id' => $item['kool_id'], 'is_team' => $item['is_team'],
                    'grants_level' => $item['grants_level'], 'grant_keys' => json_encode(array_values($item['grant_keys'])), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
        Permissions::flush();

        return ['restored' => $restored, 'kept' => DB::table('people_role_rights_kept')->count()];
    }

    /** Von Hand angelegte Gruppe (kOOL kennt sie nicht) mit der gleichen ID wieder anlegen. @param array<string, mixed> $item */
    private static function recreate(array $item): string
    {
        DB::table('people_groups')->insert(['parent_id' => null, 'is_role' => false, 'grants_level' => null] + $item['row']);

        return $item['group_id'];
    }

    /** Kennzeichen, Moderation und von Hand geänderte Mitglieder einer Gruppe wiederherstellen. @param array<string, mixed> $item @param array<string, string> $personMap */
    private static function restoreGroup(string $gid, array $item, array $personMap): void
    {
        $values = ['is_active' => $item['row']['is_active']] + ($item['is_team'] ? ['is_team' => true] : []);
        $parent = $item['row']['parent_id'];
        if ($item['kool_id'] === null && $gid === $item['group_id'] && $parent && DB::table('people_groups')->where('id', $parent)->exists()) {
            $values['parent_id'] = $parent;
        }
        DB::table('people_groups')->where('id', $gid)->update($values);
        if ($gid !== $item['group_id']) {
            DB::table('chat_categories')->where('moderator_group_id', $item['group_id'])->update(['moderator_group_id' => $gid]);
        }
        foreach ($item['members'] as $person => $row) {
            $person = $personMap[$person] ?? (string) $person;
            $key = ['group_id' => $gid, 'person_id' => $person];
            if ($row === null) {
                DB::table('people_group_members')->where($key)->delete();
            } elseif (DB::table('people_persons')->where('id', $person)->exists()) {
                DB::table('people_group_members')->updateOrInsert($key, ['role' => $row['role'], 'created_at' => $row['created_at'], 'updated_at' => $row['updated_at']]);
            }
        }
    }

    /** Nicht zugeordnete Spezialrechte von Hand einer Gruppe zuweisen. */
    public static function assign(int $keptId, string $groupId): void
    {
        $k = DB::table('people_role_rights_kept')->where('id', $keptId)->firstOrFail();
        DB::transaction(function () use ($k, $groupId) {
            self::apply($groupId, $k->grants_level, json_decode($k->grant_keys, true) ?: []);
            DB::table('people_role_rights_kept')->where('id', $k->id)->delete();
        });
        Permissions::flush();
        AccessLevel::reapplyGroup($groupId);
    }

    /** @return list<object> nicht zugeordnete Spezialrechte, mit grant_keys als Liste */
    public static function kept(): array
    {
        return DB::table('people_role_rights_kept')->orderBy('group_name')->get()
            ->map(function ($k) {
                $k->grant_keys = json_decode($k->grant_keys, true) ?: [];

                return $k;
            })->all();
    }

    /** @param array<string, mixed> $item */
    private static function match(array $item): ?string
    {
        if (($item['group_id'] ?? null) && DB::table('people_groups')->where('id', $item['group_id'])->exists()) {
            return $item['group_id'];
        }
        if ($item['kool_id'] ?? null) {
            $id = DB::table('core_external_ids')->where(['source' => KoolPeopleMigration::SOURCE, 'entity' => 'people.group', 'external_id' => $item['kool_id']])->value('local_id');
            if ($id && DB::table('people_groups')->where('id', $id)->exists()) {
                return $id;
            }
        }
        $candidates = DB::table('people_groups')->whereRaw('lower(name) = ?', [mb_strtolower(trim($item['group_name']))])->pluck('id')->all();
        if (count($candidates) > 1 && ($item['group_path'] ?? null)) {
            $candidates = array_values(array_filter($candidates, fn ($id) => mb_strtolower(self::path($id)) === mb_strtolower($item['group_path'])));
        }

        return count($candidates) === 1 ? $candidates[0] : null;
    }

    /** Basisrolle und Zusatzrechte auf eine Gruppe legen; hat sie schon welche, gilt die höhere Basisrolle und die Zusatzrechte werden ergänzt. @param list<string> $keys */
    private static function apply(string $groupId, ?string $level, array $keys): void
    {
        $current = DB::table('people_groups')->where('id', $groupId)->first(['is_role', 'grants_level']);
        if ($current && $current->is_role && LevelMatrix::rank($current->grants_level) > LevelMatrix::rank($level)) {
            $level = $current->grants_level;
        }
        DB::table('people_groups')->where('id', $groupId)->update(['is_role' => true, 'grants_level' => $level, 'updated_at' => now()]);
        $have = array_flip(DB::table('people_group_grants')->where('group_id', $groupId)->pluck('key')->all());
        foreach (array_unique($keys) as $key) {
            if (! isset($have[$key])) {
                DB::table('people_group_grants')->insert(['group_id' => $groupId, 'key' => $key]);
            }
        }
    }

    /** «Obergruppe / Untergruppe / Gruppe» */
    private static function path(string $groupId): string
    {
        $names = [];
        $seen = [];
        while ($groupId && ! isset($seen[$groupId]) && ($g = DB::table('people_groups')->where('id', $groupId)->first(['name', 'parent_id']))) {
            $seen[$groupId] = true;
            array_unshift($names, (string) $g->name);
            $groupId = (string) $g->parent_id;
        }

        return implode(' / ', $names);
    }
}
