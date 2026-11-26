<?php

namespace App\Http\Controllers\People;

use App\Http\Controllers\Controller;
use App\Modules\People\PeopleLists;
use App\Modules\People\GroupTree;
use App\Support\Audit;
use App\Support\Lists\ListQuery;
use App\Support\Lists\ListState;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Gruppen wie in kOOL: Hierarchie, Mitglieder mit Rolle (Mitglied/Leiter). Ist «Team» gesetzt, kann die Gruppe einem Dienst im Dienstplan zugeteilt werden.
 * Ansehen: people.read, Ändern: people.groups.
 */
class GroupController extends Controller
{
    private function query(Request $request, string $kind): ListQuery
    {
        $def = PeopleLists::groups($kind);

        return new ListQuery($def, ListState::fromRequest($request, $def), $request->user());
    }

    /** Alle Gruppen als Baum mit Drill-down (?parent=ID: eine Ebene tiefer, Dreieck klappt Untergruppen auf). */
    public function index(Request $request): View
    {
        $all = GroupTree::all();
        $parent = $request->query('parent');
        $current = is_string($parent) && isset($all[$parent]) ? $all[$parent] : null;

        return view('people.groups.tree', [
            'tree' => GroupTree::tree($current?->id, $all), 'current' => $current,
            'path' => $current ? GroupTree::path($current->id, $all) : [], 'total' => $all->count(),
            'memberTotal' => $current ? GroupTree::memberCount($current->id) : null,
        ]);
    }

    /** Teams als Liste (Kleingruppen sind ein eigener Gruppentyp: SmallGroupController). */
    public function kind(Request $request, string $kind): View
    {
        abort_unless($kind === 'teams', 404);
        $list = $this->query($request, $kind);

        return view('people.groups.index', ['list' => $list, 'result' => $list->page(), 'kind' => $kind]);
    }

    public function export(Request $request, string $kind = 'all'): StreamedResponse
    {
        return $this->query($request, $kind)->export((string) $request->query('format', 'xlsx'), 'gruppen'.($kind === 'all' ? '' : '-'.$kind));
    }

    /** Alle Nachfahren einer Gruppe (für den Schutz vor Zyklen und für Dienste). @return list<string> */
    public static function descendants(string $id): array
    {
        $all = DB::table('people_groups')->pluck('parent_id', 'id')->all();
        $out = [];
        $stack = [$id];
        while ($stack) {
            $cur = array_pop($stack);
            foreach ($all as $child => $parent) {
                if ($parent === $cur && ! in_array($child, $out, true)) {
                    $out[] = $child;
                    $stack[] = $child;
                }
            }
        }

        return $out;
    }

    private function form(?object $group): View
    {
        $blocked = $group ? [$group->id, ...self::descendants($group->id)] : [];
        $members = $group ? DB::table('people_group_members as m')->join('people_persons as p', 'p.id', '=', 'm.person_id')->where('m.group_id', $group->id)->whereNull('p.deleted_at')
            ->orderByRaw("case m.role when 'leader' then 0 when 'deputy' then 1 else 2 end")->orderBy('p.last_name')->orderBy('p.first_name')->get(['p.id', 'p.first_name', 'p.last_name', 'm.role']) : collect();
        $children = $group ? DB::table('people_groups')->where('parent_id', $group->id)->orderBy('name')->get(['id', 'name']) : collect();
        $duties = $group ? DB::table('rota_duty_groups as dg')->join('rota_duties as d', 'd.id', '=', 'dg.duty_id')->where('dg.group_id', $group->id)->orderBy('d.name')->get(['d.id', 'd.name']) : collect();

        return view('people.groups.form', [
            'group' => $group, 'members' => $members, 'children' => $children, 'duties' => $duties,
            'parents' => DB::table('people_groups')->whereNotIn('id', $blocked ?: [''])->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function create(): View
    {
        Gate::authorize('people.groups');

        return $this->form(null);
    }

    public function show(string $id): View
    {
        return $this->form(DB::table('people_groups')->where('id', $id)->first() ?? abort(404));
    }

    private function data(Request $request, ?string $id): array
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'description' => ['nullable', 'string', 'max:2000'], 'parent_id' => ['nullable', 'exists:people_groups,id'],
        ], ['name.required' => 'Bitte einen Namen eingeben.']);
        if ($id && ! empty($d['parent_id']) && ($d['parent_id'] === $id || in_array($d['parent_id'], self::descendants($id), true))) {
            abort(422, 'Eine Gruppe kann nicht in sich selbst oder in ihre Untergruppe verschoben werden.');
        }

        $out = ['name' => trim($d['name']), 'description' => $d['description'] ?? null, 'parent_id' => $d['parent_id'] ?? null,
            'is_team' => $request->boolean('is_team'), 'is_active' => $request->boolean('is_active', true)];
        // Als Rolle markieren und Basisrolle wählen: Rechte vergeben darf nur ein Administrator; für alle anderen bleibt der Wert unverändert
        if ($request->user()->tier === 'admin') {
            $lv = $request->validate(['grants_level' => ['nullable', 'in:'.implode(',', \App\Support\LevelMatrix::baseRoles())]])['grants_level'] ?? null;
            $out['is_role'] = $request->boolean('is_role');
            $out['grants_level'] = $out['is_role'] ? ($lv ?: null) : null;
        }

        return $out;
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('people.groups');
        $v = $this->data($request, null);
        $id = (string) Str::uuid7();
        DB::table('people_groups')->insert(['id' => $id] + $v + ['sort_order' => 0, 'created_at' => now(), 'updated_at' => now()]);
        if (! empty($v['is_role'])) {
            Audit::log('people_group', $id, 'updated', ['is_role' => ['from' => false, 'to' => true], 'grants_level' => ['from' => null, 'to' => $v['grants_level']]]);
        }
        Audit::log('people_group', $id, 'created', ['name' => ['from' => null, 'to' => $v['name']]]);

        return redirect()->route('people.groups.show', $id)->with('status', "Gruppe «{$v['name']}» angelegt. Jetzt Mitglieder hinzufügen.");
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('people.groups');
        $old = DB::table('people_groups')->where('id', $id)->first() ?? abort(404);
        $v = $this->data($request, $id);
        DB::table('people_groups')->where('id', $id)->update($v + ['updated_at' => now()]);
        $diff = [];
        foreach ($v as $k => $new) {
            if ((string) $old->{$k} !== (string) $new) {
                $diff[$k] = ['from' => $old->{$k}, 'to' => $new];
            }
        }
        if ($diff) {
            Audit::log('people_group', $id, 'updated', $diff);
        }
        if (isset($diff['name']) || isset($diff['parent_id'])) {
            \App\Support\LevelRules::syncAll();   // Regeln sprechen Gruppen über Namen und Baum an
        } elseif (isset($diff['grants_level']) || isset($diff['is_active']) || isset($diff['is_role'])) {
            \App\Support\AccessLevel::reapplyGroup($id);   // Mitglieder erhalten bzw. verlieren die Rolle sofort
        }

        return back()->with('status', 'Gruppe gespeichert.');
    }

    public function destroy(string $id): RedirectResponse
    {
        Gate::authorize('people.groups');
        $g = DB::table('people_groups')->where('id', $id)->first() ?? abort(404);
        abort_if(DB::table('rota_duty_groups')->where('group_id', $id)->exists(), 422, 'Die Gruppe ist noch einem Dienst zugeteilt.');
        $members = DB::table('people_group_members')->where('group_id', $id)->pluck('person_id')->all();
        DB::table('people_groups')->where('id', $id)->delete();
        \App\Support\LevelRules::syncAll();   // Mitglieder und der Baum darunter ändern sich
        Audit::log('people_group', $id, 'deleted', ['name' => ['from' => $g->name, 'to' => null]]);

        return redirect()->route('people.groups')->with('status', "Gruppe «{$g->name}» gelöscht (Untergruppen sind jetzt oberste Gruppen).");
    }

    public function addMember(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('people.groups');
        $g = DB::table('people_groups')->where('id', $id)->first() ?? abort(404);
        $d = $request->validate(['person_id' => ['required', 'exists:people_persons,id'], 'role' => ['nullable', 'in:member,leader,deputy']], ['person_id.required' => 'Bitte eine Person aus der Suche wählen.']);
        DB::table('people_group_members')->updateOrInsert(['group_id' => $id, 'person_id' => $d['person_id']], ['role' => $d['role'] ?? 'member', 'updated_at' => now(), 'created_at' => now()]);
        Audit::log('people_group', $id, 'member_added', ['person' => ['from' => null, 'to' => $d['person_id']]]);
        \App\Support\LevelRules::sync($d['person_id']);   // Regeln und Rollen-Gruppen: Stufe nachrechnen

        return back()->with('status', "Person zur Gruppe «{$g->name}» hinzugefügt.");
    }

    public function setRole(Request $request, string $id, string $person): RedirectResponse
    {
        Gate::authorize('people.groups');
        $role = $request->validate(['role' => ['required', 'in:member,leader,deputy']])['role'];
        DB::table('people_group_members')->where(['group_id' => $id, 'person_id' => $person])->update(['role' => $role, 'updated_at' => now()]);
        \App\Support\LevelRules::sync($person);   // Leiter/Stellvertreter wirken auf die Regel «Leiter»

        return back();
    }

    public function removeMember(string $id, string $person): RedirectResponse
    {
        Gate::authorize('people.groups');
        DB::table('people_group_members')->where(['group_id' => $id, 'person_id' => $person])->delete();
        Audit::log('people_group', $id, 'member_removed', ['person' => ['from' => $person, 'to' => null]]);
        \App\Support\LevelRules::sync($person);   // fällt eine Rolle weg, gilt die nächsttiefere zutreffende

        return back()->with('status', 'Person aus der Gruppe entfernt.');
    }

    /** Personensuche für die Auswahlfelder (Name tippen → Treffer). */
    public function lookup(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }
        $like = '%'.ListQuery::likeEscape($q).'%';
        $rows = DB::table('people_persons as p')->leftJoin('people_households as h', 'h.id', '=', 'p.household_id')
            ->whereNull('p.deleted_at')->where('p.status', '<>', 'anonymized')
            ->where(fn ($w) => $w->whereRaw("concat(p.first_name, ' ', p.last_name) like ?", [$like])->orWhereRaw("concat(p.last_name, ' ', p.first_name) like ?", [$like]))
            ->orderBy('p.last_name')->orderBy('p.first_name')->limit(12)->get(['p.id', 'p.first_name', 'p.last_name', 'h.name as hh']);

        return response()->json($rows->map(fn ($r) => ['id' => $r->id, 'name' => trim("{$r->first_name} {$r->last_name}"), 'hint' => $r->hh])->all());
    }
}
