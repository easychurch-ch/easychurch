<?php

namespace App\Http\Controllers\Rota;

use App\Http\Controllers\Controller;
use App\Modules\Events\EventsRepo;
use App\Modules\Rota\RotaPlanner;
use App\Modules\Rota\RotaRepo;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Dienstplan: öffentlich (kommende Anlässe als Karten, volle Namen), Einteilen (rota.write: Planungsansicht mit Drag & Drop), Meine Dienste.
 * Dienste verwalten: DutyController. Dienste pro Termin: Termingruppe (Standard), Terminformular und «Dienste» in der Planungsansicht.
 */
class RotaController extends Controller
{
    public function index(Request $request): View
    {
        $view = (string) $request->query('view', 'public');
        if (in_array($view, ['edit', 'overview'], true) && ! Gate::allows('rota.write')) {
            $view = 'public';
        }
        if ($view === 'mine' && ! auth()->check()) {
            $view = 'public';
        }
        if (! in_array($view, ['public', 'edit', 'mine', 'overview'], true)) {
            $view = 'public';
        }
        if ($view === 'public') {
            $events = RotaRepo::upcoming();

            return view('rota.index', ['view' => $view, 'duties' => RotaRepo::duties(), 'events' => $events, 'nextId' => RotaRepo::nextId($events)]);
        }
        $month = month_from_query($request->query('m'));
        [$duties, $events] = RotaRepo::month($month, in_array($view, ['edit', 'overview'], true));
        $vars = ['view' => $view, 'month' => $month, 'duties' => $duties, 'events' => $events];

        if ($view === 'edit') {
            $vars += $this->planVars($duties, $events, $month->copy()->startOfMonth(), $month->copy()->addMonth());
        }
        if ($view === 'overview') {
            $span = in_array((int) $request->query('span'), [1, 3, 6, 12], true) ? (int) $request->query('span') : 3;
            $from = $month->copy()->startOfMonth();
            $to = $from->copy()->addMonths($span);
            $ovEvents = RotaRepo::events($from->format('Y-m-d 00:00:00'), $to->format('Y-m-d 00:00:00'), true)->all();
            $vars = ['view' => $view, 'month' => $month, 'duties' => $duties, 'events' => $ovEvents, 'span' => $span, 'from' => $from, 'to' => $to]
                + $this->planVars($duties, $ovEvents, $from, $to);
            $vars['draft'] = RotaPlanner::draft();
            $vars['draftSlots'] = RotaPlanner::draftSlots();
            $vars['selection'] = $this->selection($request);
            $vars['preferences'] = DB::table('rota_preferences')->get()->groupBy('duty_id')->map(fn ($r) => $r->pluck('max_per_month', 'person_id')->all())->all();
        }
        if ($view === 'mine') {
            $me = RotaRepo::myNames();
            $vars['myNames'] = $me;
            $vars['ownPerson'] = DB::table('people_persons')->where('user_id', auth()->id())->value('id');
            $vars['mine'] = $me ? DB::table('rota_slots as s')->join('events_events as e', 'e.id', '=', 's.event_id')->join('rota_duties as t', 't.id', '=', 's.duty_id')
                ->leftJoin('people_persons as p', 'p.id', '=', 's.person_id')->where('e.starts_at', '>=', today())
                ->where(fn ($w) => $w->whereIn('s.assignee_name', $me)->orWhereIn(DB::raw("trim(concat_ws(' ', p.first_name, p.last_name))"), $me))
                ->orderBy('e.starts_at')->limit(100)->get(['s.id', 's.person_id', 'e.starts_at', 'e.title', 't.name as duty']) : collect();
            $vars['swapBySlot'] = $vars['ownPerson'] ? \App\Modules\Rota\RotaSwaps::openBySlot($vars['ownPerson']) : [];
        }

        return view('rota.index', $vars);
    }

    /**
     * Daten der Planungsansicht: für jeden Dienst die vorgesehenen Personen (Teams + direkt − ausgeschlossen),
     * Abwesenheiten je Person und die bestehenden Einteilungen je Tag (für das Ausrufezeichen bei Doppeleinteilung).
     */
    private function planVars($duties, array $events, $from, $to): array
    {
        $dutyIds = collect($events)->flatMap(fn ($e) => $e->dutyIds)->unique()->all();
        $candidates = [];
        $teams = [];
        foreach ($duties as $d) {
            $candidates[$d->id] = array_values(RotaRepo::candidates($d->id));
            $teams[$d->id] = RotaRepo::dutyTeams($d->id);
        }
        // Abwesenheiten gelten für die verknüpfte Person; ältere Einträge ohne Verknüpfung werden über den vollen Namen zugeordnet
        $names = [];
        foreach ($candidates as $list) {
            foreach ($list as $c) {
                $names[mb_strtolower($c['first'].' '.$c['last'])][] = $c['id'];
            }
        }
        $absent = [];
        $abs = DB::table('finder_absences')->where('ends_on', '>=', $from->format("Y-m-d"))->where('starts_on', '<', $to->format("Y-m-d"))->get(['person_id', 'person_name', 'starts_on', 'ends_on', 'reason']);
        foreach ($abs as $a) {
            $targets = $a->person_id ? [$a->person_id] : ($names[mb_strtolower(trim($a->person_name))] ?? []);
            foreach ($targets as $pid) {
                $absent[$pid][] = ['from' => $a->starts_on, 'to' => $a->ends_on, 'reason' => $a->reason];
            }
        }
        $planned = [];
        foreach ($events as $e) {
            foreach ($e->slots as $dutyId => $slots) {
                foreach ($slots as $s) {
                    if ($s['person_id']) {
                        $planned[substr($e->starts_at, 0, 10)][$s['person_id']][] = ['event' => $e->id, 'duty' => $dutyId, 'slot' => $s['id']];
                    }
                }
            }
        }

        $consensus = [];
        foreach (DB::table('rota_consensus')->whereIn('event_id', array_keys($events))->get(['event_id', 'duty_id', 'person_id', 'answer']) as $c) {
            $consensus[$c->event_id][$c->duty_id][$c->person_id] = $c->answer;
        }

        return ['groups' => EventsRepo::groups(), 'candidates' => $candidates, 'dutyTeams' => $teams, 'absent' => $absent, 'planned' => $planned, 'consensus' => $consensus, 'planDuties' => $dutyIds];
    }

    /** Person (oder freien Namen) einem Dienst an einem Termin zuteilen. JSON-Antwort für Drag & Drop. */
    public function assign(Request $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('rota.write');
        $d = $request->validate([
            'event_id' => ['required', 'exists:events_events,id'], 'duty_id' => ['required', 'exists:rota_duties,id'],
            'person_id' => ['nullable', 'exists:people_persons,id'], 'name' => ['nullable', 'string', 'max:190'],
        ]);
        $pid = $d['person_id'] ?? null;
        $name = trim((string) ($d['name'] ?? ''));
        if ($pid) {
            $p = DB::table('people_persons')->where('id', $pid)->first(['first_name', 'last_name']);
            $name = trim("{$p->first_name} {$p->last_name}");
        } elseif ($name === '') {
            return $this->fail($request, 'Bitte einen Namen eingeben oder eine Person wählen.');
        } else {
            $pid = DB::table('people_persons')->whereNull('deleted_at')->whereRaw("trim(concat_ws(' ', first_name, last_name)) = ?", [$name])->value('id');
        }
        $dup = DB::table('rota_slots')->where(['event_id' => $d['event_id'], 'duty_id' => $d['duty_id']])->where(fn ($w) => $w->where('assignee_name', $name)->when($pid, fn ($q) => $q->orWhere('person_id', $pid)))->exists();
        if (! $dup) {
            $id = (string) Str::uuid7();
            DB::table('rota_slots')->insert(['id' => $id, 'event_id' => $d['event_id'], 'duty_id' => $d['duty_id'], 'person_id' => $pid, 'assignee_name' => $name, 'created_at' => now(), 'updated_at' => now()]);
            Audit::log('rota_slot', $id, 'created', ['name' => ['from' => null, 'to' => $name]]);
        }

        return $request->expectsJson() ? response()->json(['ok' => true, 'duplicate' => $dup]) : $this->back($request);
    }

    public function unassign(Request $request, string $id): RedirectResponse|JsonResponse
    {
        Gate::authorize('rota.write');
        $s = DB::table('rota_slots')->where('id', $id)->first() ?? abort(404);
        DB::table('rota_slots')->where('id', $id)->delete();
        Audit::log('rota_slot', $id, 'deleted', ['name' => ['from' => $s->assignee_name, 'to' => null]]);

        return $request->expectsJson() ? response()->json(['ok' => true]) : $this->back($request);
    }

    /** Planungsübersicht: Person an/aus für Termin und Dienst (Klick auf den Kreis). Antwort: neuer Zustand und Anzahl Eingeteilte. */
    public function toggle(Request $request): JsonResponse
    {
        Gate::authorize('rota.write');
        $d = $request->validate(['event_id' => ['required', 'exists:events_events,id'], 'duty_id' => ['required', 'exists:rota_duties,id'], 'person_id' => ['required', 'exists:people_persons,id']]);
        $key = ['event_id' => $d['event_id'], 'duty_id' => $d['duty_id']];
        $slot = DB::table('rota_slots')->where($key + ['person_id' => $d['person_id']])->first();
        $count = fn () => DB::table('rota_slots')->where($key)->count() + DB::table('rota_draft_slots')->where($key)->count();
        // Ein Vorschlag aus dem Entwurf: Klick nimmt ihn aus dem Entwurf
        if (! $slot && DB::table('rota_draft_slots')->where($key + ['person_id' => $d['person_id']])->delete()) {
            return response()->json(['ok' => true, 'on' => false, 'count' => $count()]);
        }
        $name = trim((string) DB::table('people_persons')->where('id', $d['person_id'])->selectRaw("concat_ws(' ', first_name, last_name) n")->value('n'));
        if ($slot) {
            DB::table('rota_slots')->where('id', $slot->id)->delete();
            Audit::log('rota_slot', $slot->id, 'deleted', ['name' => ['from' => $name, 'to' => null]]);
            $on = false;
        } else {
            $id = (string) Str::uuid7();
            DB::table('rota_slots')->insert(['id' => $id] + $key + ['person_id' => $d['person_id'], 'assignee_name' => $name, 'created_at' => now(), 'updated_at' => now()]);
            Audit::log('rota_slot', $id, 'created', ['name' => ['from' => null, 'to' => $name]]);
            $on = true;
        }

        return response()->json(['ok' => true, 'on' => $on, 'count' => $count()]);
    }

    /** Automatisch einteilen: neuen Entwurf anlegen oder den bestehenden an den angezeigten Zeitraum anpassen. */
    public function draftPlan(Request $request): RedirectResponse
    {
        Gate::authorize('rota.write');
        [$from, $to, $back] = $this->range($request);
        $duties = $this->selection($request);
        if ($duties === null || count($duties) > RotaPlanner::MAX_DUTIES) {
            return $back->with('status', 'Wähle mindestens einen Dienst aus, maximal aber '.RotaPlanner::MAX_DUTIES.', um die Dienste automatisch zu planen.');
        }
        $draft = RotaPlanner::draft();
        if (! $draft) {
            $n = RotaPlanner::create($from, $to, $request->user()->id, $duties);
            if ($n === 0) {
                RotaPlanner::discard();

                return $back->with('status', 'Nichts einzuteilen: Alle künftigen Termine sind besetzt oder niemand kommt in Frage.');
            }
            Audit::log('rota_draft', $from, 'created', ['amount' => ['from' => null, 'to' => $n]]);

            return $back->with('status', "Entwurf mit {$n} Einteilungen erstellt. Prüfen, dann annehmen oder verwerfen.");
        }
        if (substr((string) $draft->from_date, 0, 10) === $from && substr((string) $draft->to_date, 0, 10) === $to && RotaPlanner::draftDuties($draft) === $duties) {
            return $back->with('status', 'Für diesen Zeitraum und diese Auswahl gibt es schon einen Entwurf.');
        }
        $r = RotaPlanner::resize($draft, $from, $to, $duties);
        Audit::log('rota_draft', $from, 'resized', ['removed' => ['from' => $r['removed'], 'to' => 0], 'added' => ['from' => 0, 'to' => $r['added']]]);

        return $back->with('status', "Entwurf angepasst: {$r['added']} dazu, {$r['removed']} entfernt.");
    }

    public function draftAccept(Request $request): RedirectResponse
    {
        Gate::authorize('rota.write');
        [, , $back] = $this->range($request);
        $n = RotaPlanner::accept();
        Audit::log('rota_draft', today()->format('Y-m-d'), 'accepted', ['amount' => ['from' => null, 'to' => $n]]);

        return $back->with('status', "Entwurf angenommen: {$n} Einteilungen stehen im Plan.");
    }

    public function draftDiscard(Request $request): RedirectResponse
    {
        Gate::authorize('rota.write');
        [, , $back] = $this->range($request);
        RotaPlanner::discard();
        Audit::log('rota_draft', today()->format('Y-m-d'), 'discarded');

        return $back->with('status', 'Entwurf verworfen.');
    }

    /** Gewählte Dienste der Planungsübersicht (d[]), sortiert. @return list<string>|null null = alle */
    private function selection(Request $request): ?array
    {
        $ids = array_values(array_unique(array_filter((array) $request->input('d'), 'is_string')));
        sort($ids);

        return $ids ?: null;
    }

    /** Angezeigter Zeitraum der Planungsübersicht. @return array{0: string, 1: string, 2: RedirectResponse} */
    private function range(Request $request): array
    {
        $span = in_array((int) $request->input('span'), [1, 3, 6, 12], true) ? (int) $request->input('span') : 3;
        $month = month_from_query($request->input('m'));
        $from = $month->copy()->startOfMonth();
        $picked = $this->selection($request);
        $back = redirect()->route('rota.index', array_filter(['view' => 'overview', 'm' => $from->format('Y-m'), 'span' => $span !== 3 ? $span : null, 'd' => $picked]));

        return [$from->format('Y-m-d'), $from->copy()->addMonths($span)->format('Y-m-d'), $back];
    }

    /**
     * Dienst an einem Termin ad hoc ergänzen (add) oder entfernen (remove): Standard-Dienste werden abgewählt, ergänzte zurückgenommen.
     * Ein Dienst mit Einteilungen lässt sich erst entfernen, wenn die Einteilungen weg sind.
     */
    public function eventDuty(Request $request, string $event): RedirectResponse|JsonResponse
    {
        Gate::authorize('rota.write');
        $e = DB::table('events_events')->where('id', $event)->first() ?? abort(404);
        $d = $request->validate(['duty_id' => ['required', 'exists:rota_duties,id'], 'action' => ['required', 'in:add,remove']]);
        $default = $e->group_id ? DB::table('rota_duty_event_groups')->where(['event_group_id' => $e->group_id, 'duty_id' => $d['duty_id']])->exists() : false;
        $key = ['event_id' => $event, 'duty_id' => $d['duty_id']];
        if ($d['action'] === 'remove') {
            if (DB::table('rota_slots')->where($key)->exists()) {
                return $this->fail($request, 'Zuerst die Einteilungen dieses Dienstes entfernen.');
            }
            $default ? DB::table('rota_event_duties')->updateOrInsert($key, ['mode' => 'exclude']) : DB::table('rota_event_duties')->where($key)->delete();
        } else {
            $default ? DB::table('rota_event_duties')->where($key)->delete() : DB::table('rota_event_duties')->updateOrInsert($key, ['mode' => 'add']);
            if (! RotaRepo::enabled((object) ['rota_enabled' => $e->rota_enabled, 'has_rota' => $e->group_id ? DB::table('events_groups')->where('id', $e->group_id)->value('has_rota') : 0])) {
                DB::table('events_events')->where('id', $event)->update(['rota_enabled' => true]);
            }
        }
        Audit::log('events_event', $event, 'rota_duty_'.$d['action'], ['duty' => ['from' => null, 'to' => $d['duty_id']]]);

        return $request->expectsJson() ? response()->json(['ok' => true]) : $this->back($request);
    }

    private function fail(Request $request, string $message): RedirectResponse|JsonResponse
    {
        return $request->expectsJson() ? response()->json(['ok' => false, 'message' => $message], 422) : $this->back($request)->withErrors(['rota' => $message]);
    }

    private function back(Request $request): RedirectResponse
    {
        $m = preg_replace('/[^0-9-]/', '', (string) $request->input('m'));

        return redirect()->route('rota.index', array_filter(['view' => 'edit', 'm' => $m]));
    }
}
