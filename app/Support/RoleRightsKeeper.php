<?php

namespace App\Support;

use App\Modules\Kool\KoolPeopleMigration;
use Illuminate\Support\Facades\DB;

/**
 * Spezialrechte (Rollen-Gruppen mit Basisrolle und Zusatzrechten) über eine Migration mit Leeren retten.
 *
 * Vor dem Leeren merkt sich snapshot() jede Rollen-Gruppe mit kOOL-ID, Pfad und Namen. Nach dem Einlesen ordnet restore() die Rechte
 * der neuen Gruppe zu: zuerst über die kOOL-ID, sonst über den Pfad (Obergruppen / Gruppe), sonst über den Namen – jeweils nur,
 * wenn genau eine Gruppe passt. Was nicht passt, bleibt in people_role_rights_kept stehen (Administration → Rollen & Rechte →
 * Spezialrechte) und kann dort von Hand einer Gruppe zugewiesen oder verworfen werden. Bei der nächsten Migration wird es erneut versucht.
 */
class RoleRightsKeeper
{
    /** @return list<array{group_name: string, group_path: ?string, kool_id: ?string, is_team: bool, grants_level: ?string, grant_keys: list<string>}> */
    public static function snapshot(): array
    {
        $grants = DB::table('people_group_grants')->get()->groupBy('group_id');
        $koolIds = DB::table('core_external_ids')->where(['source' => KoolPeopleMigration::SOURCE, 'entity' => 'people.group'])->pluck('external_id', 'local_id');
        $out = [];
        foreach (DB::table('people_groups')->where('is_role', true)->get(['id', 'name', 'is_team', 'grants_level']) as $g) {
            $out[] = [
                'group_name' => (string) $g->name, 'group_path' => self::path($g->id), 'kool_id' => isset($koolIds[$g->id]) ? (string) $koolIds[$g->id] : null,
                'is_team' => (bool) $g->is_team, 'grants_level' => $g->grants_level, 'grant_keys' => ($grants[$g->id] ?? collect())->pluck('key')->values()->all(),
            ];
        }

        return $out;
    }

    /**
     * Gemerkte Spezialrechte und früher nicht zugeordnete wieder Gruppen zuweisen.
     *
     * @param  list<array<string, mixed>>  $snapshot
     * @return array{restored: int, kept: int}
     */
    public static function restore(array $snapshot): array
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
        foreach ($snapshot as $item) {
            if ($gid = self::match($item)) {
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
