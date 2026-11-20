<?php

namespace App\Modules\Rota;

use App\Support\Lists\Column;
use App\Support\Lists\ListDefinition;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Dienstplan als Liste: eine Zeile pro Einteilung. Namen nur mit rota.names. */
class RotaLists
{
    private const PERSON = "coalesce(nullif(concat_ws(' ', p.first_name, p.last_name), ''), s.assignee_name)";

    public static function rota(): ListDefinition
    {
        return new ListDefinition(
            id: 'rota.rota',
            permission: [],
            exportRoute: 'rota.list.export',
            source: fn () => DB::table('rota_slots as s')->join('events_events as e', 'e.id', '=', 's.event_id')->join('rota_teams as t', 't.id', '=', 's.team_id')
                ->leftJoin('events_groups as g', 'g.id', '=', 'e.group_id')->leftJoin('people_persons as p', 'p.id', '=', 's.person_id'),
            idSql: 's.id',
            search: fn (Builder $q, string $t) => $q->where(fn ($w) => $w->where('e.title', 'like', "%{$t}%")->orWhere('t.name', 'like', "%{$t}%")
                ->orWhereRaw(self::PERSON.' like ?', ["%{$t}%"])),
            defaultSort: 'startsAt',
            defaultDir: 'desc',
            columns: [
                new Column('startsAt', 'lists.rota.startsAt', 'timestamp', 'e.starts_at'),
                new Column('event', 'lists.rota.event', 'text', 'e.title'),
                new Column('group', 'lists.rota.group', 'text', 'g.name', defaultVisible: false),
                new Column('team', 'lists.rota.team', 'text', 't.name'),
                new Column('person', 'lists.rota.person', 'text', self::PERSON, permission: 'rota.names'),
            ],
        );
    }
}
