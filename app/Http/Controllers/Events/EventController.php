<?php

namespace App\Http\Controllers\Events;

use App\Http\Controllers\Controller;
use App\Modules\Events\EventsRepo;
use App\Modules\Rota\RotaRepo;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Termine (wie Pages::events im Prototyp): Liste und Monatskalender für alle, Gäste sehen nur publizierte.
 * Erfassen/Bearbeiten mit Recht events.write. Kalender-Abo als iCalendar.
 */
class EventController extends Controller
{
    private static function publishedOnly(): bool
    {
        return (bool) auth()->user()?->isVisitor();   // Besucher sehen nur veröffentlichte Termine
    }

    public function index(Request $request): View
    {
        $view = $request->query('view') === 'month' ? 'month' : 'list';
        $month = month_from_query($request->query('m'));
        $end = $month->copy()->addMonth();
        $q = trim((string) $request->query('q', ''));
        $vars = [
            'view' => $view, 'month' => $month, 'q' => $q,
            'events' => EventsRepo::between($month, $end, ['q' => $q, 'published' => self::publishedOnly()]),
            'groups' => EventsRepo::groups(),
            'canEdit' => Gate::allows('events.write'),
        ];
        if ($view === 'month') {
            $vars['gridStart'] = $month->copy()->startOfWeek();
            $vars['gridEnd'] = $end->copy()->subDay()->endOfWeek()->addSecond()->startOfDay();
            $vars['gridEvents'] = EventsRepo::between($vars['gridStart'], $vars['gridEnd'], ['published' => self::publishedOnly()]);
        }

        return view('events.index', $vars);
    }

    /** Angaben für den Abschnitt «Dienste» im Terminformular. */
    private function rotaVars(?object $ev, ?string $date = null): array
    {
        $groups = EventsRepo::groups();
        $defaults = DB::table('rota_duty_event_groups')->get()->groupBy('duty_id')->map(fn ($r) => $r->pluck('event_group_id')->all())->all();
        $chosen = $ev ? RotaRepo::eventDuties($ev->id) : [];

        return [
            'duties' => DB::table('rota_duties')->orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'dutyGroups' => $defaults,
            'groupRota' => $groups->mapWithKeys(fn ($g) => [$g->id => (bool) $g->has_rota])->all(),
            'rotaMode' => $ev && $ev->rota_enabled !== null ? ($ev->rota_enabled ? 'on' : 'off') : 'default',
            'rotaChosen' => $chosen,
            'withSlots' => $ev ? DB::table('rota_slots')->where('event_id', $ev->id)->pluck('duty_id')->unique()->all() : [],
        ];
    }

    /** Dienste-Einstellung des Termins speichern: Modus (Standard/ja/nein) und ad hoc ergänzte bzw. abgewählte Dienste. */
    private function saveRota(Request $request, string $id, ?string $groupId): void
    {
        $mode = in_array($request->input('rota_mode'), ['on', 'off'], true) ? $request->input('rota_mode') : 'default';
        DB::table('events_events')->where('id', $id)->update(['rota_enabled' => $mode === 'default' ? null : $mode === 'on']);
        DB::table('rota_event_duties')->where('event_id', $id)->delete();
        $hasRota = (bool) ($groupId ? DB::table('events_groups')->where('id', $groupId)->value('has_rota') : false);
        if ($mode === 'off' || ($mode === 'default' && ! $hasRota && ! $request->has('duties'))) {
            return;
        }
        $all = DB::table('rota_duties')->pluck('id')->all();
        $wanted = array_values(array_intersect((array) $request->input('duties', []), $all));
        $default = $groupId ? DB::table('rota_duty_event_groups')->where('event_group_id', $groupId)->pluck('duty_id')->all() : [];
        $default = ($mode === 'on' || $hasRota) ? $default : [];
        foreach (array_diff($wanted, $default) as $d) {
            DB::table('rota_event_duties')->insert(['event_id' => $id, 'duty_id' => $d, 'mode' => 'add']);
        }
        foreach (array_diff($default, $wanted) as $d) {
            DB::table('rota_event_duties')->insert(['event_id' => $id, 'duty_id' => $d, 'mode' => 'exclude']);
        }
    }

    public function create(Request $request): View
    {
        Gate::authorize('events.write');

        return view('events.form', ['event' => null, 'groups' => EventsRepo::groups(), 'date' => $request->query('date')] + $this->rotaVars(null));
    }

    public function edit(string $id): View
    {
        Gate::authorize('events.write');

        $ev = EventsRepo::find($id) ?? abort(404);

        return view('events.form', ['event' => $ev, 'groups' => EventsRepo::groups(), 'date' => null] + $this->rotaVars($ev));
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, null);
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        abort_unless(DB::table('events_events')->where('id', $id)->exists(), 404);

        return $this->save($request, $id);
    }

    private function save(Request $request, ?string $id): RedirectResponse
    {
        Gate::authorize('events.write');
        $d = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'group_id' => ['nullable', Rule::exists('events_groups', 'id')],
            'location' => ['nullable', 'string', 'max:255'],
            'date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date'],
            'start' => ['nullable', 'date_format:H:i'],
            'end' => ['nullable', 'date_format:H:i'],
            'description' => ['nullable', 'string', 'max:5000'],
        ], ['title.required' => 'Bitte einen Titel angeben.', 'date.required' => 'Bitte ein Datum angeben.', 'end_date.after_or_equal' => 'Das Enddatum liegt vor dem Beginn.']);
        $allDay = $request->boolean('all_day');
        $s = $allDay ? '00:00' : ($d['start'] ?? '00:00');
        $e = $allDay ? '23:59' : ($d['end'] ?? $s);
        $starts = "{$d['date']} {$s}:00";
        $ends = ($d['end_date'] ?? $d['date'])." {$e}:00";
        if ($ends < $starts) {
            return back()->withErrors(['end' => 'Das Ende liegt vor dem Beginn.'])->withInput();
        }
        $values = [
            'title' => trim($d['title']), 'group_id' => $d['group_id'] ?? null, 'starts_at' => $starts, 'ends_at' => $ends,
            'all_day' => $allDay, 'location' => $d['location'] ?? null, 'description' => $d['description'] ?? null,
            'is_published' => $request->boolean('is_published'), 'updated_at' => now(),
        ];
        if ($id) {
            $before = (array) DB::table('events_events')->where('id', $id)->first();
            DB::table('events_events')->where('id', $id)->update($values);
            unset($values['updated_at']);
            if ($diff = Audit::diff($before, $values)) {
                Audit::log('events_event', $id, 'updated', $diff);
            }
        } else {
            $id = (string) Str::uuid7();
            DB::table('events_events')->insert($values + ['id' => $id, 'created_by' => $request->user()->id, 'created_at' => now()]);
            Audit::log('events_event', $id, 'created', ['title' => ['from' => null, 'to' => $values['title']], 'starts_at' => ['from' => null, 'to' => $starts]]);
        }

        $this->saveRota($request, $id, $values['group_id']);

        return redirect()->route('events.index', ['m' => substr($d['date'], 0, 7)])->with('status', 'Termin gespeichert.');
    }

    public function destroy(string $id): RedirectResponse
    {
        Gate::authorize('events.write');
        $ev = DB::table('events_events')->where('id', $id)->first() ?? abort(404);
        DB::table('events_events')->where('id', $id)->delete();
        Audit::log('events_event', $id, 'deleted', ['title' => ['from' => $ev->title, 'to' => null], 'starts_at' => ['from' => $ev->starts_at, 'to' => null]]);

        return redirect()->route('events.index', ['m' => substr($ev->starts_at, 0, 7)])->with('status', 'Termin gelöscht.');
    }

    /** Kalender-Abo (iCalendar): publizierte Termine; wer Termine bearbeiten darf, bekommt alle. */
    public function ical(): Response
    {
        $from = today()->subMonth();
        $events = EventsRepo::between($from, $from->copy()->addMonths(13), ['published' => ! Gate::allows('events.write')]);
        $esc = fn ($s) => addcslashes(str_replace(["\r\n", "\n"], '\n', (string) $s), ',;');
        $host = request()->getHost();
        $tz = config('app.timezone');
        $out = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//easychurch//Kalender//DE', 'CALSCALE:GREGORIAN', 'X-WR-CALNAME:'.$esc(site_name())];
        foreach ($events as $ev) {
            $s = dt($ev->starts_at);
            $e = dt($ev->ends_at ?? $ev->starts_at);
            $out[] = 'BEGIN:VEVENT';
            $out[] = "UID:event-{$ev->id}@{$host}";
            $out[] = 'DTSTAMP:'.gmdate('Ymd\THis\Z');
            if ($ev->all_day) {
                $out[] = 'DTSTART;VALUE=DATE:'.$s->format('Ymd');
                $out[] = 'DTEND;VALUE=DATE:'.$e->copy()->addDay()->format('Ymd');
            } else {
                $out[] = "DTSTART;TZID={$tz}:".$s->format('Ymd\THis');
                $out[] = "DTEND;TZID={$tz}:".$e->format('Ymd\THis');
            }
            $out[] = 'SUMMARY:'.$esc($ev->title);
            foreach (['location' => 'LOCATION', 'description' => 'DESCRIPTION', 'group_name' => 'CATEGORIES'] as $k => $tag) {
                if (! empty($ev->$k)) {
                    $out[] = "{$tag}:".$esc($ev->$k);
                }
            }
            $out[] = 'END:VEVENT';
        }
        $out[] = 'END:VCALENDAR';

        return response(implode("\r\n", $out)."\r\n", 200, ['Content-Type' => 'text/calendar; charset=utf-8', 'Content-Disposition' => 'inline; filename="termine.ics"']);
    }
}
