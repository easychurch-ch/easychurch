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
            avatar: fn ($row) => isset($row->name) ? Avatar::html((int) $row->__id, $row->name, 26, 'av-cell') : null,
            bulk: fn () => array_map(fn ($a) => ['url' => route('admin.users.bulk')] + $a, [
                ['label' => 'Sperren', 'value' => 'lock', 'confirm' => ':n Konten sperren? Die Personen werden sofort abgemeldet und können sich nicht mehr anmelden.'],
                ['label' => 'Entsperren', 'value' => 'unlock', 'confirm' => ':n Konten entsperren?'],
                ['label' => 'Austragen', 'value' => 'destroy', 'class' => 'btn-danger', 'confirm' => ':n Konten aus easychurch austragen? Die Personen bleiben bestehen, das SSO-Konto auch.'],
            ]),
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

    /** Benutzer der Synology (siehe SynologyUsers). Letztes Login = das spätere aus Synology-Protokoll und Anmeldung in easychurch (SSO), sonst das jüngste Dateidatum im persönlichen Ordner. */
    public static function synologyUsers(): ListDefinition
    {
        $login = 'greatest(coalesce(s.last_login_at, u.last_login_at), coalesce(u.last_login_at, s.last_login_at))';
        $last = "coalesce({$login}, s.home_active_at)";

        return new ListDefinition(
            id: 'admin.synology-users',
            permission: 'admin.users',
            source: fn () => DB::table('core_synology_users as s')->leftJoin('users as u', fn ($j) => $j->on('u.username', '=', 's.username')->whereNotNull('u.oidc_sub'))
                ->leftJoin('people_persons as p', 'p.id', '=', 's.person_id'),
            idSql: 's.id',
            defaultSort: 'username',
            exportRoute: 'admin.users.synology.export',
            bulk: fn () => array_filter([
                ['label' => 'Zur Anmeldung einladen', 'url' => route('admin.users.synology.invite'), 'confirm' => ':n Synology-Benutzer per E-Mail einladen, sich in easychurch anzumelden?'],
                // nur Administratoren; vor dem Löschen folgt eine eigene Seite mit Rückfrage
                auth()->user()?->tier === 'admin' ? ['label' => 'Auf der Synology löschen …', 'url' => route('admin.users.synology.delete'), 'class' => 'btn-danger'] : null,
            ]),
            search: fn ($q, $t) => $q->where(fn ($w) => $w->where('s.username', 'like', "%{$t}%")->orWhere('s.name', 'like', "%{$t}%")->orWhere('s.email', 'like', "%{$t}%")),
            columns: [
                new Column('username', 'admin.synologyUsers.columns.username', 'text', 's.username'),
                new Column('name', 'admin.synologyUsers.columns.name', 'text', 's.name'),
                new Column('email', 'admin.synologyUsers.columns.email', 'text', 's.email'),
                new Column('person', 'admin.synologyUsers.columns.person', 'text', "nullif(trim(concat_ws(' ', p.first_name, p.last_name)), '')", permission: 'people.read',
                    link: ['sql' => 's.person_id', 'url' => fn (string $id) => route('people.show', $id)]),
                new Column('personMatch', 'admin.synologyUsers.columns.personMatch', 'select', 's.person_match', ['values' => SynologyPersonMatch::KINDS, 'labelPrefix' => 'admin.synologyUsers.match'], permission: 'people.read'),
                // ohne persönlichen Ordner: löschen empfohlen, ausser es ist ein Login erfasst; geschützte Konten nie
                new Column('advice', 'admin.synologyUsers.columns.advice', 'select',
                    "(case when s.home_exists = 0 and s.is_protected = 0 then (case when {$login} is null then 'delete' else 'noHome' end) else 'none' end)",
                    ['values' => ['delete', 'noHome', 'none'], 'labelPrefix' => 'admin.synologyUsers.advice']),
                new Column('since', 'admin.synologyUsers.columns.since', 'date', 's.home_created_at'),
                new Column('lastLogin', 'admin.synologyUsers.columns.lastLogin', 'timestamp', $last),
                new Column('lastSource', 'admin.synologyUsers.columns.lastSource', 'select',
                    "(case when {$login} is not null then 'login' when s.home_active_at is not null then 'files' else 'none' end)",
                    ['values' => ['login', 'files', 'none'], 'labelPrefix' => 'admin.synologyUsers.source']),
                new Column('activity', 'admin.synologyUsers.columns.activity', 'select',
                    "(case when {$last} is null then 'never' when {$last} < now() - interval 1 year then 'overYear' when {$last} < now() - interval 3 month then 'withinYear' else 'recent' end)",
                    ['values' => ['recent', 'withinYear', 'overYear', 'never'], 'labelPrefix' => 'admin.synologyUsers.activity']),
                new Column('active', 'admin.synologyUsers.columns.active', 'boolean', 's.is_active'),
                new Column('account', 'admin.synologyUsers.columns.account', 'boolean', '(u.id is not null)'),
                new Column('invited', 'admin.synologyUsers.columns.invited', 'timestamp', 's.invited_at'),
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
