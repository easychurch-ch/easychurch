<?php

namespace App\Http\Controllers\Rota;

use App\Http\Controllers\Controller;
use App\Modules\Rota\RotaLists;
use App\Support\Audit;
use App\Support\Lists\ListQuery;
use App\Support\Lists\ListState;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Dienste verwalten (rota.write): ein Dienst ist eine Art der Mitarbeit an einem Anlass (Predigt, Kiosk, Technik …).
 * Ihm werden ein oder mehrere Teams (Gruppen mit «Team») zugeteilt, einzelne Personen direkt ergänzt oder aus den Teams ausgeschlossen.
 * Dazu die Termingruppen, in denen der Dienst standardmässig gebraucht wird.
 */
class DutyController extends Controller
{
    private function query(Request $request): ListQuery
    {
        $def = RotaLists::duties();

        return new ListQuery($def, ListState::fromRequest($request, $def), $request->user());
    }

    public function index(Request $request): View
    {
        Gate::authorize('rota.write');
        $list = $this->query($request);

        return view('rota.duties.index', ['list' => $list, 'result' => $list->page()]);
    }

    public function export(Request $request): StreamedResponse
    {
        Gate::authorize('rota.write');

        return $this->query($request)->export((string) $request->query('format', 'xlsx'), 'dienste');
    }

    public function create(): View
    {
        Gate::authorize('rota.write');

        return $this->form(null);
    }

    public function edit(string $id): View
    {
        Gate::authorize('rota.write');

        return $this->form(DB::table('rota_duties')->where('id', $id)->first() ?? abort(404));
    }

    private function form(?object $duty): View
    {
        $teams = DB::table('people_groups as g')->leftJoin('people_groups as pg', 'pg.id', '=', 'g.parent_id')->where('g.is_team', true)->where('g.is_active', true)
            ->orderBy('g.name')->get(['g.id', 'g.name', 'pg.name as parent', DB::raw('(select count(*) from people_group_members m where m.group_id = g.id) as members')]);
        $people = fn (string $mode) => $duty ? DB::table('rota_duty_people as dp')->join('people_persons as p', 'p.id', '=', 'dp.person_id')
            ->where(['dp.duty_id' => $duty->id, 'dp.mode' => $mode])->orderBy('p.last_name')->get(['p.id', 'p.first_name', 'p.last_name']) : collect();

        return view('rota.duties.form', [
            'duty' => $duty, 'teams' => $teams,
            'chosenTeams' => $duty ? DB::table('rota_duty_groups')->where('duty_id', $duty->id)->pluck('group_id')->all() : [],
            'eventGroups' => DB::table('events_groups')->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'color', 'has_rota']),
            'chosenEventGroups' => $duty ? DB::table('rota_duty_event_groups')->where('duty_id', $duty->id)->pluck('event_group_id')->all() : [],
            'included' => $people('include'), 'excluded' => $people('exclude'),
            'candidates' => $duty ? count(\App\Modules\Rota\RotaRepo::candidates($duty->id)) : 0,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('rota.write');
        $d = $this->validated($request);
        $id = (string) Str::uuid7();
        DB::table('rota_duties')->insert(['id' => $id, 'name' => $d['name'], 'description' => $d['description'], 'people_needed' => $d['people_needed'] ?? 1, 'allow_consensus' => $d['allow_consensus'], 'consensus_description' => $d['consensus_description'], 'sort_order' => (int) DB::table('rota_duties')->max('sort_order') + 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->sync($id, $request);
        Audit::log('rota_duty', $id, 'created', ['name' => ['from' => null, 'to' => $d['name']]]);

        return redirect()->route('rota.duties.edit', $id)->with('status', "Dienst «{$d['name']}» angelegt. Du kannst jetzt einzelne Personen ergänzen oder ausschliessen.");
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('rota.write');
        $old = DB::table('rota_duties')->where('id', $id)->first() ?? abort(404);
        $d = $this->validated($request);
        DB::table('rota_duties')->where('id', $id)->update($d + ['updated_at' => now()]);
        $this->sync($id, $request);
        Audit::log('rota_duty', $id, 'updated', ['name' => ['from' => $old->name, 'to' => $d['name']]]);

        return back()->with('status', 'Dienst gespeichert.');
    }

    public function destroy(string $id): RedirectResponse
    {
        Gate::authorize('rota.write');
        $d = DB::table('rota_duties')->where('id', $id)->first() ?? abort(404);
        $slots = DB::table('rota_slots')->where('duty_id', $id)->count();
        abort_if($slots > 0, 422, "Der Dienst hat noch {$slots} Einteilungen. Zuerst die Einteilungen entfernen.");
        DB::table('rota_duties')->where('id', $id)->delete();
        Audit::log('rota_duty', $id, 'deleted', ['name' => ['from' => $d->name, 'to' => null]]);

        return redirect()->route('rota.duties')->with('status', "Dienst «{$d->name}» gelöscht.");
    }

    public function addPerson(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('rota.write');
        abort_unless(DB::table('rota_duties')->where('id', $id)->exists(), 404);
        $d = $request->validate(['person_id' => ['required', 'exists:people_persons,id'], 'mode' => ['required', 'in:include,exclude']], ['person_id.required' => 'Bitte eine Person aus der Suche wählen.']);
        DB::table('rota_duty_people')->updateOrInsert(['duty_id' => $id, 'person_id' => $d['person_id']], ['mode' => $d['mode']]);
        Audit::log('rota_duty', $id, 'person_'.$d['mode'], ['person' => ['from' => null, 'to' => $d['person_id']]]);

        return back()->with('status', $d['mode'] === 'include' ? 'Person direkt dem Dienst zugeteilt.' : 'Person vom Dienst ausgeschlossen.');
    }

    public function removePerson(string $id, string $person): RedirectResponse
    {
        Gate::authorize('rota.write');
        DB::table('rota_duty_people')->where(['duty_id' => $id, 'person_id' => $person])->delete();

        return back()->with('status', 'Eintrag entfernt.');
    }

    private function validated(Request $request): array
    {
        $d = $request->validate(['name' => ['required', 'string', 'max:120'], 'description' => ['nullable', 'string', 'max:1000'], 'consensus_description' => ['nullable', 'string', 'max:1000'], 'sort_order' => ['nullable', 'integer', 'between:0,9999'], 'people_needed' => ['nullable', 'integer', 'between:0,20']], ['name.required' => 'Bitte einen Namen für den Dienst eingeben.']);

        return ['name' => trim($d['name']), 'description' => $d['description'] ?? null, 'allow_consensus' => $request->boolean('allow_consensus'), 'consensus_description' => $d['consensus_description'] ?? null] + (isset($d['sort_order']) ? ['sort_order' => (int) $d['sort_order']] : []) + (isset($d['people_needed']) ? ['people_needed' => (int) $d['people_needed']] : []);
    }

    /** Teams und Standard-Termingruppen des Dienstes setzen. */
    private function sync(string $id, Request $request): void
    {
        $groups = array_values(array_intersect((array) $request->input('groups', []), DB::table('people_groups')->where('is_team', true)->pluck('id')->all()));
        $events = array_values(array_intersect((array) $request->input('event_groups', []), DB::table('events_groups')->pluck('id')->all()));
        DB::table('rota_duty_groups')->where('duty_id', $id)->delete();
        DB::table('rota_duty_event_groups')->where('duty_id', $id)->delete();
        foreach ($groups as $g) {
            DB::table('rota_duty_groups')->insert(['duty_id' => $id, 'group_id' => $g]);
        }
        foreach ($events as $e) {
            DB::table('rota_duty_event_groups')->insert(['duty_id' => $id, 'event_group_id' => $e]);
        }
    }
}
