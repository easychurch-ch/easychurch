<?php

namespace App\Http\Controllers\Finder;

use App\Http\Controllers\Controller;
use App\Modules\Events\EventsRepo;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Terminfinder (wie Finder im Prototyp): Umfragen mit Terminvorschlägen (kann / wenn nötig / kann nicht)
 * und Abwesenheiten. Für alle Angemeldeten; verwalten darf, wer die Umfrage erstellt hat oder Admin ist.
 */
class FinderController extends Controller
{
    public function index(Request $request): View
    {
        $uid = $request->user()->id;
        if ($request->query('view') === 'absences') {
            return view('finder.absences', [
                'mine' => DB::table('finder_absences')->where(fn ($w) => $w->where('user_id', $uid)->orWhere('person_id', DB::table('people_persons')->where('user_id', $uid)->value('id')))->where('ends_on', '>=', today())->orderBy('starts_on')->get(),
                'all' => DB::table('finder_absences')->where('ends_on', '>=', today())->orderBy('starts_on')->orderBy('person_name')->limit(300)->get(),
                'isAdmin' => \Illuminate\Support\Facades\Gate::allows('rota.write'),
            ]);
        }
        if ($pid = $request->query('poll')) {
            $poll = DB::table('finder_polls as p')->leftJoin('users as u', 'u.id', '=', 'p.created_by')->where('p.id', $pid)->first(['p.*', 'u.name as author']) ?? abort(404);
            $options = DB::table('finder_options')->where('poll_id', $poll->id)->orderBy('starts_at')->orderBy('sort_order')->get();
            $votes = DB::table('finder_votes as v')->join('users as u', 'u.id', '=', 'v.user_id')->whereIn('v.option_id', $options->pluck('id'))->orderBy('u.name')->get(['v.*', 'u.name']);
            $matrix = [];
            $people = [];
            foreach ($votes as $v) {
                $matrix[$v->user_id][$v->option_id] = $v->answer;
                $people[$v->user_id] = $v->name;
            }
            $score = [];
            foreach ($options as $o) {
                $y = $mb = 0;
                foreach ($matrix as $row) {
                    $a = $row[$o->id] ?? null;
                    $y += $a === 'yes' ? 1 : 0;
                    $mb += $a === 'maybe' ? 1 : 0;
                }
                $score[$o->id] = ['yes' => $y, 'maybe' => $mb, 'points' => $y * 2 + $mb];
            }
            $absentAt = [];
            foreach ($options as $o) {
                $day = substr($o->starts_at, 0, 10);
                $absentAt[$o->id] = DB::table('finder_absences')->where('starts_on', '<=', $day)->where('ends_on', '>=', $day)->pluck('person_name')->all();
            }

            return view('finder.poll', [
                'poll' => $poll, 'options' => $options, 'matrix' => $matrix, 'people' => $people, 'score' => $score,
                'best' => $score ? max(array_column($score, 'points')) : 0, 'uid' => $uid, 'absentAt' => $absentAt,
                'canManage' => $request->user()->tier === 'admin' || $poll->created_by === $uid, 'groups' => EventsRepo::groups(),
            ]);
        }

        return view('finder.polls', [
            'isNew' => $request->has('new'), 'uid' => $uid,
            'polls' => DB::table('finder_polls as p')->leftJoin('users as u', 'u.id', '=', 'p.created_by')
                ->selectRaw('p.*, u.name as author,
                    (select count(*) from finder_options o where o.poll_id = p.id) as n_options,
                    (select count(distinct v.user_id) from finder_votes v join finder_options o on o.id = v.option_id where o.poll_id = p.id) as n_people,
                    (select count(*) from finder_votes v join finder_options o on o.id = v.option_id where o.poll_id = p.id and v.user_id = ?) as my_votes', [$uid])
                ->orderByRaw("p.status = 'closed'")->orderByDesc('p.created_at')->limit(100)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'title' => ['required', 'string', 'max:255'], 'description' => ['nullable', 'string', 'max:2000'], 'location' => ['nullable', 'string', 'max:255'],
            'deadline' => ['nullable', 'date_format:Y-m-d'], 'opt_date' => ['array'], 'opt_time' => ['array'], 'opt_end' => ['array'],
        ], ['title.required' => 'Bitte einen Titel angeben.']);
        $opts = [];
        foreach ((array) ($d['opt_date'] ?? []) as $i => $day) {
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $day)) {
                continue;
            }
            $t = preg_match('/^\d{2}:\d{2}$/', (string) ($d['opt_time'][$i] ?? '')) ? $d['opt_time'][$i] : '00:00';
            $e = preg_match('/^\d{2}:\d{2}$/', (string) ($d['opt_end'][$i] ?? '')) ? $d['opt_end'][$i] : null;
            $opts[] = ["{$day} {$t}:00", $e ? "{$day} {$e}:00" : null];
        }
        if (count($opts) < 2) {
            return back()->withErrors(['title' => 'Bitte mindestens zwei Terminvorschläge angeben.'])->withInput();
        }
        $pid = (string) Str::uuid7();
        DB::transaction(function () use ($pid, $d, $opts, $request) {
            DB::table('finder_polls')->insert(['id' => $pid, 'title' => trim($d['title']), 'description' => $d['description'] ?? null, 'location' => $d['location'] ?? null,
                'deadline' => $d['deadline'] ?? null, 'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
            foreach ($opts as $n => [$s, $e]) {
                DB::table('finder_options')->insert(['id' => (string) Str::uuid7(), 'poll_id' => $pid, 'starts_at' => $s, 'ends_at' => $e, 'sort_order' => $n]);
            }
            Audit::log('finder_poll', $pid, 'created', ['title' => ['from' => null, 'to' => trim($d['title'])]]);
        });

        return redirect()->route('finder.index', ['poll' => $pid])->with('status', 'Umfrage erstellt. Teile den Link mit den Beteiligten.');
    }

    public function vote(Request $request, string $id): RedirectResponse
    {
        DB::table('finder_polls')->where('id', $id)->where('status', 'open')->first() ?? abort(422, 'Diese Umfrage ist abgeschlossen.');
        foreach (DB::table('finder_options')->where('poll_id', $id)->pluck('id') as $oid) {
            $a = (string) $request->input("answer.{$oid}", 'no');
            DB::table('finder_votes')->updateOrInsert(['option_id' => $oid, 'user_id' => $request->user()->id],
                ['answer' => in_array($a, ['yes', 'maybe', 'no'], true) ? $a : 'no', 'updated_at' => now(), 'created_at' => now()]);
        }

        return redirect()->route('finder.index', ['poll' => $id])->with('status', 'Deine Antwort ist gespeichert.');
    }

    private function manageable(Request $request, string $id): object
    {
        $poll = DB::table('finder_polls')->where('id', $id)->first() ?? abort(404);
        abort_unless($request->user()->tier === 'admin' || $poll->created_by === $request->user()->id, 403, 'Nur wer die Umfrage erstellt hat, darf sie verwalten.');

        return $poll;
    }

    /** Abschliessen, optional gewählten Termin im Kalender eintragen. */
    public function close(Request $request, string $id): RedirectResponse
    {
        $poll = $this->manageable($request, $id);
        $d = $request->validate(['option_id' => ['nullable', 'string'], 'event_group_id' => ['nullable', 'exists:events_groups,id']]);
        $opt = ! empty($d['option_id']) ? DB::table('finder_options')->where(['id' => $d['option_id'], 'poll_id' => $id])->first() : null;
        $eventId = null;
        if ($opt && $request->boolean('create_event')) {
            $eventId = (string) Str::uuid7();
            DB::table('events_events')->insert(['id' => $eventId, 'group_id' => $d['event_group_id'] ?? null, 'title' => $poll->title, 'starts_at' => $opt->starts_at,
                'ends_at' => $opt->ends_at ?: dt($opt->starts_at)->addHours(2)->format('Y-m-d H:i:s'), 'location' => $poll->location, 'description' => $poll->description,
                'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('finder_polls')->where('id', $id)->update(['status' => 'closed', 'chosen_option_id' => $opt->id ?? null, 'event_id' => $eventId, 'updated_at' => now()]);
        Audit::log('finder_poll', $id, 'completed', ['status' => ['from' => 'open', 'to' => 'closed']]);

        return redirect()->route('finder.index', ['poll' => $id])->with('status', $eventId ? 'Umfrage abgeschlossen und Termin im Kalender eingetragen.' : 'Umfrage abgeschlossen.');
    }

    public function reopen(Request $request, string $id): RedirectResponse
    {
        $this->manageable($request, $id);
        DB::table('finder_polls')->where('id', $id)->update(['status' => 'open', 'chosen_option_id' => null, 'updated_at' => now()]);

        return redirect()->route('finder.index', ['poll' => $id]);
    }

    public function destroy(Request $request, string $id): RedirectResponse
    {
        $poll = $this->manageable($request, $id);
        DB::table('finder_polls')->where('id', $id)->delete();
        Audit::log('finder_poll', $id, 'deleted', ['title' => ['from' => $poll->title, 'to' => null]]);

        return redirect()->route('finder.index')->with('status', 'Umfrage gelöscht.');
    }

    public function addAbsence(Request $request): RedirectResponse
    {
        $d = $request->validate(['starts_on' => ['required', 'date_format:Y-m-d'], 'ends_on' => ['nullable', 'date_format:Y-m-d'], 'reason' => ['nullable', 'string', 'max:255']],
            ['starts_on.required' => 'Bitte ein Datum angeben.']);
        $end = $d['ends_on'] ?? $d['starts_on'];
        if ($end < $d['starts_on']) {
            return back()->withErrors(['ends_on' => 'Bitte gültige Daten angeben (bis nach von).'])->withInput();
        }
        $id = (string) Str::uuid7();
        $user = $request->user();
        $personId = DB::table('people_persons')->where('user_id', $user->id)->value('id');
        $name = $user->name;
        $uid = $user->id;
        // Wer Dienste verwaltet (rota.write), darf Absenzen für andere erfassen
        if ($request->filled('person_id') && \Illuminate\Support\Facades\Gate::allows('rota.write')) {
            $p = DB::table('people_persons')->where('id', $request->input('person_id'))->whereNull('deleted_at')->first(['id', 'first_name', 'last_name', 'user_id']) ?? abort(422, 'Person nicht gefunden.');
            [$personId, $name, $uid] = [$p->id, trim("{$p->first_name} {$p->last_name}"), $p->user_id];
        }
        DB::table('finder_absences')->insert(['id' => $id, 'user_id' => $uid, 'person_id' => $personId, 'person_name' => $name, 'starts_on' => $d['starts_on'], 'ends_on' => $end,
            'reason' => $d['reason'] ?? null, 'created_at' => now(), 'updated_at' => now()]);
        Audit::log('finder_absence', $id, 'created', ['person' => ['from' => null, 'to' => $name], 'starts_on' => ['from' => null, 'to' => $d['starts_on']]]);

        return redirect()->route('finder.index', ['view' => 'absences'])->with('status', 'Abwesenheit eingetragen.');
    }

    public function deleteAbsence(Request $request, string $id): RedirectResponse
    {
        $a = DB::table('finder_absences')->where('id', $id)->first() ?? abort(404);
        abort_unless($a->user_id === $request->user()->id || $request->user()->tier === 'admin' || \Illuminate\Support\Facades\Gate::allows('rota.write'), 403);
        DB::table('finder_absences')->where('id', $id)->delete();

        return redirect()->route('finder.index', ['view' => 'absences'])->with('status', 'Abwesenheit gelöscht.');
    }
}
