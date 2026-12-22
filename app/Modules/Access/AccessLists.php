<?php

namespace App\Modules\Access;

use App\Support\Lists\Column;
use App\Support\Lists\ListDefinition;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Liste der Schliessgruppen (Administration → Infrastruktur). */
class AccessLists
{
    public static function groups(): ListDefinition
    {
        $l = 'lists.access.';
        $teams = "(select group_concat(coalesce(g.name, x.group_name) order by coalesce(g.name, x.group_name) separator ', ') from access_group_grants x left join people_groups g on g.id = x.group_id where x.access_group_id = a.id)";

        return new ListDefinition(
            id: 'access.groups',
            permission: ['reservations.resources', 'menu.admin.access-groups'],
            exportRoute: 'admin.access-groups.export',
            source: fn () => DB::table('access_groups as a'),
            idSql: 'a.id',
            search: fn (Builder $q, string $t) => $q->where(fn ($w) => $w->where('a.name', 'like', "%{$t}%")->orWhere('a.description', 'like', "%{$t}%")->orWhereRaw("{$teams} like ?", ["%{$t}%"])),
            defaultSort: 'name',
            rowUrl: fn ($row) => route('admin.access-groups.show', $row->__id),
            columns: [
                new Column('name', $l.'name', 'text', 'a.name'),
                new Column('teams', $l.'teams', 'text', $teams),
                new Column('teamCount', $l.'teamCount', 'number', '(select count(*) from access_group_grants x where x.access_group_id = a.id)', defaultVisible: false),
                new Column('description', $l.'description', 'text', 'a.description'),
                new Column('open', $l.'open', 'boolean', 'exists (select 1 from access_group_grants x where x.access_group_id = a.id and x.group_id is null)'),
            ],
        );
    }
}
