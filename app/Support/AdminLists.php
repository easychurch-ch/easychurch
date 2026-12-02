<?php

namespace App\Support;

use App\Support\Lists\Column;
use App\Support\Lists\ListDefinition;
use Illuminate\Support\Facades\DB;

/** Listen der Administration: Benutzer und Protokoll (wie core/admin/lists.ts). */
class AdminLists
{
    public const TIERS = ['community', 'staff', 'admin'];

    public static function users(): ListDefinition
    {
        return new ListDefinition(
            id: 'admin.users',
            permission: 'admin.users',
            source: fn () => DB::table('users as u'),
            idSql: 'u.id',
            defaultSort: 'name',
            rowUrl: fn ($row) => route('admin.users.show', $row->__id),
            search: fn ($q, $t) => $q->where(fn ($w) => $w->where('u.name', 'like', "%{$t}%")->orWhere('u.username', 'like', "%{$t}%")->orWhere('u.email', 'like', "%{$t}%")),
            columns: [
                new Column('name', 'admin.users.columns.name', 'text', 'u.name'),
                new Column('username', 'admin.users.columns.username', 'text', 'u.username'),
                new Column('email', 'admin.users.columns.email', 'text', 'u.email'),
                new Column('emailVerified', 'admin.users.columns.emailVerified', 'boolean', '(u.email_verified_at is not null)'),
                new Column('emailMismatch', 'admin.users.columns.emailMismatch', 'boolean', "(u.sso_email is not null and lower(u.sso_email) <> lower(coalesce(u.email, '')))"),
                new Column('ssoEmail', 'admin.users.columns.ssoEmail', 'text', 'u.sso_email', defaultVisible: false),
                // Rolle = Standardrolle (Registriert … Gemeindeleitung), Administratoren als «Administration»; die grobe Stufe (tier) bleibt als ausblendbare Spalte
                new Column('level', 'admin.users.columns.level', 'select', "(case when u.tier = 'admin' then 'admin' else coalesce(u.level, 'visitor') end)", ['values' => [...\App\Models\User::LEVELS, 'admin'], 'labelPrefix' => 'tier.level']),
                new Column('tier', 'admin.users.columns.tier', 'select', 'u.tier', ['values' => self::TIERS, 'labelPrefix' => 'tier'], defaultVisible: false),
                new Column('groups', 'admin.users.columns.groups', 'text', "replace(replace(replace(coalesce(u.platform_groups, ''), '[', ''), ']', ''), '\"', '')", sortable: false),
                new Column('roles', 'admin.users.columns.roles', 'text', '(select group_concat(r.name order by r.name separator \', \') from core_user_roles ur join core_roles r on r.id = ur.role_id where ur.user_id = u.id)', sortable: false),
                new Column('lastLogin', 'admin.users.columns.lastLogin', 'timestamp', 'u.last_login_at'),
                new Column('locked', 'admin.users.columns.locked', 'boolean', '(u.locked_at is not null)'),
                new Column('created', 'admin.users.columns.created', 'timestamp', 'u.created_at', defaultVisible: false),
            ],
        );
    }

    /** Protokoll: neueste zuerst, Benutzer aufgelöst. */
    public static function audit(): ListDefinition
    {
        $actions = array_keys(__('admin.auditLog.actions'));

        return new ListDefinition(
            id: 'admin.audit',
            permission: ['admin.audit', 'admin.system'],
            source: fn () => DB::table('core_audit_log as l')->leftJoin('users as u', 'u.id', '=', 'l.user_id'),
            idSql: 'l.id',
            defaultSort: 'time',
            defaultDir: 'desc',
            search: fn ($q, $t) => $q->where(fn ($w) => $w->where('l.entity', 'like', "%{$t}%")->orWhere('l.entity_id', 'like', "%{$t}%")
                ->orWhere('u.name', 'like', "%{$t}%")->orWhereRaw('cast(l.diff as char) like ?', ["%{$t}%"])),
            columns: [
                new Column('time', 'admin.auditLog.columns.time', 'timestamp', 'l.created_at'),
                new Column('user', 'admin.auditLog.columns.user', 'text', "coalesce(u.name, '".__('admin.auditLog.columns.system')."')"),
            new Column('impersonator', 'admin.auditLog.columns.impersonator', 'text', '(select i.name from users i where i.id = l.impersonator_id)'),
                new Column('object', 'admin.auditLog.columns.object', 'text', 'l.entity'),
                new Column('objectId', 'admin.auditLog.columns.objectId', 'text', 'l.entity_id', defaultVisible: false),
                new Column('action', 'admin.auditLog.columns.action', 'select', 'l.action', ['values' => $actions, 'labelPrefix' => 'admin.auditLog.actions']),
                new Column('change', 'admin.auditLog.columns.change', 'text', 'cast(l.diff as char)', sortable: false),
            ],
        );
    }
}
