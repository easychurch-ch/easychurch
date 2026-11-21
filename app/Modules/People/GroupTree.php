<?php

namespace App\Modules\People;

use Illuminate\Support\Facades\DB;

/** Gruppenbaum (wie kOOL): Hierarchie über parent_id, Mitgliederzahlen, Pfad und Nachfahren. */
class GroupTree
{
    /** @return \Illuminate\Support\Collection<string, object> alle Gruppen, nach ID, mit ->members (direkte Mitglieder) */
    public static function all(): \Illuminate\Support\Collection
    {
        $counts = DB::table('people_group_members as m')->join('people_persons as p', 'p.id', '=', 'm.person_id')->whereNull('p.deleted_at')->groupBy('m.group_id')->pluck(DB::raw('count(*)'), 'm.group_id');

        return DB::table('people_groups')->orderBy('sort_order')->orderBy('name')->get()->each(fn ($g) => $g->members = (int) ($counts[$g->id] ?? 0))->keyBy('id');
    }

    /**
     * Verschachtelter Baum ab einer Gruppe (null = alle obersten). Jeder Knoten: id, name, is_team, members, children[].
     *
     * @return list<array<string, mixed>>
     */
    public static function tree(?string $root = null, ?\Illuminate\Support\Collection $all = null): array
    {
        $all ??= self::all();
        $byParent = $all->groupBy(fn ($g) => $g->parent_id ?? '');
        $build = function (string $parent) use (&$build, $byParent): array {
            return ($byParent[$parent] ?? collect())->map(fn ($g) => [
                'id' => $g->id, 'name' => $g->name, 'is_team' => (bool) $g->is_team, 'is_active' => (bool) $g->is_active,
                'members' => $g->members, 'children' => $build($g->id),
            ])->values()->all();
        };

        return $build($root ?? '');
    }

    /** Aktive Kleingruppen für die Gruppenauswahl. @return list<array{id: string, name: string, members: int}> */
    public static function smallGroups(): array
    {
        $counts = DB::table('people_small_group_members as m')->join('people_persons as p', 'p.id', '=', 'm.person_id')->whereNull('p.deleted_at')->groupBy('m.small_group_id')->pluck(DB::raw('count(*)'), 'm.small_group_id');

        return DB::table('people_small_groups')->where('is_active', true)->orderBy('name')->get(['id', 'name'])->map(fn ($g) => ['id' => $g->id, 'name' => $g->name, 'members' => (int) ($counts[$g->id] ?? 0)])->all();
    }

    /** Pfad von oben bis zur Gruppe: [[id, name], …] (ohne die Gruppe selbst bei $self = false). @return list<array{0: string, 1: string}> */
    public static function path(string $id, ?\Illuminate\Support\Collection $all = null, bool $self = true): array
    {
        $all ??= self::all();
        $out = [];
        $cur = $all[$id] ?? null;
        $guard = 0;
        while ($cur && $guard++ < 50) {
            array_unshift($out, [$cur->id, $cur->name]);
            $cur = $cur->parent_id ? ($all[$cur->parent_id] ?? null) : null;
        }

        return $self ? $out : array_slice($out, 0, -1);
    }

    /** Gruppe samt aller Untergruppen. @return list<string> */
    public static function withDescendants(string $id): array
    {
        return [$id, ...\App\Http\Controllers\People\GroupController::descendants($id)];
    }

    /** Anzahl verschiedener Personen in einer Gruppe samt Untergruppen. */
    public static function memberCount(string $id): int
    {
        return (int) DB::table('people_group_members as m')->join('people_persons as p', 'p.id', '=', 'm.person_id')->whereNull('p.deleted_at')
            ->whereIn('m.group_id', self::withDescendants($id))->distinct()->count('m.person_id');
    }
}
