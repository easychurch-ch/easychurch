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
            source: fn () => DB::table('rota_slots as s')->join('events_events as e', 'e.id', '=', 's.event_id')->join('rota_duties as t', 't.id', '=', 's.duty_id')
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

    /** Dienste (Verwaltung): Teams, Termingruppen, direkt zugeteilte Personen, Einteilungen. */
    public static function duties(): ListDefinition
    {
        return new ListDefinition(
            id: 'rota.duties',
            permission: 'rota.write',
            exportRoute: 'rota.duties.export',
            source: fn () => DB::table('rota_duties as d'),
            idSql: 'd.id',
            search: fn (Builder $q, string $t) => $q->where(fn ($w) => $w->where('d.name', 'like', "%{$t}%")->orWhere('d.description', 'like', "%{$t}%")),
            rowUrl: fn ($row) => route('rota.duties.edit', $row->__id),
            defaultSort: 'name',
            columns: [
                new Column('name', 'lists.duties.name', 'text', 'd.name'),
                new Column('teams', 'lists.duties.teams', 'text', "(select group_concat(g.name order by g.name separator ', ') from rota_duty_groups dg join people_groups g on g.id = dg.group_id where dg.duty_id = d.id)", sortable: false),
                new Column('eventGroups', 'lists.duties.eventGroups', 'text', "(select group_concat(eg.name order by eg.name separator ', ') from rota_duty_event_groups x join events_groups eg on eg.id = x.event_group_id where x.duty_id = d.id)", sortable: false),
                new Column('people', 'lists.duties.people', 'number', "(select count(*) from rota_duty_people dp where dp.duty_id = d.id and dp.mode = 'include')"),
                new Column('slots', 'lists.duties.slots', 'number', '(select count(*) from rota_slots s where s.duty_id = d.id)'),
                new Column('description', 'lists.duties.description', 'text', 'd.description', defaultVisible: false),
            ],
        );
    }
}
