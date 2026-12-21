<?php

namespace App\Modules\Rota;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Automatisches Einteilen als Entwurf. Es gibt höchstens einen Entwurf; er gilt für einen Zeitraum [from, to).
 * Vergangene Termine werden nie gefüllt. Eingeteilt wird nur, wer
 *  · für den Dienst vorgesehen ist, ihn nicht pausiert (Präferenz 0) und die Höchstzahl pro Monat noch nicht erreicht hat,
 *  · nicht abwesend ist, nicht «Nein» geantwortet hat und am selben Tag noch keinen Dienst hat.
 * Verteilt wird reihum je Dienst (Round Robin): zuerst, wer im geplanten Zeitraum diesen Dienst am wenigsten oft hat, dann wer ihn in den
 * letzten zwölf Monaten am wenigsten hatte und wer am längsten nicht mehr dran war. Wer beim vorherigen Termin dieses Dienstes schon
 * eingeteilt war, kommt nur zum Zug, wenn sonst niemand bleibt; «Vielleicht» ebenso erst ganz am Schluss.
 */
class RotaPlanner
{
    /** Automatisch einteilen: höchstens so viele Dienste auf einmal (mindestens einer muss gewählt sein). */
    public const MAX_DUTIES = 5;

    public static function draft(): ?object
    {
        return DB::table('rota_drafts')->orderBy('created_at')->first();
    }

    /** Einteilungen des Entwurfs. @return Collection<int, object> */
    public static function draftSlots(): Collection
    {
        return DB::table('rota_draft_slots')->get(['event_id', 'duty_id', 'person_id']);
    }

    /** Dienste, für die der Entwurf geplant wurde (null = alle). @return list<string>|null */
    public static function draftDuties(object $draft): ?array
    {
        return $draft->duty_ids === null ? null : json_decode((string) $draft->duty_ids, true);
    }

    /**
     * Neuer Entwurf für den Zeitraum.
     *
     * @param  list<string>|null  $dutyIds  nur diese Dienste (null = alle), sortiert
     * @return int Anzahl vorgeschlagener Einteilungen
     */
    public static function create(string $from, string $to, ?int $userId, ?array $dutyIds = null): int
    {
        return DB::transaction(function () use ($from, $to, $userId, $dutyIds) {
            $id = (string) Str::uuid7();
            DB::table('rota_drafts')->insert(['id' => $id, 'from_date' => $from, 'to_date' => $to, 'duty_ids' => $dutyIds === null ? null : json_encode($dutyIds), 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]);

            return self::fill($id, $from, $to, $dutyIds);
        });
    }

    /**
     * Bestehenden Entwurf auf einen anderen Zeitraum oder eine andere Auswahl bringen: Was ausserhalb liegt, fällt weg; neu Dazugekommenes wird gefüllt.
     * Was im gemeinsamen Teil von Hand aus dem Entwurf genommen wurde, bleibt weg.
     *
     * @return array{removed: int, added: int}
     */
    public static function resize(object $draft, string $from, string $to, ?array $dutyIds = null): array
    {
        return DB::transaction(function () use ($draft, $from, $to, $dutyIds) {
            $outside = DB::table('rota_draft_slots as s')->join('events_events as e', 'e.id', '=', 's.event_id')
                ->where(function ($w) use ($from, $to, $dutyIds) {
                    $w->where('e.starts_at', '<', $from)->orWhere('e.starts_at', '>=', $to);
                    if ($dutyIds !== null) {
                        $w->orWhereNotIn('s.duty_id', $dutyIds);
                    }
                })->pluck('s.id');
            DB::table('rota_draft_slots')->whereIn('id', $outside)->delete();
            DB::table('rota_drafts')->where('id', $draft->id)->update(['from_date' => $from, 'to_date' => $to, 'duty_ids' => $dutyIds === null ? null : json_encode($dutyIds), 'updated_at' => now()]);

            return ['removed' => $outside->count(), 'added' => self::fill($draft->id, $from, $to, $dutyIds, [(string) $draft->from_date, (string) $draft->to_date, self::draftDuties($draft)])];
        });
    }

    /** Entwurf in den Plan übernehmen. @return int Anzahl übernommener Einteilungen */
    public static function accept(): int
    {
        return DB::transaction(function () {
            $rows = DB::table('rota_draft_slots as s')->join('events_events as e', 'e.id', '=', 's.event_id')->join('people_persons as p', 'p.id', '=', 's.person_id')
                ->whereNull('p.deleted_at')->get(['s.event_id', 's.duty_id', 's.person_id', DB::raw("concat_ws(' ', p.first_name, p.last_name) as name")]);
            $n = 0;
            foreach ($rows as $r) {
                if (DB::table('rota_slots')->where(['event_id' => $r->event_id, 'duty_id' => $r->duty_id, 'person_id' => $r->person_id])->exists()) {
                    continue;
                }
                DB::table('rota_slots')->insert(['id' => (string) Str::uuid7(), 'event_id' => $r->event_id, 'duty_id' => $r->duty_id, 'person_id' => $r->person_id,
                    'assignee_name' => trim($r->name), 'created_at' => now(), 'updated_at' => now()]);
                $n++;
            }
            self::discard();

            return $n;
        });
    }

    public static function discard(): void
    {
        DB::table('rota_drafts')->delete();   // Einteilungen des Entwurfs fallen mit (Fremdschlüssel)
    }

    /**
     * @param  list<string>|null  $only  nur diese Dienste (null = alle)
     * @param  array{0: string, 1: string, 2: list<string>|null}|null  $skip  Zeitraum und Dienste, die schon im Entwurf waren: nicht anfassen
     */
    private static function fill(string $draftId, string $from, string $to, ?array $only = null, ?array $skip = null): int
    {
        $fromTime = $from.' 00:00:00';
        $toTime = $to.' 00:00:00';
        $events = RotaRepo::events($fromTime, $toTime);
        $duties = DB::table('rota_duties')->where('people_needed', '>', 0)->when($only !== null, fn ($q) => $q->whereIn('id', $only))->orderBy('sort_order')->orderBy('name')->get()->keyBy('id');
        $candidates = $duties->map(fn ($d) => RotaRepo::candidates($d->id))->all();

        $names = [];
        foreach ($candidates as $list) {
            foreach ($list as $c) {
                $names[mb_strtolower($c['first'].' '.$c['last'])][$c['id']] = true;
            }
        }
        $absent = [];
        foreach (DB::table('finder_absences')->where('ends_on', '>=', $from)->where('starts_on', '<', $to)->get(['person_id', 'person_name', 'starts_on', 'ends_on']) as $a) {
            foreach ($a->person_id ? [$a->person_id] : array_keys($names[mb_strtolower(trim($a->person_name))] ?? []) as $pid) {
                $absent[$pid][] = [(string) $a->starts_on, (string) $a->ends_on];
            }
        }
        $pref = [];
        foreach (DB::table('rota_preferences')->get() as $p) {
            $pref[$p->duty_id][$p->person_id] = (int) $p->max_per_month;
        }
        $answers = [];
        foreach (DB::table('rota_consensus')->whereIn('event_id', $events->keys())->get(['event_id', 'duty_id', 'person_id', 'answer']) as $c) {
            $answers[$c->event_id][$c->duty_id][$c->person_id] = $c->answer;
        }

        // Bisherige und geplante Einsätze: je Monat und Dienst, je Tag, je Dienst mit Datum (zwölf Monate zurück)
        $month = $day = $did = $win = $prevOcc = [];
        $count = function (string $pid, string $dutyId, string $startsAt) use (&$month, &$day, &$did, &$win, $from, $to) {
            $date = substr($startsAt, 0, 10);
            $month[$pid][$dutyId][substr($date, 0, 7)] = ($month[$pid][$dutyId][substr($date, 0, 7)] ?? 0) + 1;
            $day[$pid][$date] = true;
            $did[$pid][$dutyId][$date] = true;
            if ($date >= $from && $date < $to) {
                $win[$pid][$dutyId] = ($win[$pid][$dutyId] ?? 0) + 1;
            }
        };
        $since = dt($fromTime)->subMonths(12)->format('Y-m-d H:i:s');
        foreach (['rota_slots', 'rota_draft_slots'] as $table) {
            $rows = DB::table("$table as s")->join('events_events as e', 'e.id', '=', 's.event_id')->whereNotNull('s.person_id')->where('e.starts_at', '>=', $since)->get(['s.person_id', 's.duty_id', 'e.starts_at']);
            foreach ($rows as $r) {
                $count($r->person_id, $r->duty_id, (string) $r->starts_at);
                $date = substr((string) $r->starts_at, 0, 10);
                if ($date < $from) {   // letzter Termin des Dienstes vor dem Zeitraum
                    $prevOcc[$r->duty_id] = max($prevOcc[$r->duty_id] ?? '', $date);
                }
            }
        }
        $taken = [];
        foreach (self::draftSlots() as $s) {
            $taken[$s->event_id][$s->duty_id][$s->person_id] = true;
        }

        $added = 0;
        $now = now()->format('Y-m-d H:i:s');
        foreach ($events as $e) {
            $date = substr((string) $e->starts_at, 0, 10);
            $before = $prevOcc;   // vorheriger Termin je Dienst, für «nie zweimal hintereinander»
            foreach ($e->dutyIds as $dutyId) {
                $prevOcc[$dutyId] = $date;
            }
            if ((string) $e->starts_at < $now) {
                continue;
            }
            $planned = $skip && $date >= $skip[0] && $date < $skip[1];
            $open = [];
            foreach ($e->dutyIds as $dutyId) {
                if (! isset($duties[$dutyId]) || ($planned && ($skip[2] === null || in_array($dutyId, $skip[2], true)))) {
                    continue;
                }
                $need = (int) $duties[$dutyId]->people_needed - count($e->slots[$dutyId] ?? []) - count($taken[$e->id][$dutyId] ?? []);
                if ($need > 0 && $candidates[$dutyId]) {
                    $open[$dutyId] = $need;
                }
            }
            // Dienste mit der kleinsten Auswahl zuerst, damit für sie noch jemand frei ist
            uksort($open, fn ($a, $b) => count($candidates[$a]) <=> count($candidates[$b]));
            foreach ($open as $dutyId => $need) {
                $pool = [];
                foreach (array_keys($candidates[$dutyId]) as $pid) {
                    $max = $pref[$dutyId][$pid] ?? null;
                    $answer = $answers[$e->id][$dutyId][$pid] ?? null;
                    if ($answer === 'no' || isset($day[$pid][$date]) || ($max !== null && ($month[$pid][$dutyId][substr($date, 0, 7)] ?? 0) >= $max)) {
                        continue;
                    }
                    if (collect($absent[$pid] ?? [])->contains(fn ($a) => $a[0] <= $date && $a[1] >= $date)) {
                        continue;
                    }
                    // Reihenfolge: nicht «Vielleicht», nicht schon beim vorherigen Termin, im Zeitraum am wenigsten oft, in zwölf Monaten am
                    // wenigsten oft, am längsten nicht dran, «Ja», sonst wechselnd – alles je Dienst
                    $mine = $did[$pid][$dutyId] ?? [];
                    $prev = $before[$dutyId] ?? null;
                    $lastTime = max(['', ...array_filter(array_keys($mine), fn ($d) => $d < $date)]);
                    $pool[$pid] = [$answer === 'maybe' ? 1 : 0, $prev !== null && isset($mine[$prev]) ? 1 : 0, $win[$pid][$dutyId] ?? 0, count($mine), $lastTime,
                        $answer === 'yes' ? 0 : 1, md5($pid.$e->id)];
                }
                uasort($pool, fn ($a, $b) => $a <=> $b);
                foreach (array_slice(array_keys($pool), 0, $need) as $pid) {
                    DB::table('rota_draft_slots')->insert(['id' => (string) Str::uuid7(), 'draft_id' => $draftId, 'event_id' => $e->id, 'duty_id' => $dutyId, 'person_id' => $pid, 'created_at' => now(), 'updated_at' => now()]);
                    $count($pid, $dutyId, (string) $e->starts_at);
                    $added++;
                }
            }
        }

        return $added;
    }
}
