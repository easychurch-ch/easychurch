<?php

namespace App\Modules\Portal;

use App\Support\Lists\Column;
use App\Support\Lists\ListDefinition;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Infoseiten (Markdown) des Portals; Sichtbarkeit und Darstellung der Seiten/Links. */
class PortalLists
{
    public const VISIBILITY = ['public', 'community', 'staff'];

    public static function pages(): ListDefinition
    {
        return new ListDefinition(
            id: 'portal.pages',
            permission: 'portal.pages.manage',
            source: fn () => DB::table('portal_pages as p'),
            idSql: 'p.id',
            search: fn (Builder $q, string $t) => $q->where(fn ($w) => $w->where('p.title', 'like', "%{$t}%")->orWhere('p.slug', 'like', "%{$t}%")),
            rowUrl: fn ($row) => route('admin.pages.edit', $row->__id),
            exportRoute: 'admin.pages.export',
            defaultSort: 'sort',
            columns: [
                new Column('title', 'portal.columns.title', 'text', 'p.title'),
                new Column('slug', 'portal.columns.slug', 'text', 'p.slug'),
                new Column('visibility', 'portal.columns.visibility', 'select', 'p.visibility', ['values' => self::VISIBILITY, 'labelPrefix' => 'portal.visibility']),
                new Column('published', 'portal.columns.published', 'boolean', 'p.published'),
                new Column('sort', 'portal.columns.sort', 'number', 'p.sort_order'),
                new Column('updated', 'portal.columns.updated', 'timestamp', 'p.updated_at', defaultVisible: false),
            ],
        );
    }

    /** Sichtbare Stufen für eine Person (null = nicht angemeldet). @return list<string> */
    public static function visibleFor(?object $user): array
    {
        if (! $user) {
            return ['public'];
        }

        return $user->hasTier('staff') ? ['public', 'community', 'staff'] : ['public', 'community'];
    }

    /** Veröffentlichte Seiten für die Person. */
    public static function pagesFor(?object $user)
    {
        return Schema::hasTable('portal_pages')
            ? DB::table('portal_pages')->where('published', true)->whereIn('visibility', self::visibleFor($user))->orderBy('sort_order')->orderBy('title')->get(['id', 'slug', 'title'])
            : collect();
    }

    public static function linksFor(?object $user)
    {
        return DB::table('portal_links')->whereIn('visibility', self::visibleFor($user))->orderBy('sort_order')->orderBy('title')->get();
    }
}
