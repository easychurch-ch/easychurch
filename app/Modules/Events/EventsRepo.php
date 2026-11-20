<?php

namespace App\Modules\Events;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Lesende Abfragen Termine (wie Repo::events im Prototyp). */
class EventsRepo
{
    public static function groups(): Collection
    {
        return DB::table('events_groups')->orderBy('sort_order')->orderBy('name')->get();
    }

    /**
     * Termine, die den Zeitraum berühren.
     *
     * @param  array{published?: bool, q?: string, limit?: int}  $opt
     */
    public static function between(\DateTimeInterface $from, \DateTimeInterface $to, array $opt = []): Collection
    {
        $q = DB::table('events_events as e')->leftJoin('events_groups as g', 'g.id', '=', 'e.group_id')
            ->where('e.starts_at', '<', $to->format('Y-m-d H:i:s'))
            ->whereRaw('coalesce(e.ends_at, e.starts_at) >= ?', [$from->format('Y-m-d H:i:s')])
            ->when(! empty($opt['published']), fn ($q) => $q->where('e.is_published', true))
            ->when(! empty($opt['q']), function ($q) use ($opt) {
                $m = '%'.str_replace(['%', '_'], ['\%', '\_'], $opt['q']).'%';
                $q->where(fn ($w) => $w->where('e.title', 'like', $m)->orWhere('e.location', 'like', $m)->orWhere('e.description', 'like', $m)->orWhere('g.name', 'like', $m));
            })
            ->orderBy('e.starts_at')->orderBy('e.id')
            ->select('e.*', 'g.name as group_name', DB::raw("coalesce(g.color, '#777777') as color"));
        if (! empty($opt['limit'])) {
            $q->limit((int) $opt['limit']);
        }

        return $q->get();
    }

    public static function find(string $id): ?object
    {
        return DB::table('events_events as e')->leftJoin('events_groups as g', 'g.id', '=', 'e.group_id')->where('e.id', $id)
            ->first(['e.*', 'g.name as group_name', DB::raw("coalesce(g.color, '#777777') as color")]);
    }

    public static function next(bool $publishedOnly): ?object
    {
        return DB::table('events_events as e')->leftJoin('events_groups as g', 'g.id', '=', 'e.group_id')
            ->where('e.starts_at', '>=', now()->format('Y-m-d H:i:s'))
            ->when($publishedOnly, fn ($q) => $q->where('e.is_published', true))
            ->orderBy('e.starts_at')->first(['e.*', 'g.name as group_name']);
    }
}
