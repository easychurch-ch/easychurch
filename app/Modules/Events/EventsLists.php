<?php

namespace App\Modules\Events;

use App\Support\Lists\Column;
use App\Support\Lists\ListDefinition;
use App\Support\Permissions;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Terminliste (Tabelle mit Suche, Filter, Spalten, Ansichten, Export). Unpublizierte Termine sehen nur Berechtigte (events.write). */
class EventsLists
{
    public static function events(): ListDefinition
    {
        return new ListDefinition(
            id: 'events.events',
            permission: [],
            exportRoute: 'events.list.export',
            source: fn () => DB::table('events_events as e')->leftJoin('events_groups as g', 'g.id', '=', 'e.group_id'),
            idSql: 'e.id',
            base: function (Builder $q) {
                if (! Permissions::can(auth()->user(), 'events.write')) {
                    $q->where('e.is_published', 1);
                }
            },
            search: fn (Builder $q, string $t) => $q->where(fn ($w) => $w->where('e.title', 'like', "%{$t}%")->orWhere('e.location', 'like', "%{$t}%")->orWhere('g.name', 'like', "%{$t}%")),
            rowUrl: fn ($row) => Permissions::can(auth()->user(), 'events.write') ? route('events.edit', $row->__id) : null,
            defaultSort: 'startsAt',
            defaultDir: 'desc',
            columns: [
                new Column('title', 'lists.events.title', 'text', 'e.title'),
                new Column('group', 'lists.events.group', 'text', 'g.name'),
                new Column('startsAt', 'lists.events.startsAt', 'timestamp', 'e.starts_at'),
                new Column('endsAt', 'lists.events.endsAt', 'timestamp', 'e.ends_at', defaultVisible: false),
                new Column('allDay', 'lists.events.allDay', 'boolean', 'e.all_day', defaultVisible: false),
                new Column('location', 'lists.events.location', 'text', 'e.location'),
                new Column('published', 'lists.events.published', 'boolean', 'e.is_published', permission: 'events.write'),
                new Column('description', 'lists.events.description', 'text', 'e.description', defaultVisible: false),
            ],
        );
    }
}
