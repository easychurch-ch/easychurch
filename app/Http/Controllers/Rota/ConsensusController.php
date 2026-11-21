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
 * Konsensus (Verfügbarkeitsumfrage wie kOOL / Doodle): Mitarbeitende eines Dienstes mit eingeschaltetem Konsensus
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
        $mode = (string) Settings::get('rota', 'consensus_counts', 'count');
        if ($person) {
            // Dienste mit Konsensus, in denen die Person vorgesehen ist
            $ids = DB::table('rota_duties')->where('allow_consensus', true)->orderBy('sort_order')->orderBy('name')->get()
                ->filter(fn ($d) => isset(RotaRepo::candidates($d->id)[$person->id]));
            $from = $month->format('Y-m-01 00:00:00');
            $to = dt($from)->addMonth()->format('Y-m-d H:i:s');
            $absences = DB::table('finder_absences')->where('person_id', $person->id)->where('ends_on', '>=', substr($from, 0, 10))->where('starts_on', '<', substr($to, 0, 10))->get();
            foreach ($ids as $d) {
                $d->events = collect(RotaRepo::events($from, $to))->filter(fn ($e) => in_array($d->id, $e->dutyIds, true))->values();
                $d->mine = DB::table('rota_consensus')->where(['duty_id' => $d->id, 'person_id' => $person->id])->whereIn('event_id', $d->events->pluck('id'))->pluck('answer', 'event_id')->all();
                $d->counts = DB::table('rota_consensus')->where('duty_id', $d->id)->whereIn('event_id', $d->events->pluck('id'))->selectRaw('event_id, answer, count(*) c')->groupBy('event_id', 'answer')->get()
                    ->groupBy('event_id')->map(fn ($r) => $r->pluck('c', 'answer')->all())->all();
                if ($mode === 'names') {
                    $d->names = DB::table('rota_consensus as c')->join('people_persons as p', 'p.id', '=', 'c.person_id')->where('c.duty_id', $d->id)->whereIn('c.event_id', $d->events->pluck('id'))
                        ->orderBy('p.first_name')->get(['c.event_id', 'c.answer', 'p.first_name', 'p.last_name'])->groupBy('event_id')
                        ->map(fn ($r) => $r->groupBy('answer')->map(fn ($x) => $x->map(fn ($p) => trim($p->first_name.' '.mb_substr((string) $p->last_name, 0, 1).'.'))->implode(', '))->all())->all();
                }
                $d->comment = DB::table('rota_consensus_comments')->where(['duty_id' => $d->id, 'person_id' => $person->id])->value('comment');
                $d->assigned = DB::table('rota_slots')->where('person_id', $person->id)->whereIn('event_id', $d->events->pluck('id'))->where('duty_id', $d->id)->pluck('event_id')->all();
                $duties->push($d);
            }
        }

        return view('rota.consensus', [
            'person' => $person, 'month' => $month, 'duties' => $duties, 'absences' => $absences ?? collect(),
            'mode' => $mode, 'intro' => (string) Settings::get('rota', 'consensus_description', ''), 'manage' => Gate::allows('rota.write'), 'ownPerson' => DB::table('people_persons')->where('user_id', $request->user()->id)->value('id'),
        ]);
    }

    public function answer(Request $request): RedirectResponse|JsonResponse
    {
        $d = $request->validate(['event_id' => ['required', 'exists:events_events,id'], 'duty_id' => ['required', 'exists:rota_duties,id'], 'answer' => ['required', 'in:yes,maybe,no,clear']]);
        $person = $this->subject($request) ?? abort(422, 'Für dein Konto ist keine Person hinterlegt.');
        abort_unless(DB::table('rota_duties')->where('id', $d['duty_id'])->value('allow_consensus'), 422, 'Für diesen Dienst ist der Konsensus nicht eingeschaltet.');
        $key = ['event_id' => $d['event_id'], 'duty_id' => $d['duty_id'], 'person_id' => $person->id];
        if ($d['answer'] === 'clear') {
            DB::table('rota_consensus')->where($key)->delete();
        } else {
            DB::table('rota_consensus')->updateOrInsert($key, ['answer' => $d['answer'], 'updated_at' => now(), 'created_at' => now()]);
        }
        Audit::log('rota_consensus', $d['event_id'], 'answered', ['answer' => ['from' => null, 'to' => $d['answer']], 'person' => ['from' => null, 'to' => $person->id]]);

        return $request->expectsJson() ? response()->json(['ok' => true]) : back();
    }

    public function comment(Request $request): RedirectResponse
    {
        $d = $request->validate(['duty_id' => ['required', 'exists:rota_duties,id'], 'comment' => ['nullable', 'string', 'max:1000']]);
        $person = $this->subject($request) ?? abort(422, 'Für dein Konto ist keine Person hinterlegt.');
        $key = ['duty_id' => $d['duty_id'], 'person_id' => $person->id];
        trim((string) ($d['comment'] ?? '')) === ''
            ? DB::table('rota_consensus_comments')->where($key)->delete()
            : DB::table('rota_consensus_comments')->updateOrInsert($key, ['comment' => trim($d['comment']), 'updated_at' => now(), 'created_at' => now()]);

        return back()->with('status', 'Kommentar gespeichert.');
    }
}
