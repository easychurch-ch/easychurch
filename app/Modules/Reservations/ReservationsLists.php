<?php

namespace App\Modules\Reservations;

use App\Support\Lists\Column;
use App\Support\Lists\ListDefinition;
use App\Support\Permissions;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Reservationsliste: Kontaktangaben und abgelehnte Anfragen nur mit reservations.manage. */
class ReservationsLists
{
    public const STATUS = ['pending', 'confirmed', 'rejected'];

    /** Für die Gemeinde oder privat. */
    public const USAGE = ['church', 'private'];

    public static function reservations(): ListDefinition
    {
        $me = ReservationGroups::whoSql(auth()->user(), 'me');
        $groups = ReservationGroups::whoSql(auth()->user(), 'groups');

        return new ListDefinition(
            id: 'reservations.reservations',
            permission: [],
            exportRoute: 'reservations.list.export',
            source: fn () => DB::table('reservations_reservations as r')->join('reservations_resources as s', 's.id', '=', 'r.resource_id')->leftJoin('reservations_groups as g', 'g.id', '=', 's.group_id')
                ->leftJoin('people_groups as fg', 'fg.id', '=', 'r.for_group_id')->leftJoin('people_small_groups as fs', 'fs.id', '=', 'r.for_small_group_id')->leftJoin('users as cu', 'cu.id', '=', 'r.created_by'),
            idSql: 'r.id',
            base: function (Builder $q) {
                if (! Permissions::can(auth()->user(), 'reservations.manage')) {
                    $q->where('r.status', '<>', 'rejected');
                }
            },
            search: fn (Builder $q, string $t) => $q->where(fn ($w) => $w->where('s.name', 'like', "%{$t}%")->orWhere('r.purpose', 'like', "%{$t}%")->orWhere('r.contact_name', 'like', "%{$t}%")->orWhere('fg.name', 'like', "%{$t}%")->orWhere('fs.name', 'like', "%{$t}%")),
            defaultSort: 'startsAt',
            defaultDir: 'desc',
            columns: [
                new Column('resource', 'lists.reservations.resource', 'text', 's.name'),
                new Column('group', 'lists.reservations.group', 'text', 'g.name', defaultVisible: false),
                new Column('startsAt', 'lists.reservations.startsAt', 'timestamp', 'r.starts_at'),
                new Column('endsAt', 'lists.reservations.endsAt', 'timestamp', 'r.ends_at'),
                new Column('usage', 'lists.reservations.usage', 'select', 'r.usage_type', ['values' => self::USAGE, 'labelPrefix' => 'lists.reservations.usages']),
                new Column('forGroup', 'lists.reservations.forGroup', 'text', 'coalesce(fg.name, fs.name)'),
                // Eigene und Gruppe können beide zutreffen: angezeigt wird «Meine», gefiltert wird jede Bedingung für sich
                new Column('mine', 'lists.reservations.mine', 'select', "case when {$me} then 'me' when {$groups} then 'groups' end", ['values' => ReservationGroups::WHO, 'labelPrefix' => 'lists.reservations.who'],
                    defaultVisible: false, filter: fn (Builder $q, string $v) => in_array($v, ReservationGroups::WHO, true) ? $q->whereRaw($v === 'me' ? $me : $groups) : null),
                new Column('purpose', 'lists.reservations.purpose', 'text', 'r.purpose'),
                new Column('status', 'lists.reservations.status', 'select', 'r.status', ['values' => self::STATUS, 'labelPrefix' => 'lists.reservations.statuses']),
                new Column('contactName', 'lists.reservations.contactName', 'text', 'r.contact_name', permission: 'reservations.manage'),
                new Column('enteredBy', 'lists.reservations.enteredBy', 'text', 'cu.name', defaultVisible: false, permission: 'reservations.manage'),
                new Column('contactEmail', 'lists.reservations.contactEmail', 'text', 'r.contact_email', defaultVisible: false, permission: 'reservations.manage'),
                new Column('contactPhone', 'lists.reservations.contactPhone', 'text', 'r.contact_phone', defaultVisible: false, permission: 'reservations.manage'),
            ],
        );
    }

    /** Geschoss wie in House::floor(): erfasst, sonst aus der Raumnummer. */
    private const FLOOR = "coalesce(nullif(trim(s.floor), ''), case when s.name regexp '^[Oo][ .-]?[0-9]' then 'Obergeschoss' when s.name regexp '^[Ee][ .-]?[0-9]' then 'Erdgeschoss' when s.name regexp '^[Uu][ .-]?[0-9]' then 'Untergeschoss' end)";

    private const OWNER = "coalesce(og.name, nullif(concat_ws(' ', op.first_name, op.last_name), ''))";

    /** Räume, auch nicht buchbare. */
    public static function rooms(): ListDefinition
    {
        $l = 'lists.resources.';
        $units = '(select group_concat(u.name order by u.name separator \', \') from reservations_resource_rooms x join reservations_resources u on u.id = x.resource_id where x.room_id = s.id and u.is_active)';

        return new ListDefinition(
            id: 'reservations.rooms',
            permission: ['reservations.resources', 'menu.admin.resources'],
            exportRoute: 'admin.resources.export',
            source: fn () => self::withOwner(DB::table('reservations_rooms as s')),
            idSql: 's.id',
            search: fn (Builder $q, string $t) => $q->where(fn ($w) => $w->where('s.name', 'like', "%{$t}%")->orWhereRaw(self::FLOOR.' like ?', ["%{$t}%"])->orWhereRaw(self::OWNER.' like ?', ["%{$t}%"])),
            defaultSort: 'name',
            rowUrl: fn ($row) => route('rooms.show', $row->__id),
            columns: [
                new Column('name', $l.'name', 'text', 's.name'),
                new Column('floor', $l.'floor', 'text', self::FLOOR),
                new Column('capacity', $l.'capacity', 'number', 's.capacity'),
                new Column('units', $l.'units', 'text', $units),
                ...self::detailColumns(true),
                new Column('active', $l.'active', 'boolean', 'exists (select 1 from reservations_resource_rooms x join reservations_resources u on u.id = x.resource_id where x.room_id = s.id and u.is_active)'),
                new Column('nameMissing', $l.'nameMissing', 'boolean', 's.name_from is not null', defaultVisible: false),
            ],
        );
    }

    /** Buchungseinheiten: was man reserviert, aus einem oder mehreren Räumen. */
    public static function units(): ListDefinition
    {
        $l = 'lists.resources.';
        $rooms = '(select group_concat(m.name order by m.name separator \', \') from reservations_resource_rooms x join reservations_rooms m on m.id = x.room_id where x.resource_id = s.id)';

        return new ListDefinition(
            id: 'reservations.units',
            permission: ['reservations.resources', 'menu.admin.units'],
            exportRoute: 'admin.units.export',
            source: fn () => DB::table('reservations_resources as s')->leftJoin('reservations_groups as g', 'g.id', '=', 's.group_id'),
            idSql: 's.id',
            base: fn (Builder $q) => $q->where('s.kind', 'room'),
            search: fn (Builder $q, string $t) => $q->where(fn ($w) => $w->where('s.name', 'like', "%{$t}%")->orWhere('g.name', 'like', "%{$t}%")->orWhereRaw("{$rooms} like ?", ["%{$t}%"])),
            defaultSort: 'name',
            rowUrl: fn ($row) => Permissions::can(auth()->user(), 'reservations.resources') ? route('admin.units.edit', $row->__id) : null,
            columns: [
                new Column('name', $l.'name', 'text', 's.name'),
                new Column('rooms', $l.'rooms', 'text', $rooms),
                new Column('roomCount', $l.'roomCount', 'number', '(select count(*) from reservations_resource_rooms x where x.resource_id = s.id)', defaultVisible: false),
                new Column('floor', $l.'floor', 'text', self::FLOOR),
                new Column('capacity', $l.'capacity', 'number', 'coalesce(s.capacity, (select case when count(*) = count(m.capacity) then sum(m.capacity) end from reservations_resource_rooms x join reservations_rooms m on m.id = x.room_id where x.resource_id = s.id))'),
                new Column('group', $l.'group', 'text', 'g.name', defaultVisible: false),
                new Column('active', $l.'active', 'boolean', 's.is_active'),
            ],
        );
    }

    public static function material(): ListDefinition
    {
        $l = 'lists.resources.';

        return new ListDefinition(
            id: 'reservations.material',
            permission: ['reservations.resources', 'menu.admin.material'],
            exportRoute: 'admin.material.export',
            source: fn () => self::withOwner(DB::table('reservations_resources as s'))->leftJoin('reservations_groups as g', 'g.id', '=', 's.group_id'),
            idSql: 's.id',
            base: fn (Builder $q) => $q->where('s.kind', 'material'),
            search: fn (Builder $q, string $t) => $q->where(fn ($w) => $w->where('s.name', 'like', "%{$t}%")->orWhere('g.name', 'like', "%{$t}%")->orWhereRaw(self::OWNER.' like ?', ["%{$t}%"])),
            defaultSort: 'name',
            rowUrl: fn ($row) => route('rooms.show', $row->__id),
            columns: [
                new Column('name', $l.'name', 'text', 's.name'),
                new Column('group', $l.'group', 'text', 'g.name'),
                ...self::detailColumns(false),
                new Column('active', $l.'active', 'boolean', 's.is_active'),
            ],
        );
    }

    private static function withOwner(Builder $q): Builder
    {
        return $q->leftJoin('reservations_resource_owners as o', 'o.resource_id', '=', 's.id')
            ->leftJoin('people_persons as op', fn ($j) => $j->on('op.id', '=', 'o.person_id')->whereNull('op.deleted_at'))
            ->leftJoin('people_persons as od', fn ($j) => $j->on('od.id', '=', 'o.deputy_id')->whereNull('od.deleted_at'))->leftJoin('people_groups as og', 'og.id', '=', 'o.group_id');
    }

    /** Verantwortliche und Dateien. @return list<Column> */
    private static function detailColumns(bool $rooms): array
    {
        $l = 'lists.resources.';

        return [
            new Column('owner', $l.'owner', 'text', self::OWNER),
            new Column('deputy', $l.'deputy', 'text', "nullif(concat_ws(' ', od.first_name, od.last_name), '')"),
            new Column('hasOwner', $l.'hasOwner', 'boolean', '(op.id is not null or og.id is not null)', defaultVisible: false),
            new Column('rules', $rooms ? $l.'rules' : $l.'manual', 'boolean', "exists (select 1 from reservations_resource_files f where f.resource_id = s.id and f.kind = 'rules')"),
            new Column('plan', $l.'plan', 'boolean', "exists (select 1 from reservations_resource_files f where f.resource_id = s.id and f.kind = 'plan')", defaultVisible: $rooms),
            new Column('description', $l.'description', 'text', 's.description', defaultVisible: false),
        ];
    }
}
