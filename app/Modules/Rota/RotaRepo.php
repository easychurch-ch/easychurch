<?php

namespace App\Modules\Rota;

use Illuminate\Support\Facades\DB;

/** Lesende Abfragen Dienstplan (wie Repo::rotaMonth/openServices im Prototyp). */
class RotaRepo
{
    /** Anzahl Dienste (Anlass × Team) ohne Einteilung in den nächsten Tagen. */
    public static function openServices(int $days = 14): int
    {
        return (int) DB::table('events_events as e')->join('events_groups as g', fn ($j) => $j->on('g.id', '=', 'e.group_id')->where('g.has_rota', true))
            ->crossJoin('rota_teams as t')
            ->where('e.starts_at', '>=', today()->format('Y-m-d H:i:s'))->where('e.starts_at', '<', today()->addDays($days)->format('Y-m-d H:i:s'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('rota_slots as s')->whereColumn('s.event_id', 'e.id')->whereColumn('s.team_id', 't.id'))
            ->count();
    }

    /** @return array{0: \Illuminate\Support\Collection, 1: array<string, object>} [Teams, Anlässe mit Einteilungen je Team] */
    public static function month(\DateTimeInterface $month): array
    {
        $teams = DB::table('rota_teams')->orderBy('sort_order')->orderBy('name')->get();
        $start = $month->format('Y-m-01 00:00:00');
        $events = DB::table('events_events as e')->join('events_groups as g', fn ($j) => $j->on('g.id', '=', 'e.group_id')->where('g.has_rota', true))
            ->where('e.starts_at', '>=', $start)->where('e.starts_at', '<', dt($start)->addMonth()->format('Y-m-d H:i:s'))
            ->orderBy('e.starts_at')->get(['e.id', 'e.title', 'e.starts_at'])->keyBy('id');
        foreach ($events as $e) {
            $e->slots = [];
        }
        if ($events->isNotEmpty()) {
            $rows = DB::table('rota_slots as s')->leftJoin('people_persons as p', 'p.id', '=', 's.person_id')->whereIn('s.event_id', $events->keys())->orderBy('s.created_at')
                ->get(['s.id', 's.event_id', 's.team_id', DB::raw("coalesce(nullif(concat_ws(' ', p.first_name, p.last_name), ''), s.assignee_name) as name")]);
            foreach ($rows as $s) {
                if ($s->name !== null && $s->name !== '') {
                    $slots = $events[$s->event_id]->slots;
                    $slots[$s->team_id][] = ['id' => $s->id, 'name' => $s->name];
                    $events[$s->event_id]->slots = $slots;
                }
            }
        }

        return [$teams, $events->all()];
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

    /** Name gekürzt: «Anna Muster» → «Anna M.» */
    public static function short(string $n): string
    {
        $parts = preg_split('/\s+/', trim($n));

        return $parts[0].(isset($parts[1]) ? ' '.mb_substr(end($parts), 0, 1).'.' : '');
    }
}
