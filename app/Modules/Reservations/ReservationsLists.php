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

    public static function reservations(): ListDefinition
    {
        return new ListDefinition(
            id: 'reservations.reservations',
            permission: [],
            exportRoute: 'reservations.list.export',
            source: fn () => DB::table('reservations_reservations as r')->join('reservations_resources as s', 's.id', '=', 'r.resource_id')->leftJoin('reservations_groups as g', 'g.id', '=', 's.group_id'),
            idSql: 'r.id',
            base: function (Builder $q) {
                if (! Permissions::can(auth()->user(), 'reservations.manage')) {
                    $q->where('r.status', '<>', 'rejected');
                }
            },
            search: fn (Builder $q, string $t) => $q->where(fn ($w) => $w->where('s.name', 'like', "%{$t}%")->orWhere('r.purpose', 'like', "%{$t}%")->orWhere('r.contact_name', 'like', "%{$t}%")),
            defaultSort: 'startsAt',
            defaultDir: 'desc',
            columns: [
                new Column('resource', 'lists.reservations.resource', 'text', 's.name'),
                new Column('group', 'lists.reservations.group', 'text', 'g.name', defaultVisible: false),
                new Column('startsAt', 'lists.reservations.startsAt', 'timestamp', 'r.starts_at'),
                new Column('endsAt', 'lists.reservations.endsAt', 'timestamp', 'r.ends_at'),
                new Column('purpose', 'lists.reservations.purpose', 'text', 'r.purpose'),
                new Column('status', 'lists.reservations.status', 'select', 'r.status', ['values' => self::STATUS, 'labelPrefix' => 'lists.reservations.statuses']),
                new Column('contactName', 'lists.reservations.contactName', 'text', 'r.contact_name', permission: 'reservations.manage'),
                new Column('contactEmail', 'lists.reservations.contactEmail', 'text', 'r.contact_email', defaultVisible: false, permission: 'reservations.manage'),
                new Column('contactPhone', 'lists.reservations.contactPhone', 'text', 'r.contact_phone', defaultVisible: false, permission: 'reservations.manage'),
            ],
        );
    }
}
