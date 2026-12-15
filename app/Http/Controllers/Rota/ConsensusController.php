<?php

namespace App\Http\Controllers\Rota;

use App\Http\Controllers\Controller;
use App\Modules\Rota\RotaRepo;
use App\Support\Audit;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Konsensus (Verfügbarkeitsumfrage wie kOOL / Doodle): Mitarbeiter eines Dienstes mit eingeschaltetem Konsensus
 * geben pro Termin an, ob sie Ja / Vielleicht / Nein Einsatz leisten können; die Antworten erscheinen beim Einteilen farbig.
 * Jede Person trägt für sich ein; wer Dienste verwaltet (rota.write) auch für andere.
 */
class ConsensusController extends Controller
{
    public const ANSWERS = ['yes', 'maybe', 'no'];

    /** Person, für die gerade eingetragen wird: die eigene, oder (rota.write) eine gewählte. */
    private function subject(Request $request): ?object
    {
        $id = $request->input('person', $request->input('person_id'));
        if ($id && Gate::allows('rota.write')) {
            return DB::table('people_persons')->where('id', $id)->whereNull('deleted_at')->first(['id', 'first_name', 'last_name']);
        }

        return DB::table('people_persons')->where('user_id', $request->user()->id)->first(['id', 'first_name', 'last_name']);
    }

    public function index(Request $request): View
    {
        $person = $this->subject($request);
        $month = month_from_query($request->query('m'));
        $duties = collect();
        $days = collect();
        $mode = (string) Settings::get('rota', 'consensus_counts', 'count');
        if ($person) {
            // Dienste mit Konsensus, in denen die Person vorgesehen ist
            $ids = DB::table('rota_duties')->where('allow_consensus', true)->orderBy('sort_order')->orderBy('name')->get()
                ->filter(fn ($d) => isset(RotaRepo::candidates($d->id)[$person->id]));
            $from = $month->format('Y-m-01 00:00:00');
            $to = dt($from)->addMonth()->format('Y-m-d H:i:s');
            $absences = DB::table('finder_absences')->where('person_id', $person->id)->where('ends_on', '>=', substr($from, 0, 10))->where('starts_on', '<', substr($to, 0, 10))->get();
            // Vergangene Termine nicht mehr anzeigen
            $all = collect(RotaRepo::events(max($from, now()->format('Y-m-d H:i:s')), $to));
            foreach ($ids as $d) {
                $d->consensus_description = $d->consensus_description !== null ? stripslashes($d->consensus_description) : null;   // kOOL speicherte \"…\"
                $d->events = $all->filter(fn ($e) => in_array($d->id, $e->dutyIds, true))->values();
                $d->mine = DB::table('rota_consensus')->where(['duty_id' => $d->id, 'person_id' => $person->id])->whereIn('event_id', $d->events->pluck('id'))->pluck('answer', 'event_id')->all();
                $d->counts = DB::table('rota_consensus')->where('duty_id', $d->id)->whereIn('event_id', $d->events->pluck('id'))->selectRaw('event_id, answer, count(*) c')->groupBy('event_id', 'answer')->get()
                    ->groupBy('event_id')->map(fn ($r) => $r->pluck('c', 'answer')->all())->all();
                if ($mode === 'names') {
                    $d->names = DB::table('rota_consensus as c')->join('people_persons as p', 'p.id', '=', 'c.person_id')->where('c.duty_id', $d->id)->whereIn('c.event_id', $d->events->pluck('id'))
                        ->orderBy('p.first_name')->get(['c.event_id', 'c.answer', 'p.first_name', 'p.last_name'])->groupBy('event_id')
                        ->map(fn ($r) => $r->groupBy('answer')->map(fn ($x) => $x->map(fn ($p) => trim($p->first_name.' '.mb_substr((string) $p->last_name, 0, 1).'.'))->implode(', '))->all())->all();
                }
                $d->assigned = DB::table('rota_slots')->where('person_id', $person->id)->whereIn('event_id', $d->events->pluck('id'))->where('duty_id', $d->id)->pluck('event_id')->all();
                $duties->push($d);
            }
            // Pro Termin eine Karte: alle Dienste, für die man an diesem Termin vorgesehen ist
            foreach ($all as $ev) {
                $list = $duties->filter(fn ($d) => $d->events->contains('id', $ev->id))->values();
                if ($list->isEmpty()) {
                    continue;
                }
                $answers = $list->map(fn ($d) => $d->mine[$ev->id] ?? null)->unique()->values();
                $date = substr($ev->starts_at, 0, 10);
                $days->push((object) [
                    'event' => $ev, 'duties' => $list,
                    'answer' => $answers->count() === 1 ? $answers->first() : null,   // gemeinsame Antwort (bei gemischten Antworten keine)
                    'mixed' => $answers->count() > 1,
                    'absence' => ($absences ?? collect())->first(fn ($a) => $a->starts_on <= $date && $a->ends_on >= $date),
                ]);
            }
        }

        // Vorgaben «höchstens x pro Monat» für alle Dienste, in denen die Person vorgesehen ist (auch ohne Konsensus)
        $mine = $person ? DB::table('rota_duties')->orderBy('sort_order')->orderBy('name')->get()->filter(fn ($d) => isset(RotaRepo::candidates($d->id)[$person->id]))->values() : collect();
        $preferences = $person ? DB::table('rota_preferences')->where('person_id', $person->id)->pluck('max_per_month', 'duty_id')->all() : [];

        return view('rota.consensus', [
            'myDuties' => $mine, 'preferences' => $preferences,
            'person' => $person, 'month' => $month, 'duties' => $duties, 'days' => $days, 'absences' => $absences ?? collect(),
            'isPastMonth' => $month->format('Y-m') < now()->format('Y-m'), 'isCurrentMonth' => $month->format('Y-m') === now()->format('Y-m'),
            'mode' => $mode, 'intro' => (string) Settings::get('rota', 'consensus_description', ''), 'manage' => Gate::allows('rota.write'), 'ownPerson' => DB::table('people_persons')->where('user_id', $request->user()->id)->value('id'),
        ]);
    }

    public function answer(Request $request): RedirectResponse|JsonResponse
    {
        // Ein Dienst (duty_id) oder alle Dienste eines Termins auf einmal (duty_ids[]): eine Antwort pro Termin
        $d = $request->validate(['event_id' => ['required', 'exists:events_events,id'], 'duty_id' => ['required_without:duty_ids', 'exists:rota_duties,id'],
            'duty_ids' => ['required_without:duty_id', 'array', 'max:50'], 'duty_ids.*' => ['exists:rota_duties,id'], 'answer' => ['required', 'in:yes,maybe,no,clear']]);
        $person = $this->subject($request) ?? abort(422, 'Für dein Konto ist keine Person hinterlegt.');
        $dutyIds = array_values(array_unique(isset($d['duty_id']) ? [$d['duty_id']] : $d['duty_ids']));
        abort_unless(DB::table('rota_duties')->whereIn('id', $dutyIds)->where('allow_consensus', true)->count() === count($dutyIds), 422, 'Für diesen Dienst ist der Konsensus nicht eingeschaltet.');
        foreach ($dutyIds as $dutyId) {
            $key = ['event_id' => $d['event_id'], 'duty_id' => $dutyId, 'person_id' => $person->id];
            if ($d['answer'] === 'clear') {
                DB::table('rota_consensus')->where($key)->delete();
            } else {
                DB::table('rota_consensus')->updateOrInsert($key, ['answer' => $d['answer'], 'updated_at' => now(), 'created_at' => now()]);
            }
        }
        Audit::log('rota_consensus', $d['event_id'], 'answered', ['answer' => ['from' => null, 'to' => $d['answer']], 'person' => ['from' => null, 'to' => $person->id], 'duties' => ['from' => null, 'to' => implode(',', $dutyIds)]]);

        return $request->expectsJson() ? response()->json(['ok' => true]) : back();
    }

    /** Wie oft die Person diesen Dienst höchstens pro Monat leisten möchte (leer = keine Vorgabe, 0 = bis auf Weiteres nicht). */
    public function preference(Request $request): RedirectResponse
    {
        $d = $request->validate(['duty_id' => ['required', 'exists:rota_duties,id'], 'max_per_month' => ['nullable', 'integer', 'min:0', 'max:5']]);
        $person = $this->subject($request) ?? abort(422, 'Für dein Konto ist keine Person hinterlegt.');
        abort_unless(isset(RotaRepo::candidates($d['duty_id'])[$person->id]), 422, 'Für diesen Dienst ist die Person nicht vorgesehen.');
        $key = ['duty_id' => $d['duty_id'], 'person_id' => $person->id];
        $max = $d['max_per_month'] ?? null;
        $old = DB::table('rota_preferences')->where($key)->value('max_per_month');
        $max === null
            ? DB::table('rota_preferences')->where($key)->delete()
            : DB::table('rota_preferences')->updateOrInsert($key, ['max_per_month' => (int) $max, 'updated_at' => now(), 'created_at' => now()]);
        Audit::log('rota_preference', $d['duty_id'], 'updated', ['person' => ['from' => null, 'to' => $person->id], 'max_per_month' => ['from' => $old, 'to' => $max]]);

        return back()->with('status', 'Vorgabe gespeichert.');
    }
}
