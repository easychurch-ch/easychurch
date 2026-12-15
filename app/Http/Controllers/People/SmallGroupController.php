<?php

namespace App\Http\Controllers\People;

use App\Http\Controllers\Controller;
use App\Modules\People\PeopleLists;
use App\Support\Audit;
use App\Support\GroupAccess;
use App\Support\MemberRequests;
use App\Support\Lists\ListQuery;
use App\Support\Lists\ListState;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Kleingruppen: eigener Gruppentyp wie in kOOL (ko_kleingruppen) – nicht verschachtelt, unabhängig vom Gruppenbaum,
 * mit Treffen (Wochentag, Zeit, Rhythmus), Ort, Region, Alter u. a. und Mitgliedern mit Rolle.
 * Ansehen: people.read, Ändern: people.groups.
 */
class SmallGroupController extends Controller
{
    private function query(Request $request): ListQuery
    {
        $def = PeopleLists::smallGroups();

        return new ListQuery($def, ListState::fromRequest($request, $def), $request->user());
    }

    public function index(Request $request): View
    {
        $list = $this->query($request);

        return view('people.small.index', ['list' => $list, 'result' => $list->page()]);
    }

    public function export(Request $request): StreamedResponse
    {
        return $this->query($request)->export((string) $request->query('format', 'xlsx'), 'kleingruppen');
    }

    private function form(?object $group): View
    {
        $members = $group ? DB::table('people_small_group_members as m')->join('people_persons as p', 'p.id', '=', 'm.person_id')->where('m.small_group_id', $group->id)->whereNull('p.deleted_at')
            ->orderByRaw("case m.role when 'leader' then 0 when 'deputy' then 1 else 2 end")->orderBy('p.last_name')->orderBy('p.first_name')->get(['p.id', 'p.first_name', 'p.last_name', 'm.role']) : collect();

        $types = DB::table('people_small_groups')->whereNotNull('type')->distinct()->orderBy('type')->pluck('type');

        $manage = $group ? GroupAccess::managesSmall(auth()->user(), $group->id) : true;
        $pending = $group ? DB::table('people_member_requests as r')->join('people_persons as p', 'p.id', '=', 'r.person_id')->where(['r.kind' => 'small', 'r.target_id' => $group->id, 'r.status' => 'pending'])->orderBy('r.created_at')->get(['p.first_name', 'p.last_name']) : collect();

        return view('people.small.form', ['group' => $group, 'members' => $members, 'types' => $types, 'manage' => $manage, 'pending' => $pending]);
    }

    public function create(): View
    {
        Gate::authorize('people.groups');

        return $this->form(null);
    }

    public function show(string $id): View
    {
        abort_unless(Gate::allows('people.read') || GroupAccess::leadsSmall(auth()->user(), $id), 403);
        return $this->form(DB::table('people_small_groups')->where('id', $id)->first() ?? abort(404));
    }

    private function data(Request $request): array
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'type' => ['nullable', 'string', 'max:100'],
            'weekday' => ['nullable', Rule::in(PeopleLists::WEEKDAYS)], 'meeting_time' => ['nullable', 'string', 'max:50'], 'rhythm' => ['nullable', Rule::in(PeopleLists::RHYTHMS)],
            'location' => ['nullable', 'string', 'max:255'], 'region' => ['nullable', 'string', 'max:100'], 'age_range' => ['nullable', 'string', 'max:20'],
            'gender' => ['nullable', Rule::in(PeopleLists::SMALL_GENDERS)], 'free_places' => ['nullable', 'integer', 'min:0', 'max:999'],
            'url' => ['nullable', 'url:http,https', 'max:255'], 'description' => ['nullable', 'string', 'max:2000'],
        ], ['name.required' => 'Bitte einen Namen eingeben.', 'url.url' => 'Bitte eine gültige Adresse mit http:// oder https:// angeben.']);

        $v = [];
        foreach (['name', 'type', 'weekday', 'meeting_time', 'rhythm', 'location', 'region', 'age_range', 'gender', 'url', 'description'] as $k) {
            $v[$k] = isset($d[$k]) && trim((string) $d[$k]) !== '' ? trim((string) $d[$k]) : null;
        }
        $v['free_places'] = isset($d['free_places']) && $d['free_places'] !== '' ? (int) $d['free_places'] : null;
        $v['is_active'] = $request->boolean('is_active', true);

        return $v;
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('people.groups');
        $v = $this->data($request);
        $id = (string) Str::uuid7();
        DB::table('people_small_groups')->insert(['id' => $id, 'sort_order' => 0, 'created_at' => now(), 'updated_at' => now()] + $v);
        Audit::log('people_small_group', $id, 'created', ['name' => ['from' => null, 'to' => $v['name']]]);

        return redirect()->route('people.small.show', $id)->with('status', "Kleingruppe «{$v['name']}» angelegt. Jetzt Mitglieder hinzufügen.");
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        abort_unless(GroupAccess::managesSmall($request->user(), $id), 403);   // Leitung darf genau ihre Kleingruppen bearbeiten
        $old = DB::table('people_small_groups')->where('id', $id)->first() ?? abort(404);
        $v = $this->data($request);
        DB::table('people_small_groups')->where('id', $id)->update($v + ['updated_at' => now()]);
        $diff = [];
        foreach ($v as $k => $new) {
            if ((string) $old->{$k} !== (string) $new) {
                $diff[$k] = ['from' => $old->{$k}, 'to' => $new];
            }
        }
        if ($diff) {
            Audit::log('people_small_group', $id, 'updated', $diff);
        }

        return back()->with('status', 'Kleingruppe gespeichert.');
    }

    public function destroy(string $id): RedirectResponse
    {
        Gate::authorize('people.groups');
        $g = DB::table('people_small_groups')->where('id', $id)->first() ?? abort(404);
        DB::table('people_small_groups')->where('id', $id)->delete();
        Audit::log('people_small_group', $id, 'deleted', ['name' => ['from' => $g->name, 'to' => null]]);

        return redirect()->route('people.groups.small')->with('status', "Kleingruppe «{$g->name}» gelöscht.");
    }

    public function emails(Request $request, string $id): \Illuminate\Http\JsonResponse
    {
        DB::table('people_small_groups')->where('id', $id)->exists() || abort(404);

        return \App\Support\GroupEmails::response('people_small_group_members', 'small_group_id', $id, GroupAccess::managesSmall($request->user(), $id));
    }

    public function addMember(Request $request, string $id): RedirectResponse
    {
        abort_unless(GroupAccess::managesSmall($request->user(), $id), 403);
        $g = DB::table('people_small_groups')->where('id', $id)->first() ?? abort(404);
        $d = $request->validate(['person_id' => ['required', 'exists:people_persons,id'], 'role' => ['nullable', 'in:member,leader,deputy']], ['person_id.required' => 'Bitte eine Person aus der Suche wählen.']);
        if (! Gate::allows('people.groups')) {
            return back()->with('status', MemberRequests::propose('small', $id, $d['person_id'], $request->user()));
        }
        DB::table('people_small_group_members')->updateOrInsert(['small_group_id' => $id, 'person_id' => $d['person_id']], ['role' => $d['role'] ?? 'member', 'updated_at' => now(), 'created_at' => now()]);
        Audit::log('people_small_group', $id, 'member_added', ['person' => ['from' => null, 'to' => $d['person_id']]]);
        \App\Support\LevelRules::sync($d['person_id']);   // Kleingruppen-Leiter sind Mitarbeiter

        return back()->with('status', "Person zur Kleingruppe «{$g->name}» hinzugefügt.");
    }

    public function setRole(Request $request, string $id, string $person): RedirectResponse
    {
        abort_unless(GroupAccess::managesSmall($request->user(), $id), 403);
        $role = $request->validate(['role' => ['required', 'in:member,leader,deputy']])['role'];
        if (! Gate::allows('people.groups')) {
            abort_unless($role !== 'leader' && DB::table('people_small_group_members')->where(['small_group_id' => $id, 'person_id' => $person])->value('role') !== 'leader', 403);
        }
        DB::table('people_small_group_members')->where(['small_group_id' => $id, 'person_id' => $person])->update(['role' => $role, 'updated_at' => now()]);
        \App\Support\LevelRules::sync($person);

        return back();
    }

    public function removeMember(string $id, string $person): RedirectResponse
    {
        abort_unless(GroupAccess::managesSmall(auth()->user(), $id), 403);
        abort_if(! Gate::allows('people.groups') && DB::table('people_small_group_members')->where(['small_group_id' => $id, 'person_id' => $person])->value('role') === 'leader', 403);
        DB::table('people_small_group_members')->where(['small_group_id' => $id, 'person_id' => $person])->delete();
        Audit::log('people_small_group', $id, 'member_removed', ['person' => ['from' => $person, 'to' => null]]);
        \App\Support\LevelRules::sync($person);

        return back()->with('status', 'Person aus der Kleingruppe entfernt.');
    }
}
