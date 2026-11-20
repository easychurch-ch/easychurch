<?php

namespace App\Http\Controllers\Rota;

use App\Http\Controllers\Controller;
use App\Modules\Events\EventsRepo;
use App\Modules\Rota\RotaRepo;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Dienstplan (wie Rota im Prototyp): öffentlich (Namen gekürzt), Einteilen (rota.write), Meine Dienste. */
class RotaController extends Controller
{
    public function index(Request $request): View
    {
        $view = (string) $request->query('view', 'public');
        if ($view === 'edit' && ! Gate::allows('rota.write')) {
            $view = 'public';
        }
        if ($view === 'mine' && ! auth()->check()) {
            $view = 'public';
        }
        if (! in_array($view, ['public', 'edit', 'mine'], true)) {
            $view = 'public';
        }
        $month = month_from_query($request->query('m'));
        [$teams, $events] = RotaRepo::month($month);
        $vars = ['view' => $view, 'month' => $month, 'teams' => $teams, 'events' => $events, 'fullNames' => auth()->check() && Gate::allows('rota.names') || Gate::allows('rota.write')];

        if ($view === 'edit') {
            $vars['groups'] = EventsRepo::groups();
            $vars['people'] = DB::table('people_persons')->whereNull('deleted_at')->selectRaw("trim(concat_ws(' ', first_name, last_name)) as n")
                ->union(DB::table('rota_slots')->whereNotNull('assignee_name')->select('assignee_name as n'))->orderBy('n')->limit(2000)->pluck('n')->filter()->unique()->values();
            $vars['absences'] = DB::table('finder_absences')->where('ends_on', '>=', $month->format('Y-m-01'))->where('starts_on', '<', $month->copy()->addMonth()->format('Y-m-d'))
                ->get(['person_name', 'starts_on', 'ends_on', 'reason'])->map(fn ($a) => (array) $a)->all();
        }
        if ($view === 'mine') {
            $me = RotaRepo::myNames();
            $vars['myNames'] = $me;
            $vars['mine'] = $me ? DB::table('rota_slots as s')->join('events_events as e', 'e.id', '=', 's.event_id')->join('rota_teams as t', 't.id', '=', 's.team_id')
                ->leftJoin('people_persons as p', 'p.id', '=', 's.person_id')->where('e.starts_at', '>=', today())
                ->where(fn ($w) => $w->whereIn('s.assignee_name', $me)->orWhereIn(DB::raw("trim(concat_ws(' ', p.first_name, p.last_name))"), $me))
                ->orderBy('e.starts_at')->limit(100)->get(['e.starts_at', 'e.title', 't.name as team']) : collect();
        }

        return view('rota.index', $vars);
    }

    public function assign(Request $request): RedirectResponse
    {
        Gate::authorize('rota.write');
        $d = $request->validate(['event_id' => ['required', 'exists:events_events,id'], 'team_id' => ['required', 'exists:rota_teams,id'], 'name' => ['required', 'string', 'max:190']],
            ['name.required' => 'Bitte einen Namen eingeben.']);
        $name = trim($d['name']);
        $pid = DB::table('people_persons')->whereNull('deleted_at')->whereRaw("trim(concat_ws(' ', first_name, last_name)) = ?", [$name])->value('id');
        $dup = DB::table('rota_slots')->where(['event_id' => $d['event_id'], 'team_id' => $d['team_id']])->where(fn ($w) => $w->where('assignee_name', $name)->when($pid, fn ($q) => $q->orWhere('person_id', $pid)))->exists();
        if (! $dup) {
            $id = (string) Str::uuid7();
            DB::table('rota_slots')->insert(['id' => $id, 'event_id' => $d['event_id'], 'team_id' => $d['team_id'], 'person_id' => $pid, 'assignee_name' => $name, 'created_at' => now(), 'updated_at' => now()]);
            Audit::log('rota_slot', $id, 'created', ['name' => ['from' => null, 'to' => $name]]);
        }

        return $this->back($request);
    }

    public function unassign(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('rota.write');
        $s = DB::table('rota_slots')->where('id', $id)->first() ?? abort(404);
        DB::table('rota_slots')->where('id', $id)->delete();
        Audit::log('rota_slot', $id, 'deleted', ['name' => ['from' => $s->assignee_name, 'to' => null]]);

        return $this->back($request);
    }

    public function addTeam(Request $request): RedirectResponse
    {
        Gate::authorize('rota.write');
        $n = trim($request->validate(['team_name' => ['required', 'string', 'max:120']], ['team_name.required' => 'Bitte einen Namen für den Dienst eingeben.'])['team_name']);
        $id = (string) Str::uuid7();
        DB::table('rota_teams')->insert(['id' => $id, 'name' => $n, 'sort_order' => (int) DB::table('rota_teams')->max('sort_order') + 1, 'created_at' => now(), 'updated_at' => now()]);
        Audit::log('rota_team', $id, 'created', ['name' => ['from' => null, 'to' => $n]]);

        return $this->back($request)->with('status', "Dienst «{$n}» hinzugefügt.");
    }

    public function deleteTeam(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('rota.write');
        $t = DB::table('rota_teams')->where('id', $id)->first() ?? abort(404);
        DB::table('rota_teams')->where('id', $id)->delete();
        Audit::log('rota_team', $id, 'deleted', ['name' => ['from' => $t->name, 'to' => null]]);

        return $this->back($request)->with('status', 'Dienst entfernt.');
    }

    /** Termingruppen, deren Termine im Dienstplan erscheinen. */
    public function saveGroups(Request $request): RedirectResponse
    {
        Gate::authorize('rota.write');
        $ids = array_values(array_intersect((array) $request->input('groups', []), DB::table('events_groups')->pluck('id')->all()));
        DB::table('events_groups')->update(['has_rota' => false]);
        if ($ids) {
            DB::table('events_groups')->whereIn('id', $ids)->update(['has_rota' => true]);
        }
        Audit::log('events_group', null, 'updated', ['has_rota' => ['from' => null, 'to' => count($ids).' Gruppen']]);

        return $this->back($request)->with('status', 'Termingruppen für den Dienstplan gespeichert.');
    }

    private function back(Request $request): RedirectResponse
    {
        $m = preg_replace('/[^0-9-]/', '', (string) $request->input('m'));

        return redirect()->route('rota.index', array_filter(['view' => 'edit', 'm' => $m]));
    }
}
