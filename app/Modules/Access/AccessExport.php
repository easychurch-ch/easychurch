<?php

namespace App\Modules\Access;

use App\Modules\Keys\KeyName;
use App\Modules\Keys\Keys;
use App\Modules\Keys\KeysLists;
use Illuminate\Support\Facades\DB;

/** Schliessgruppen, Berechtigte und ihre Schlüssel für Plugins zum Schliesssystem (Plugin-API, Scope access:read). Format: docs/plugins.md. */
class AccessExport
{
    /**
     * @return array{groups: list<array<string, mixed>>, people: list<array<string, mixed>>}
     */
    public static function data(): array
    {
        $grants = DB::table('access_group_grants')->get(['access_group_id', 'group_id'])->groupBy('access_group_id');
        $people = [];
        $groups = [];
        foreach (DB::table('access_groups')->orderBy('name')->get() as $g) {
            $members = [];
            foreach (AccessGroups::people($g->id) as $p) {
                $members[] = ['person_id' => $p->id, 'via' => $p->groups];
                $people[$p->id] ??= self::person($p->id, $p->first_name, $p->last_name, true);
            }
            $own = $grants[$g->id] ?? collect();
            $waiting = $own->whereNull('group_id')->count();
            $groups[] = ['id' => $g->id, 'name' => $g->name, 'description' => $g->description, 'grants' => $own->count() - $waiting, 'waiting' => $waiting, 'members' => $members];
        }

        Keys::refreshNames();
        $keys = DB::table('keys_assignments as a')->join('keys_keys as k', 'k.id', '=', 'a.key_id')->leftJoin('people_persons as p', 'p.id', '=', 'a.person_id')->whereNull('a.returned_on')
            ->orderBy('k.name')
            ->get(['a.person_id', 'a.person_name', 'a.issued_on', 'a.key_name', 'k.id', 'k.name', 'k.description', 'p.id as pid', 'p.first_name', 'p.last_name', DB::raw(KeysLists::GONE.' as gone'), DB::raw('(a.id = '.KeysLists::PRIMARY.') as is_first')]);
        foreach ($keys as $k) {
            $people[$k->person_id] ??= $k->pid ? self::person($k->person_id, $k->first_name, $k->last_name, ! $k->gone) : self::person($k->person_id, null, null, false, $k->person_name);
            $people[$k->person_id]['keys'][] = ['id' => $k->id, 'name' => $k->name, 'key_name' => $k->key_name, 'primary' => (bool) $k->is_first, 'description' => $k->description, 'issued_on' => $k->issued_on];
        }

        return ['groups' => $groups, 'people' => array_values($people)];
    }

    /** @return array<string, mixed> */
    private static function person(string $id, ?string $first, ?string $last, bool $active, ?string $name = null): array
    {
        return ['id' => $id, 'first_name' => $first, 'last_name' => $last, 'name' => $name ?? trim("{$first} {$last}"), 'key_name' => KeyName::for($first, $last), 'active' => $active, 'keys' => []];
    }
}
