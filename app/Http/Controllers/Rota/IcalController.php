<?php

namespace App\Http\Controllers\Rota;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * iCal-Abo für Dienst-Einsätze: jede Person hat einen geheimen Link (/rota/ical/<token>.ics), den sie in Kalender-Apps abonniert.
 * Verwalten (alle Personen): rota.write; die eigene Person kann ihren Link unter «Meine Dienste» holen.
 */
class IcalController extends Controller
{
    private function url(string $token): string
    {
        return route('rota.ical.feed', $token);
    }

    private function tokenFor(string $personId, bool $renew = false): string
    {
        $row = DB::table('rota_ical_tokens')->where('person_id', $personId)->first();
        if ($row && ! $renew) {
            return $row->token;
        }
        $token = Str::random(40);
        DB::table('rota_ical_tokens')->updateOrInsert(['person_id' => $personId], ['token' => $token, 'updated_at' => now(), 'created_at' => $row->created_at ?? now()]);

        return $token;
    }

    /** Übersicht für die Verwaltung: Personen mit Einsätzen oder in Diensten, nach Anfangsbuchstabe gruppiert. */
    public function index(): View
    {
        Gate::authorize('rota.write');
        $ids = DB::table('rota_slots')->whereNotNull('person_id')->select('person_id as id')
            ->union(DB::table('people_group_members as m')->join('rota_duty_groups as dg', 'dg.group_id', '=', 'm.group_id')->select('m.person_id as id'))
            ->union(DB::table('rota_duty_people')->where('mode', 'include')->select('person_id as id'));
        $people = DB::table('people_persons as p')->joinSub($ids, 'x', 'x.id', '=', 'p.id')->leftJoin('rota_ical_tokens as t', 't.person_id', '=', 'p.id')->whereNull('p.deleted_at')
            ->orderBy('p.last_name')->orderBy('p.first_name')->get(['p.id', 'p.first_name', 'p.last_name', 't.token']);

        return view('rota.ical', ['groups' => $people->groupBy(fn ($p) => mb_strtoupper(mb_substr($p->last_name, 0, 1))), 'total' => $people->count(), 'feed' => fn ($t) => $this->url($t)]);
    }

    /** Link holen (oder erneuern) – für die eigene Person oder (rota.write) für andere. */
    public function link(Request $request, string $person): JsonResponse
    {
        $own = DB::table('people_persons')->where('id', $person)->where('user_id', $request->user()->id)->exists();
        abort_unless($own || Gate::allows('rota.write'), 403);
        abort_unless(DB::table('people_persons')->where('id', $person)->whereNull('deleted_at')->exists(), 404);
        $renew = $request->boolean('renew');
        $token = $this->tokenFor($person, $renew);
        if ($renew) {
            Audit::log('rota_ical', $person, 'token_renewed');   // nie den Token selbst protokollieren
        }

        return response()->json(['url' => $this->url($token)]);
    }

    /** Der Kalender-Feed selbst (ohne Anmeldung, der Token ist das Geheimnis). */
    public function feed(string $token): Response
    {
        $row = DB::table('rota_ical_tokens')->where('token', $token)->first() ?? abort(404);
        $person = DB::table('people_persons')->where('id', $row->person_id)->first(['first_name', 'last_name']) ?? abort(404);
        $past = (int) Settings::get('rota', 'ical_past_days', 30);
        $slots = DB::table('rota_slots as s')->join('events_events as e', 'e.id', '=', 's.event_id')->join('rota_duties as d', 'd.id', '=', 's.duty_id')->where('s.person_id', $row->person_id)
            ->where('e.starts_at', '>=', now()->subDays($past))->where('e.starts_at', '<', now()->addMonths(14))->orderBy('e.starts_at')
            ->get(['s.id', 'e.title', 'e.starts_at', 'e.ends_at', 'e.all_day', 'e.location', 'd.name as duty']);
        $esc = fn ($s) => addcslashes(str_replace(["\r\n", "\n"], '\n', (string) $s), ',;');
        $host = request()->getHost();
        $tz = config('app.timezone');
        $out = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//easychurch//Dienste//DE', 'CALSCALE:GREGORIAN', 'X-WR-CALNAME:'.$esc('Meine Dienste – '.trim("{$person->first_name} {$person->last_name}"))];
        foreach ($slots as $s) {
            $a = dt($s->starts_at);
            $b = dt($s->ends_at ?? $s->starts_at);
            $out[] = 'BEGIN:VEVENT';
            $out[] = "UID:slot-{$s->id}@{$host}";
            $out[] = 'DTSTAMP:'.gmdate('Ymd\THis\Z');
            if ($s->all_day) {
                $out[] = 'DTSTART;VALUE=DATE:'.$a->format('Ymd');
                $out[] = 'DTEND;VALUE=DATE:'.$b->copy()->addDay()->format('Ymd');
            } else {
                $out[] = "DTSTART;TZID={$tz}:".$a->format('Ymd\THis');
                $out[] = "DTEND;TZID={$tz}:".$b->format('Ymd\THis');
            }
            $out[] = 'SUMMARY:'.$esc("{$s->duty}: {$s->title}");
            if ($s->location) {
                $out[] = 'LOCATION:'.$esc($s->location);
            }
            $out[] = 'END:VEVENT';
        }
        $out[] = 'END:VCALENDAR';

        return response(implode("\r\n", $out)."\r\n", 200, ['Content-Type' => 'text/calendar; charset=utf-8', 'Content-Disposition' => 'inline; filename="dienste.ics"', 'Cache-Control' => 'private, max-age=900']);
    }
}
