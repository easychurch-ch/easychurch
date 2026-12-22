<?php

namespace App\Modules\Rota;

use Illuminate\Support\Facades\DB;

/** Lesende Abfragen Dienstplan (wie Repo::rotaMonth/openServices im Prototyp). */
class RotaRepo
{
    /** Termine eines Zeitraums, die im Dienstplan geführt werden, samt Diensten (Standard der Termingruppe, abgewählt/ergänzt) und Einteilungen. */
    public static function events(string $from, string $to, bool $format = false): \Illuminate\Support\Collection
    {
        $events = DB::table('events_events as e')->leftJoin('events_groups as g', 'g.id', '=', 'e.group_id')
            ->where('e.starts_at', '>=', $from)->where('e.starts_at', '<', $to)->orderBy('e.starts_at')
            ->get(['e.id', 'e.title', 'e.starts_at', 'e.ends_at', 'e.all_day', 'e.group_id', 'e.rota_enabled', 'g.has_rota', 'g.name as group_name', 'g.color'])->keyBy('id');
        if ($events->isEmpty()) {
            return $events;
        }
        $defaults = DB::table('rota_duty_event_groups')->get()->groupBy('event_group_id')->map(fn ($r) => $r->pluck('duty_id')->all());
        $mods = DB::table('rota_event_duties')->whereIn('event_id', $events->keys())->get()->groupBy('event_id');
        $slots = DB::table('rota_slots as s')->leftJoin('people_persons as p', 'p.id', '=', 's.person_id')->whereIn('s.event_id', $events->keys())->orderBy('s.created_at')
            ->get(['s.id', 's.event_id', 's.duty_id', 's.person_id', 'p.first_name', 'p.last_name', DB::raw("coalesce(nullif(concat_ws(' ', p.first_name, p.last_name), ''), s.assignee_name) as name")])->groupBy('event_id');
        foreach ($events as $e) {
            $e->slots = [];
            $e->dutyIds = [];
            $withSlots = [];
            foreach ($slots[$e->id] ?? [] as $s) {
                $withSlots[$s->duty_id] = true;
                if ($s->name !== null && $s->name !== '') {
                    $e->slots[$s->duty_id][] = ['id' => $s->id, 'name' => $format && $s->person_id ? self::fmt((string) $s->first_name, (string) $s->last_name) : $s->name, 'person_id' => $s->person_id];
                }
            }
            $ids = array_keys($withSlots);
            if (RotaRepo::enabled($e)) {
                $m = collect($mods[$e->id] ?? [])->pluck('mode', 'duty_id');
                $ids = array_merge($ids, array_diff($defaults[$e->group_id] ?? [], $m->filter(fn ($x) => $x === 'exclude')->keys()->all()), $m->filter(fn ($x) => $x === 'add')->keys()->all());
            }
            $e->dutyIds = array_values(array_unique($ids));
            $e->enabled = RotaRepo::enabled($e);
        }

        return $events->filter(fn ($e) => $e->enabled || $e->dutyIds);
    }

    /** Anzahl Dienste (Anlass × Dienst) ohne Einteilung in den nächsten Tagen. */
    public static function openServices(int $days = 14): int
    {
        $n = 0;
        foreach (self::events(today()->format('Y-m-d H:i:s'), today()->addDays($days)->format('Y-m-d H:i:s')) as $e) {
            foreach ($e->dutyIds as $d) {
                $n += empty($e->slots[$d]) ? 1 : 0;
            }
        }

        return $n;
    }

    /** Alle Dienste in der eingestellten Reihenfolge. */
    public static function duties(): \Illuminate\Support\Collection
    {
        return DB::table('rota_duties')->orderBy('sort_order')->orderBy('name')->get();
    }

    /** Öffentlicher Dienstplan: Anlässe mit Diensten ab heute, ein Jahr voraus. Was gestern oder früher war, fehlt. @return array<string, object> */
    public static function upcoming(): array
    {
        return self::events(today()->format('Y-m-d H:i:s'), today()->addYear()->format('Y-m-d H:i:s'))->filter(fn ($e) => $e->dutyIds)->all();
    }

    /** Der nächste Anlass: der erste, der noch nicht vorbei ist. Ohne Ende gilt ein Anlass bis zum Ende des Tages. @param array<string, object> $events */
    public static function nextId(array $events): ?string
    {
        foreach ($events as $e) {
            $end = $e->ends_at && ! $e->all_day ? dt($e->ends_at) : dt($e->ends_at ?? $e->starts_at)->endOfDay();
            if ($end->isFuture()) {
                return $e->id;
            }
        }

        return null;
    }

    /** @return array{0: \Illuminate\Support\Collection, 1: array<string, object>} [Dienste, Anlässe mit Diensten (dutyIds) und Einteilungen je Dienst (slots)] */
    public static function month(\DateTimeInterface $month, bool $format = false): array
    {
        $start = $month->format('Y-m-01 00:00:00');

        return [self::duties(), self::events($start, dt($start)->addMonth()->format('Y-m-d H:i:s'), $format)->all()];
    }

    /** Einstellungen der angemeldeten Person für den Dienstplan (mit Vorgaben). @return array{default_view: string, name_format: string, person_sort: string} */
    public static function prefs(?int $userId = null): array
    {
        $userId ??= auth()->id();
        $saved = $userId ? (array) \App\Support\Settings::get('rota', 'user.'.$userId, []) : [];

        return $saved + ['default_view' => 'public', 'name_format' => 'full', 'person_sort' => 'first'];
    }

    /** Startansicht der Person für «Dienstplan» (Portal und Menü): Abfrage-Parameter oder leer für die öffentliche Ansicht. @return array<string, string> */
    public static function startParams(): array
    {
        if (! auth()->check()) {
            return [];
        }
        $v = self::prefs()['default_view'];
        if ($v === 'public' || (in_array($v, ['edit', 'overview'], true) && ! \Illuminate\Support\Facades\Gate::allows('rota.write'))) {
            return [];
        }

        return ['view' => $v];
    }

    /** Namensformat der Einstellungen: full «Anna Muster», short «Anna M.», initial «A. Muster». */
    public static function fmt(string $first, string $last): string
    {
        $first = trim($first);
        $last = trim($last);

        return match (self::prefs()['name_format']) {
            'short' => trim($first.' '.($last !== '' ? mb_substr($last, 0, 1).'.' : '')),
            'initial' => trim(($first !== '' ? mb_substr($first, 0, 1).'. ' : '').$last),
            default => trim("{$first} {$last}"),
        };
    }

    /**
     * Wer für einen Dienst vorgesehen ist: Mitglieder der zugeteilten Teams (samt Untergruppen) plus direkt ergänzte Personen, ohne Ausgeschlossene.
     *
     * @return array<string, array{id: string, name: string, team: ?string, leader: bool}>
     */
    public static function candidates(string $dutyId): array
    {
        $out = [];
        $groups = DB::table('rota_duty_groups as dg')->join('people_groups as g', 'g.id', '=', 'dg.group_id')->where('dg.duty_id', $dutyId)->get(['g.id', 'g.name']);
        foreach ($groups as $g) {
            $ids = [$g->id, ...\App\Http\Controllers\People\GroupController::descendants($g->id)];
            $rows = DB::table('people_group_members as m')->join('people_persons as p', 'p.id', '=', 'm.person_id')->whereIn('m.group_id', $ids)->whereNull('p.deleted_at')
                ->get(['p.id', 'p.first_name', 'p.last_name', 'm.role']);
            foreach ($rows as $r) {
                $out[$r->id] ??= ['id' => $r->id, 'name' => self::fmt((string) $r->first_name, (string) $r->last_name), 'last' => (string) $r->last_name, 'first' => (string) $r->first_name, 'team' => $g->name, 'leader' => $r->role === 'leader'];
            }
        }
        $direct = DB::table('rota_duty_people as dp')->join('people_persons as p', 'p.id', '=', 'dp.person_id')->where('dp.duty_id', $dutyId)->whereNull('p.deleted_at')
            ->get(['p.id', 'p.first_name', 'p.last_name', 'dp.mode']);
        foreach ($direct as $r) {
            if ($r->mode === 'exclude') {
                unset($out[$r->id]);
            } else {
                $out[$r->id] ??= ['id' => $r->id, 'name' => self::fmt((string) $r->first_name, (string) $r->last_name), 'last' => (string) $r->last_name, 'first' => (string) $r->first_name, 'team' => null, 'leader' => false];
            }
        }
        $byLast = self::prefs()['person_sort'] === 'last';
        uasort($out, fn ($a, $b) => $byLast ? strcasecmp($a['last'].' '.$a['first'], $b['last'].' '.$b['first']) : strcasecmp($a['first'].' '.$a['last'], $b['first'].' '.$b['last']));

        return $out;
    }

    /** Zuteilbare Teams eines Dienstes mit ihren (nicht ausgeschlossenen) Mitgliedern. @return list<array{id: string, name: string, members: list<string>}> */
    public static function dutyTeams(string $dutyId): array
    {
        $cand = self::candidates($dutyId);
        $teams = [];
        foreach (DB::table('rota_duty_groups as dg')->join('people_groups as g', 'g.id', '=', 'dg.group_id')->where('dg.duty_id', $dutyId)->orderBy('g.name')->get(['g.id', 'g.name']) as $g) {
            $ids = [$g->id, ...\App\Http\Controllers\People\GroupController::descendants($g->id)];
            $members = DB::table('people_group_members')->whereIn('group_id', $ids)->pluck('person_id')->unique()->filter(fn ($p) => isset($cand[$p]))->values()->all();
            $teams[] = ['id' => $g->id, 'name' => $g->name, 'members' => $members];
        }

        return $teams;
    }

    /**
     * Dienste eines Termins: Standard der Termingruppe (rota_duty_event_groups), minus abgewählte, plus ad hoc ergänzte, plus Dienste mit bestehenden Einteilungen.
     * Nur wenn der Termin im Dienstplan geführt wird (events.rota_enabled, sonst Standard der Termingruppe).
     *
     * @return list<string> Dienst-IDs
     */
    public static function eventDuties(string $eventId): array
    {
        $e = DB::table('events_events as e')->leftJoin('events_groups as g', 'g.id', '=', 'e.group_id')->where('e.id', $eventId)->first(['e.id', 'e.group_id', 'e.rota_enabled', 'g.has_rota']);
        if (! $e) {
            return [];
        }
        $ids = DB::table('rota_slots')->where('event_id', $eventId)->pluck('duty_id')->all();
        if (self::enabled($e)) {
            $default = $e->group_id ? DB::table('rota_duty_event_groups')->where('event_group_id', $e->group_id)->pluck('duty_id')->all() : [];
            $mods = DB::table('rota_event_duties')->where('event_id', $eventId)->pluck('mode', 'duty_id')->all();
            $ids = array_merge($ids, array_diff($default, array_keys(array_filter($mods, fn ($m) => $m === 'exclude'))), array_keys(array_filter($mods, fn ($m) => $m === 'add')));
        }

        return array_values(array_unique($ids));
    }

    /** Wird der Termin im Dienstplan geführt? Termin-Einstellung geht vor dem Standard der Termingruppe. */
    public static function enabled(object $event): bool
    {
        return $event->rota_enabled !== null ? (bool) $event->rota_enabled : (bool) ($event->has_rota ?? false);
    }

    /** Namen, unter denen die angemeldete Person im Dienstplan stehen kann. */
    public static function myNames(): array
    {
        $u = auth()->user();
        if (! $u) {
            return [];
        }
        $names = [trim((string) $u->name)];
        if ($p = DB::table('people_persons')->where('user_id', $u->id)->first(['first_name', 'last_name'])) {
            $names[] = trim("{$p->first_name} {$p->last_name}");
        }

        return array_values(array_unique(array_filter($names)));
    }
}
