<?php

namespace App\Modules\Access;

use App\Support\Audit;
use App\Support\Settings;
use App\Support\SmallGroupLeaderGroup;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Schliessgruppen (access_groups) und die Gruppen und Teams, deren Mitglieder darauf berechtigt sind (access_group_grants).
 * easychurch hält nur fest, wer berechtigt ist; Karten und Schlösser verwaltet das Schliesssystem.
 *
 * Eine Berechtigung ohne group_id wartet auf ihre Gruppe: Die Zuordnungsdatei wird einmal hinterlegt (importFile), auch vor der ersten kOOL-Migration.
 * Nach jeder Migration sucht resolve() die Gruppen mit diesem Namen. Verbundene Berechtigungen fasst die Migration nie mehr an, und was von Hand
 * entfernt wurde, kommt nicht zurück, weil es nicht mehr wartet.
 */
class AccessGroups
{
    private const FILE = 'infrastructure';

    private static ?bool $ready = null;

    /** Datenbank-Anpassung vorhanden? (Menü, Gruppen und Migration sollen auch vor dem Update funktionieren.) */
    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('access_group_grants');
    }

    /** Hinterlegte Zuordnung. @return array{name: string, at: string, rows: int}|null */
    public static function file(): ?array
    {
        return Settings::get(self::FILE, 'access_file');
    }

    public static function create(string $name, ?string $description = null): string
    {
        $id = (string) Str::uuid7();
        DB::table('access_groups')->insert(['id' => $id, 'name' => $name, 'description' => $description, 'created_at' => now(), 'updated_at' => now()]);
        Audit::log('access_group', $id, 'created', ['name' => ['from' => null, 'to' => $name]]);

        return $id;
    }

    /** Gruppe oder Team berechtigen; ist sie es schon, gilt die neue Angabe zu den Untergruppen. */
    public static function grant(string $accessGroupId, object $group, bool $subgroups = false, bool $fromFile = false): void
    {
        $key = ['access_group_id' => $accessGroupId, 'group_id' => $group->id];
        $old = DB::table('access_group_grants')->where($key)->first();
        if ($old && (bool) $old->include_subgroups === $subgroups) {
            return;
        }
        if ($old) {
            DB::table('access_group_grants')->where('id', $old->id)->update(['include_subgroups' => $subgroups, 'updated_at' => now()]);
        } else {
            DB::table('access_group_grants')->insert($key + ['id' => (string) Str::uuid7(), 'group_name' => $group->name, 'include_subgroups' => $subgroups, 'from_file' => $fromFile, 'created_at' => now(), 'updated_at' => now()]);
        }
        Audit::log('access_group', $accessGroupId, 'granted', ['group' => ['from' => $old ? $group->name : null, 'to' => $group->name], 'include_subgroups' => ['from' => $old ? (bool) $old->include_subgroups : null, 'to' => $subgroups]]);
    }

    public static function revoke(object $grant): void
    {
        DB::table('access_group_grants')->where('id', $grant->id)->delete();
        Audit::log('access_group', $grant->access_group_id, 'revoked', ['group' => ['from' => $grant->group_name, 'to' => null]]);
    }

    /** Die Gruppe wird gelöscht: ihre Berechtigungen fallen weg. */
    public static function forgetGroup(string $groupId): void
    {
        if (self::ready()) {
            DB::table('access_group_grants')->where('group_id', $groupId)->get()->each(fn ($g) => self::revoke($g));
        }
    }

    /**
     * Zuordnung hinterlegen: fehlende Schliessgruppen anlegen, vorhandene Gruppen berechtigen, die übrigen warten auf die Migration.
     * Ersetzt, was von einer früheren Datei noch wartet; bestehende Berechtigungen bleiben.
     *
     * @param  list<array{0: string, 1: string}>  $rows  [Team, Schliessgruppe]
     * @return array{created: int, linked: int, known: int, open: int}
     */
    public static function importFile(array $rows, string $fileName): array
    {
        return DB::transaction(function () use ($rows, $fileName) {
            $r = ['created' => 0, 'linked' => 0, 'known' => 0, 'open' => 0];
            DB::table('access_group_grants')->whereNull('group_id')->where('from_file', true)->delete();
            $index = self::groupIndex();
            $ids = [];
            foreach ($rows as [$team, $access]) {
                $key = mb_strtolower($access);
                if (! $id = $ids[$key] ??= DB::table('access_groups')->where('name', $access)->value('id')) {
                    $id = $ids[$key] = self::create($access);
                    $r['created']++;
                }
                $group = self::match($team, $index);
                if (! $group) {
                    DB::table('access_group_grants')->insert(['id' => (string) Str::uuid7(), 'access_group_id' => $id, 'group_name' => $team, 'from_file' => true, 'created_at' => now(), 'updated_at' => now()]);
                    $r['open']++;
                } elseif (DB::table('access_group_grants')->where(['access_group_id' => $id, 'group_id' => $group->id])->exists()) {
                    $r['known']++;
                } else {
                    self::grant($id, $group, fromFile: true);
                    $r['linked']++;
                }
            }
            Settings::set(self::FILE, 'access_file', ['name' => mb_substr($fileName, 0, 120), 'at' => now()->toIso8601String(), 'rows' => count($rows)]);

            return $r;
        });
    }

    /**
     * Nach einer kOOL-Migration: wartende Berechtigungen mit ihrer Gruppe verbinden.
     *
     * @return array{linked: int, open: int}
     */
    public static function resolve(): array
    {
        // Gruppen, die beim Leeren verschwunden sind: wieder auf eine Gruppe mit diesem Namen warten
        DB::table('access_group_grants')->whereNotNull('group_id')->whereNotIn('group_id', DB::table('people_groups')->select('id'))->update(['group_id' => null]);
        $linked = 0;
        $open = DB::table('access_group_grants')->whereNull('group_id')->get();
        $index = $open->isEmpty() ? [] : self::groupIndex();
        foreach ($open as $g) {
            if ($group = self::match($g->group_name, $index)) {
                self::connect($g, $group);
                $linked++;
            }
        }

        return ['linked' => $linked, 'open' => $open->count() - $linked];
    }

    /** Wartende Berechtigung mit einer Gruppe verbinden. */
    public static function connect(object $grant, object $group): void
    {
        if (DB::table('access_group_grants')->where(['access_group_id' => $grant->access_group_id, 'group_id' => $group->id])->exists()) {
            DB::table('access_group_grants')->where('id', $grant->id)->delete();   // schon berechtigt

            return;
        }
        DB::table('access_group_grants')->where('id', $grant->id)->update(['group_id' => $group->id, 'group_name' => $group->name, 'updated_at' => now()]);
        Audit::log('access_group', $grant->access_group_id, 'granted', ['group' => ['from' => null, 'to' => $group->name]]);
    }

    /** Wartende Berechtigungen, sobald es überhaupt Gruppen gibt (vor der ersten Migration ist Warten normal). */
    public static function openCount(): int
    {
        return self::ready() && DB::table('people_groups')->exists() ? DB::table('access_group_grants')->whereNull('group_id')->count() : 0;
    }

    /** IDs der Gruppen mit einer Berechtigung (RoleRightsKeeper rettet sie samt Handänderungen über das Leeren). @return list<string> */
    public static function grantedGroupIds(): array
    {
        return self::ready() ? DB::table('access_group_grants')->whereNotNull('group_id')->distinct()->pluck('group_id')->all() : [];
    }

    /** Berechtigungen einer Schliessgruppe oder einer Gruppe, wartende zuletzt. @param array<string, string> $where */
    public static function grants(array $where): Collection
    {
        return DB::table('access_group_grants as a')->join('access_groups as z', 'z.id', '=', 'a.access_group_id')->leftJoin('people_groups as g', 'g.id', '=', 'a.group_id')
            ->where(collect($where)->mapWithKeys(fn ($v, $c) => ["a.{$c}" => $v])->all())->orderByRaw('g.id is null')->orderBy('z.name')->orderByRaw('coalesce(g.name, a.group_name)')
            ->get(['a.*', 'z.name as access_name', 'g.id as gid', 'g.name as current_name', 'g.is_team', 'g.is_active', DB::raw('exists (select 1 from people_groups c where c.parent_id = g.id) as has_children')]);
    }

    /**
     * Wer auf die Schliessgruppe berechtigt ist, jede Person einmal. Ohne inaktive Gruppen, gelöschte und ehemalige Personen.
     *
     * @return Collection<int, object> id, first_name, last_name, groups (Namen der Gruppen, über die sie berechtigt ist)
     */
    public static function people(string $accessGroupId): Collection
    {
        $groups = DB::table('people_groups')->get(['id', 'parent_id', 'is_active'])->keyBy('id');
        $children = $groups->groupBy('parent_id');
        $ids = [];
        foreach (DB::table('access_group_grants')->where('access_group_id', $accessGroupId)->whereNotNull('group_id')->get() as $grant) {
            $stack = [$grant->group_id];
            $seen = [];
            while ($stack) {
                $id = array_pop($stack);
                if (isset($seen[$id]) || ! ($groups[$id]->is_active ?? false)) {
                    continue;   // unter einer inaktiven Gruppe gilt nichts
                }
                $seen[$id] = $ids[$id] = true;
                if ($grant->include_subgroups) {
                    array_push($stack, ...($children[$id] ?? collect())->pluck('id'));
                }
            }
        }

        return DB::table('people_group_members as m')->join('people_persons as p', 'p.id', '=', 'm.person_id')->join('people_groups as g', 'g.id', '=', 'm.group_id')
            ->whereIn('m.group_id', array_keys($ids))->whereNull('p.deleted_at')->whereNotIn('p.status', ['former', 'anonymized'])
            ->orderBy('p.last_name')->orderBy('p.first_name')->orderBy('g.name')->get(['p.id', 'p.first_name', 'p.last_name', 'g.name as group'])
            ->groupBy('id')->map(fn ($rows) => (object) ['id' => $rows[0]->id, 'first_name' => $rows[0]->first_name, 'last_name' => $rows[0]->last_name, 'groups' => $rows->pluck('group')->unique()->values()->all()])->values();
    }

    /** Zum Vergleichen: «Royal-Rangers», «Royal Rangers» und «RoyalRangers» sind dieselbe Gruppe. */
    private static function norm(string $name): string
    {
        return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($name));
    }

    /** @return array<string, list<object>> */
    private static function groupIndex(): array
    {
        $out = [];
        foreach (DB::table('people_groups')->get(['id', 'name', 'is_team', 'purpose']) as $g) {
            $out[self::norm($g->name)][] = $g;
            if ($g->purpose === SmallGroupLeaderGroup::PURPOSE) {   // heisst in kOOL anders
                $out[self::norm(SmallGroupLeaderGroup::KOOL_NAME)][] = $g;
            }
        }

        return $out;
    }

    /** Gruppe mit diesem Namen, nur wenn es eindeutig ist: genau gleiche Schreibweise geht vor, dann Team vor Gruppe. @param array<string, list<object>> $index */
    private static function match(string $name, array $index): ?object
    {
        $found = collect(self::norm($name) === '' ? [] : ($index[self::norm($name)] ?? []));
        foreach ([fn ($g) => mb_strtolower(trim($g->name)) === mb_strtolower(trim($name)), fn ($g) => (bool) $g->is_team] as $better) {
            if ($found->count() > 1 && ($some = $found->filter($better))->isNotEmpty()) {
                $found = $some;
            }
        }

        return $found->count() === 1 ? $found->first() : null;
    }
}
