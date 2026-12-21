<?php

namespace App\Modules\Rota;

use App\Models\User;
use App\Support\Audit;
use App\Support\MailSettings;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Dienstbörse: Wer an einem eigenen Dienst nicht kann, sucht Ersatz. Angefragt werden alle Personen des Dienstes, die an diesem Tag
 * verfügbar sind (nicht abwesend, nicht «Nein», kein anderer Dienst, Dienst nicht pausiert) und ein Konto haben.
 * Wer zuerst übernimmt, steht sofort im Plan – wahlweise mit Abtauschen: Dafür übernimmt die anfragende Person einen Dienst der
 * anderen (gleicher Dienst, nur an Terminen, die sie bei der Anfrage freigegeben hat). Alles geschieht in der App; die Mails
 * informieren nur und führen mit einem Link dorthin.
 *
 * Eine offene Anfrage gilt nur, solange die Person noch eingeteilt ist und der Termin nicht vorbei ist (siehe open()).
 */
class RotaSwaps
{
    /** Person des Kontos. */
    public static function personOf(User $user): ?object
    {
        return DB::table('people_persons')->where('user_id', $user->id)->whereNull('deleted_at')->first(['id', 'first_name', 'last_name']);
    }

    private static function base(): \Illuminate\Database\Query\Builder
    {
        return DB::table('rota_swaps as w')->join('events_events as e', 'e.id', '=', 'w.event_id')->join('rota_duties as d', 'd.id', '=', 'w.duty_id')
            ->join('people_persons as p', 'p.id', '=', 'w.person_id')->leftJoin('people_persons as t', 't.id', '=', 'w.taken_by')->leftJoin('events_events as x', 'x.id', '=', 'w.swapped_event_id')
            ->select(['w.*', 'e.title', 'e.starts_at', 'd.name as duty', 'x.starts_at as swapped_starts_at', 'x.title as swapped_title',
                DB::raw("trim(concat_ws(' ', p.first_name, p.last_name)) as person"), DB::raw("trim(concat_ws(' ', t.first_name, t.last_name)) as taker")]);
    }

    /** Offene, noch gültige Anfragen. */
    private static function open(): \Illuminate\Database\Query\Builder
    {
        return self::base()->join('rota_slots as s', fn ($j) => $j->on('s.id', '=', 'w.slot_id')->on('s.person_id', '=', 'w.person_id'))
            ->where('w.status', 'open')->where('e.starts_at', '>', now())->orderBy('e.starts_at');
    }

    public static function find(string $id): ?object
    {
        return self::base()->where('w.id', $id)->first();
    }

    /** Offene Anfragen an die Person, mit ihrer bisherigen Antwort (answer). */
    public static function forPerson(string $personId): Collection
    {
        return self::open()->join('rota_swap_people as r', 'r.swap_id', '=', 'w.id')->where('r.person_id', $personId)->addSelect('r.answer')->get();
    }

    /** Eigene offene Anfragen, mit Anzahl Angefragter (asked) und Absagen (declined). */
    public static function byPerson(string $personId): Collection
    {
        return self::withCounts(self::open()->where('w.person_id', $personId)->get());
    }

    public static function allOpen(): Collection
    {
        return self::withCounts(self::open()->get());
    }

    /** Erledigte Anfragen der letzten 30 Tage (für die Person: eigene und an sie gerichtete; null = alle). */
    public static function done(?string $personId): Collection
    {
        return self::base()->whereIn('w.status', ['taken', 'swapped'])->where('w.closed_at', '>=', now()->subDays(30))
            ->when($personId, fn ($q) => $q->where(fn ($o) => $o->where('w.person_id', $personId)
                ->orWhereExists(fn ($r) => $r->from('rota_swap_people as r')->whereColumn('r.swap_id', 'w.id')->where('r.person_id', $personId))))
            ->orderByDesc('w.closed_at')->limit(30)->get();
    }

    private static function withCounts(Collection $rows): Collection
    {
        $n = DB::table('rota_swap_people')->whereIn('swap_id', $rows->pluck('id'))->groupBy('swap_id')
            ->selectRaw("swap_id, count(*) as asked, sum(case when answer = 'no' then 1 else 0 end) as declined")->get()->keyBy('swap_id');

        return $rows->each(function ($r) use ($n) {
            $r->asked = (int) ($n[$r->id]->asked ?? 0);
            $r->declined = (int) ($n[$r->id]->declined ?? 0);
        });
    }

    /** Ampel: Anfragen, die auf eine Antwort der Person warten. */
    public static function pendingCount(User $user): int
    {
        $me = self::personOf($user);

        return $me ? self::forPerson($me->id)->whereNull('answer')->count() : 0;
    }

    /** Ampel: eigene Anfragen, bei denen niemand (mehr) kann. */
    public static function deadCount(User $user): int
    {
        $me = self::personOf($user);

        return $me ? self::byPerson($me->id)->filter(fn ($r) => $r->declined >= $r->asked)->count() : 0;
    }

    /** Künftige Einteilung der Person (für «Ersatz suchen»), sonst null. */
    public static function ownSlot(string $slotId, string $personId): ?object
    {
        return DB::table('rota_slots as s')->join('events_events as e', 'e.id', '=', 's.event_id')->join('rota_duties as d', 'd.id', '=', 's.duty_id')
            ->where('s.id', $slotId)->where('s.person_id', $personId)->where('e.starts_at', '>', now())
            ->first(['s.id', 's.event_id', 's.duty_id', 'e.title', 'e.starts_at', 'd.name as duty']);
    }

    /** Offene Anfrage zu einer Einteilung? @return array<string, string> Einteilung => Anfrage */
    public static function openBySlot(string $personId): array
    {
        return self::open()->where('w.person_id', $personId)->pluck('w.id', 'w.slot_id')->all();
    }

    /**
     * Prüft, ob Personen an einem Tag frei sind: nicht abwesend, kein anderer Dienst, nicht «Nein» für diesen Dienst.
     *
     * @param  array<string, string>  $people  Personen-ID => voller Name (Abwesenheiten ohne Verknüpfung gelten über den Namen)
     * @return \Closure(string $personId, string $eventId, string $startsAt): bool
     */
    private static function freeCheck(array $people, string $dutyId, string $fromDate, string $toDate): \Closure
    {
        $byName = [];
        foreach ($people as $id => $name) {
            $byName[mb_strtolower($name)][] = $id;
        }
        $absent = [];
        foreach (DB::table('finder_absences')->where('ends_on', '>=', $fromDate)->where('starts_on', '<=', $toDate)->get(['person_id', 'person_name', 'starts_on', 'ends_on']) as $a) {
            foreach ($a->person_id ? [$a->person_id] : ($byName[mb_strtolower(trim((string) $a->person_name))] ?? []) as $pid) {
                $absent[$pid][] = [substr((string) $a->starts_on, 0, 10), substr((string) $a->ends_on, 0, 10)];
            }
        }
        $busy = [];
        foreach (DB::table('rota_slots as s')->join('events_events as e', 'e.id', '=', 's.event_id')->whereIn('s.person_id', array_keys($people))
            ->where('e.starts_at', '>=', $fromDate.' 00:00:00')->where('e.starts_at', '<=', $toDate.' 23:59:59')->get(['s.person_id', 'e.starts_at']) as $s) {
            $busy[$s->person_id][substr((string) $s->starts_at, 0, 10)] = true;
        }
        $no = [];
        foreach (DB::table('rota_consensus')->where('duty_id', $dutyId)->where('answer', 'no')->whereIn('person_id', array_keys($people))->get(['person_id', 'event_id']) as $c) {
            $no[$c->person_id][$c->event_id] = true;
        }

        return function (string $pid, string $eventId, string $startsAt) use ($absent, $busy, $no): bool {
            $date = substr($startsAt, 0, 10);

            return ! isset($busy[$pid][$date]) && ! isset($no[$pid][$eventId])
                && ! collect($absent[$pid] ?? [])->contains(fn ($a) => $a[0] <= $date && $a[1] >= $date);
        };
    }

    /**
     * Wer für einen Dienst angefragt wird.
     *
     * @return array{ask: array<string, string>, noAccount: array<string, string>} Personen-ID => Name; noAccount = verfügbar, aber ohne Konto
     */
    public static function recipients(object $slot, string $askerId): array
    {
        $people = collect(RotaRepo::candidates($slot->duty_id))->except($askerId)->map(fn ($c) => trim($c['first'].' '.$c['last']))->all();
        $date = substr((string) $slot->starts_at, 0, 10);
        $free = self::freeCheck($people, $slot->duty_id, $date, $date);
        $paused = DB::table('rota_preferences')->where('duty_id', $slot->duty_id)->where('max_per_month', 0)->pluck('person_id')->flip();
        $people = array_filter($people, fn ($name, $id) => ! isset($paused[$id]) && $free((string) $id, $slot->event_id, (string) $slot->starts_at), ARRAY_FILTER_USE_BOTH);
        $accounts = DB::table('people_persons as p')->join('users as u', 'u.id', '=', 'p.user_id')->whereNull('u.locked_at')->whereIn('p.id', array_keys($people))->pluck('p.id')->flip()->all();

        return ['ask' => array_intersect_key($people, $accounts), 'noAccount' => array_diff_key($people, $accounts)];
    }

    /**
     * Künftige Einteilungen anderer im gleichen Dienst, für die die Person einspringen könnte.
     *
     * @param  list<string>  $ownerIds  nur Einteilungen dieser Personen
     * @param  list<string>|null  $eventIds  nur diese Termine (null = alle)
     */
    public static function swapSlots(string $askerId, string $askerName, string $dutyId, string $notEventId, array $ownerIds, ?array $eventIds = null): Collection
    {
        $rows = DB::table('rota_slots as s')->join('events_events as e', 'e.id', '=', 's.event_id')->where('s.duty_id', $dutyId)->whereIn('s.person_id', $ownerIds)
            ->where('s.event_id', '<>', $notEventId)->where('e.starts_at', '>', now())->when($eventIds !== null, fn ($q) => $q->whereIn('s.event_id', $eventIds))
            ->orderBy('e.starts_at')->get(['s.id', 's.event_id', 's.person_id', 'e.title', 'e.starts_at']);
        if ($rows->isEmpty()) {
            return $rows;
        }
        $free = self::freeCheck([$askerId => $askerName], $dutyId, substr((string) $rows->first()->starts_at, 0, 10), substr((string) $rows->last()->starts_at, 0, 10));

        return $rows->filter(fn ($r) => $free($askerId, $r->event_id, (string) $r->starts_at))->values();
    }

    /** Dienste, die die angefragte Person bei dieser Anfrage zum Abtauschen anbieten kann. */
    public static function offers(object $swap, string $personId): Collection
    {
        if ($swap->swap_event_ids === null) {
            return collect();
        }

        return self::swapSlots($swap->person_id, $swap->person, $swap->duty_id, $swap->event_id, [$personId], (array) json_decode((string) $swap->swap_event_ids, true));
    }

    /**
     * Anfrage starten und das Team per Mail informieren.
     *
     * @param  list<string>|null  $swapEventIds  Termine zum Abtauschen (null = nur Übernehmen)
     * @return array{ok: bool, message: string}
     */
    public static function ask(object $me, string $slotId, ?string $note, ?array $swapEventIds): array
    {
        $result = DB::transaction(function () use ($me, $slotId, $note, $swapEventIds) {
            DB::table('rota_slots')->where('id', $slotId)->lockForUpdate()->first();   // Doppelklick: nur eine Anfrage
            $slot = self::ownSlot($slotId, $me->id);
            if (! $slot) {
                return 'Du bist für diesen Dienst nicht mehr eingeteilt.';
            }
            if (self::open()->where('w.slot_id', $slotId)->exists()) {
                return 'Für diesen Dienst läuft schon eine Anfrage.';
            }
            $ask = array_keys(self::recipients($slot, $me->id)['ask']);
            if (! $ask) {
                return 'Im Moment ist niemand aus dem Team verfügbar. Bitte melde dich bei der Person, die den Dienstplan macht.';
            }
            if ($swapEventIds !== null) {   // nur Termine, die wirklich in Frage kommen
                $possible = self::swapSlots($me->id, trim("{$me->first_name} {$me->last_name}"), $slot->duty_id, $slot->event_id, $ask)->pluck('event_id')->unique();
                $swapEventIds = $possible->intersect($swapEventIds)->values()->all() ?: null;
            }
            $id = (string) Str::uuid7();
            DB::table('rota_swaps')->insert(['id' => $id, 'slot_id' => $slotId, 'event_id' => $slot->event_id, 'duty_id' => $slot->duty_id, 'person_id' => $me->id, 'note' => $note ?: null,
                'swap_event_ids' => $swapEventIds === null ? null : json_encode($swapEventIds), 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('rota_swap_people')->insert(array_map(fn ($p) => ['swap_id' => $id, 'person_id' => $p], $ask));
            Audit::log('rota_swap', $id, 'created', ['recipients' => ['from' => null, 'to' => count($ask)]]);

            return (object) ['id' => $id, 'count' => count($ask)];
        });
        if (is_string($result)) {
            return ['ok' => false, 'message' => $result];
        }
        $swap = self::find($result->id);
        $first = $me->first_name ?: $swap->person;
        $body = 'Am '.self::when($swap)." kann ich leider nicht. Ich bin dort für «{$swap->duty}» eingeteilt.\n"
            .($swap->swap_event_ids !== null ? 'Kann jemand übernehmen oder möchte jemand abtauschen?' : 'Kann jemand übernehmen?')
            .($swap->note ? "\n\n«{$swap->note}»" : '')
            ."\n\nHier antworten:\n".route('rota.swaps')."\n\nLiebe Grüsse\n{$first}";
        self::mail($swap->id, null, "Ersatz gesucht: {$swap->duty}, ".date_short($swap->starts_at), $body);

        return ['ok' => true, 'message' => $result->count === 1 ? 'Anfrage gestartet: 1 Person ist angefragt.' : "Anfrage gestartet: {$result->count} Personen sind angefragt."];
    }

    /**
     * Dienst übernehmen, mit $offerSlotId im Tausch gegen einen eigenen. Wer zuerst kommt, bekommt ihn.
     *
     * @return array{ok: bool, message: string}
     */
    public static function take(object $me, string $swapId, ?string $offerSlotId): array
    {
        $name = trim("{$me->first_name} {$me->last_name}");
        $error = DB::transaction(function () use ($me, $name, $swapId, $offerSlotId) {
            DB::table('rota_swaps')->where('id', $swapId)->lockForUpdate()->first();
            $swap = self::find($swapId);
            if ($swap->status === 'taken' || $swap->status === 'swapped') {
                return $swap->taken_by === $me->id ? 'Du hast diesen Dienst schon übernommen.' : 'Jemand war schneller: '.($swap->taker ?: 'Eine andere Person').' hat den Dienst schon übernommen. Danke trotzdem!';
            }
            DB::table('rota_slots')->whereIn('id', array_filter([$swap->slot_id, $offerSlotId]))->orderBy('id')->lockForUpdate()->get();
            if (! self::open()->where('w.id', $swapId)->exists()) {
                return 'Diese Anfrage gilt nicht mehr.';
            }
            $date = substr((string) $swap->starts_at, 0, 10);
            if (DB::table('rota_slots as s')->join('events_events as e', 'e.id', '=', 's.event_id')->where('s.person_id', $me->id)
                ->where('e.starts_at', '>=', $date.' 00:00:00')->where('e.starts_at', '<=', $date.' 23:59:59')->exists()) {
                return 'Du hast an diesem Tag schon einen Dienst.';
            }
            $offer = null;
            if ($offerSlotId !== null && ! ($offer = self::offers($swap, $me->id)->firstWhere('id', $offerSlotId))) {
                return 'Dieser Dienst lässt sich nicht mehr abtauschen. Bitte wähle einen anderen.';
            }
            DB::table('rota_slots')->where('id', $swap->slot_id)->update(['person_id' => $me->id, 'assignee_name' => $name, 'updated_at' => now()]);
            Audit::log('rota_slot', $swap->slot_id, 'swapped', ['name' => ['from' => $swap->person, 'to' => $name]]);
            if ($offer) {
                DB::table('rota_slots')->where('id', $offer->id)->update(['person_id' => $swap->person_id, 'assignee_name' => $swap->person, 'updated_at' => now()]);
                Audit::log('rota_slot', $offer->id, 'swapped', ['name' => ['from' => $name, 'to' => $swap->person]]);
            }
            DB::table('rota_swaps')->where('id', $swapId)->update(['status' => $offer ? 'swapped' : 'taken', 'taken_by' => $me->id, 'swapped_event_id' => $offer?->event_id, 'closed_at' => now(), 'updated_at' => now()]);
            DB::table('rota_swap_people')->where(['swap_id' => $swapId, 'person_id' => $me->id])->update(['answer' => null]);

            return null;
        }, 3);
        if ($error !== null) {
            return ['ok' => false, 'message' => $error];
        }
        $swap = self::find($swapId);
        $back = $swap->status === 'swapped' ? "\nDafür übernimmt {$swap->person} den Dienst am ".date_short($swap->swapped_starts_at).', '.dt($swap->swapped_starts_at)->format('H:i')." ({$swap->swapped_title})." : '';
        $body = "{$name} übernimmt den Dienst «{$swap->duty}» von {$swap->person} am ".self::when($swap).".{$back}\n\n"
            ."Die Anfrage ist damit erledigt, der Dienstplan ist angepasst.\n".route('rota.swaps')."\n\nDanke fürs Mithelfen!";
        self::mail($swapId, $swap->person_id, "Erledigt: {$swap->duty}, ".date_short($swap->starts_at).' ist übernommen', $body);

        return ['ok' => true, 'message' => 'Danke! Du bist jetzt am '.date_short($swap->starts_at)." für «{$swap->duty}» eingeteilt."
            .($back ? " Deinen Dienst am ".date_short($swap->swapped_starts_at)." übernimmt {$swap->person}." : '')];
    }

    /** «Kann nicht» – die Anfrage bleibt sichtbar, man kann es sich anders überlegen. Sagt die letzte Person ab, erfährt es die anfragende. */
    public static function decline(object $me, string $swapId): void
    {
        $changed = DB::table('rota_swap_people')->where(['swap_id' => $swapId, 'person_id' => $me->id])->whereNull('answer')->update(['answer' => 'no']);
        $swap = self::open()->where('w.id', $swapId)->first();
        if (! $changed || ! $swap || DB::table('rota_swap_people')->where('swap_id', $swapId)->whereNull('answer')->exists()) {
            return;
        }
        self::mail(null, $swap->person_id, "Kein Ersatz gefunden: {$swap->duty}, ".date_short($swap->starts_at),
            'Für deinen Dienst «'.$swap->duty.'» am '.self::when($swap)." haben leider alle Angefragten abgesagt. Du bist weiterhin eingeteilt.\n\n"
            ."Bitte melde dich bei der Person, die den Dienstplan macht.\n".route('rota.swaps'));
    }

    /** Anfrage zurückziehen: Die Einteilung bleibt, wie sie ist. */
    public static function cancel(string $swapId): bool
    {
        $ok = (bool) DB::table('rota_swaps')->where('id', $swapId)->where('status', 'open')->update(['status' => 'cancelled', 'closed_at' => now(), 'updated_at' => now()]);
        if ($ok) {
            Audit::log('rota_swap', $swapId, 'cancelled');
        }

        return $ok;
    }

    /** «Sonntag, 27. Dezember 2026, 09:30 (Gottesdienst)» */
    private static function when(object $swap): string
    {
        return date_long($swap->starts_at).', '.dt($swap->starts_at)->format('H:i')." ({$swap->title})";
    }

    /** Kurze Mail an alle Angefragten der Anfrage und/oder eine weitere Person, je einzeln; verschickt nach der Antwort an den Browser. */
    private static function mail(?string $swapId, ?string $alsoPersonId, string $subject, string $body): void
    {
        if (! MailSettings::configured()) {
            return;
        }
        $ids = $swapId ? DB::table('rota_swap_people')->where('swap_id', $swapId)->pluck('person_id')->all() : [];
        $to = DB::table('people_persons as p')->join('users as u', 'u.id', '=', 'p.user_id')->whereIn('p.id', array_filter([...$ids, $alsoPersonId]))
            ->whereNull('u.locked_at')->whereNotNull('u.email')->get(['u.name', 'u.email', 'p.first_name']);
        defer(function () use ($to, $subject, $body) {
            foreach ($to as $r) {
                try {
                    Mail::raw('Hallo '.($r->first_name ?: $r->name)."\n\n".$body, fn ($m) => $m->to($r->email)->subject($subject));
                } catch (\Throwable $e) {
                    report($e);   // Mail nicht zustellbar: die Anfrage steht trotzdem in der Dienstbörse
                }
            }
        });
    }
}
