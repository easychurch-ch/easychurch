<?php

namespace App\Modules\Reservations;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Lesende Abfragen Reservationen (wie Repo::resourceGroups/reservations im Prototyp). */
class ReservationsRepo
{
    /** Gruppen mit ihren aktiven Räumen/Materialien; Objekte ohne Gruppe unter „Weitere“. */
    public static function groups(bool $withInactive = false): Collection
    {
        $groups = DB::table('reservations_groups')->orderBy('sort_order')->orderBy('name')->get();
        $items = DB::table('reservations_resources')->when(! $withInactive, fn ($q) => $q->where('is_active', true))
            ->orderBy('sort_order')->orderBy('name')->get();
        $out = $groups->map(function ($g) use ($items) {
            $g->items = $items->where('group_id', $g->id)->values();

            return $g;
        });
        $loose = $items->whereNull('group_id')->values();
        if ($loose->isNotEmpty()) {
            $out->push((object) ['id' => null, 'name' => 'Weitere', 'items' => $loose]);
        }

        return $withInactive ? $out : $out->filter(fn ($g) => $g->items->isNotEmpty())->values();
    }

    public static function resourceCount(): int
    {
        return DB::table('reservations_resources')->where('is_active', true)->count();
    }

    public static function between(\DateTimeInterface $from, \DateTimeInterface $to, ?string $who = null): Collection
    {
        return DB::table('reservations_reservations as r')->join('reservations_resources as s', 's.id', '=', 'r.resource_id')->leftJoin('reservations_groups as g', 'g.id', '=', 's.group_id')
            ->leftJoin('users as cu', 'cu.id', '=', 'r.created_by')
            ->leftJoin('people_groups as fg', 'fg.id', '=', 'r.for_group_id')->leftJoin('people_small_groups as fs', 'fs.id', '=', 'r.for_small_group_id')
            ->where('r.status', '<>', 'rejected')
            ->when($who, fn ($q) => $q->whereRaw(ReservationGroups::whoSql(auth()->user(), $who)))
            ->where('r.starts_at', '<', $to->format('Y-m-d H:i:s'))->where('r.ends_at', '>=', $from->format('Y-m-d H:i:s'))
            ->orderBy('r.starts_at')->orderBy('s.name')->orderBy('r.id')
            ->get(['r.*', 's.name as resource_name', 's.color', 's.floor', 'g.name as group_name', 'cu.name as created_by_name', DB::raw('coalesce(fg.name, fs.name) as for_name')]);
    }

    /** Offene Anfragen (für das Sekretariat). */
    public static function pendingCount(): int
    {
        return DB::table('reservations_reservations')->where('status', 'pending')->where('ends_at', '>=', now())->count();
    }
}
