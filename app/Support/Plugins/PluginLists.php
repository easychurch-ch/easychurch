<?php

namespace App\Support\Plugins;

use App\Support\Lists\Column;
use App\Support\Lists\ListDefinition;
use Illuminate\Support\Facades\DB;

/** Liste der installierten Plugins (Systemadministration → Plugins). */
class PluginLists
{
    public static function plugins(): ListDefinition
    {
        return new ListDefinition(
            id: 'admin.plugins',
            permission: ['admin.plugins', 'menu.admin.plugins'],
            source: fn () => DB::table('core_plugins as pl'),
            idSql: 'pl.id',
            defaultSort: 'name',
            rowUrl: fn ($row) => route('admin.plugins.show', $row->__id),
            search: fn ($q, $t) => $q->where(fn ($w) => $w->where('pl.name', 'like', "%{$t}%")->orWhere('pl.id', 'like', "%{$t}%")->orWhere('pl.description', 'like', "%{$t}%")->orWhere('pl.source_repo', 'like', "%{$t}%")),
            exportRoute: 'admin.plugins.export',
            columns: [
                new Column('name', 'admin.plugins.columns.name', 'text', 'pl.name'),
                new Column('id', 'admin.plugins.columns.id', 'text', 'pl.id', defaultVisible: false),
                new Column('version', 'admin.plugins.columns.version', 'text', 'pl.version'),
                new Column('active', 'admin.plugins.columns.active', 'boolean', 'pl.active'),
                new Column('latest', 'admin.plugins.columns.latest', 'text', 'pl.latest_version', defaultVisible: false),
                new Column('source', 'admin.plugins.columns.source', 'select', 'pl.source_type', ['values' => ['git', 'zip'], 'labelPrefix' => 'admin.plugins.sources']),
                new Column('repo', 'admin.plugins.columns.repo', 'text', "concat(coalesce(pl.source_repo, ''), case when pl.source_ref is null then '' else concat(' @ ', pl.source_ref) end)"),
                new Column('scopes', 'admin.plugins.columns.scopes', 'text', "replace(replace(replace(replace(replace(cast(pl.scopes as char), '\", \"', ', '), '\",\"', ', '), '[', ''), ']', ''), '\"', '')", sortable: false),
                new Column('description', 'admin.plugins.columns.description', 'text', 'pl.description', defaultVisible: false, sortable: false),
                new Column('installed', 'admin.plugins.columns.installed', 'timestamp', 'pl.created_at'),
                new Column('updated', 'admin.plugins.columns.updated', 'timestamp', 'pl.updated_at', defaultVisible: false),
            ],
        );
    }
}
