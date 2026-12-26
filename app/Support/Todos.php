<?php

namespace App\Support;

use App\Models\User;
use App\Modules\Access\AccessGroups;
use App\Modules\Keys\Keys;
use App\Modules\Reservations\Rooms;
use App\Modules\Rota\RotaSwaps;
use App\Support\Plugins\Plugins;
use App\Support\Security\SecurityCheck;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Offene Aufgaben («Ampel»): Hinweise, wo etwas zu tun ist. Stufen: orange = zu erledigen, rot = dringend.
 * Jede Aufgabe gehört zu einer Seite (Routenname) und erscheint als Zahl im Menüpunkt, als Summe am Zahnrad
 * (wenn man nicht in der Administration ist) und als Hinweis auf der Seite selbst.
 * Neue Aufgaben: in self::tasks() eine Zeile ergänzen – Routenname, Recht, Text, Stufe und die Zählung.
 */
class Todos
{
    /** @var array<int, array<string, array{count: int, level: string, label: string, route: string}>> pro Benutzer, pro Request */
    private static array $cache = [];

    /**
     * Aufgabenarten: [Routenname, Recht (oder null), Stufe, Text mit :n, Zähler].
     *
     * @return list<array{0: string, 1: ?string, 2: string, 3: string, 4: \Closure}>
     */
    private static function tasks(): array
    {
        return [
            ['admin.users', 'admin.users', 'orange', ':n Konto mit E-Mail-Abweichung zum SSO-Anbieter|:n Konten mit E-Mail-Abweichung zum SSO-Anbieter',
                fn () => DB::table('users')->whereNotNull('sso_email')->whereRaw("lower(sso_email) <> lower(coalesce(email, ''))")->count()],
            ['admin.users', 'admin.users', 'orange', ':n Konto ohne passende Person nach der Migration|:n Konten ohne passende Person nach der Migration',
                fn () => UserLinkKeeper::kept()->count()],
            ['admin.system', 'admin.system', 'red', ':n Datenbank-Anpassung ausstehend|:n Datenbank-Anpassungen ausstehend',
                fn () => self::pendingMigrations()],
            ['admin.system', 'admin.system', 'orange', ':n neue Version verfügbar|:n neue Versionen verfügbar',
                fn () => UpdateCheck::available() ? 1 : 0],
            ['admin.schedule', 'admin.system', 'red', 'Geplante Aufgaben werden nicht angestossen|',
                fn () => in_array(ScheduledTasks::trigger()['state'], ['never', 'lost'], true) ? 1 : 0],
            ['admin.schedule', 'admin.system', 'orange', 'Geplante Aufgaben werden zu selten angestossen|',
                fn () => ScheduledTasks::trigger()['state'] === 'rare' ? 1 : 0],
            ['admin.schedule', 'admin.system', 'orange', ':n geplante Aufgabe fehlgeschlagen oder überfällig|:n geplante Aufgaben fehlgeschlagen oder überfällig',
                fn () => ScheduledTasks::failures()],
            ['admin.security', 'admin.system', 'red', ':n Problem bei der Sicherheitsprüfung|:n Probleme bei der Sicherheitsprüfung',
                fn () => SecurityCheck::failures()],
            ['admin.security', 'admin.system', 'orange', 'Sicherheitsprüfung nicht vollständig oder älter als 3 Monate|',
                fn () => SecurityCheck::incomplete()],
            ['admin.registrations', 'admin.users', 'orange', ':n offene Registrierung|:n offene Registrierungen',
                fn () => DB::table('core_registrations')->where('status', 'pending')->count()],
            ['people.groups.changes', 'people.groups.roles', 'orange', ':n Änderungswunsch zu einer Gruppe|:n Änderungswünsche zu Gruppen',
                fn () => DB::table('people_group_change_requests')->where('status', 'pending')->count()],
            ['account', null, 'orange', ':n Anfrage nach deinen Kontaktangaben|:n Anfragen nach deinen Kontaktangaben',
                fn (User $u) => ContactRequests::pendingFor($u)->count()],
            ['account', null, 'orange', 'Zweiter Faktor für die System-Anmeldung fehlt|Zweiter Faktor für die System-Anmeldung fehlt',
                fn (User $u) => app()->isProduction() && $u->is_local && ! TwoFactor::active($u) ? 1 : 0],
            ['rota.swaps', null, 'orange', ':n Dienst im Team sucht Ersatz|:n Dienste im Team suchen Ersatz',
                fn (User $u) => RotaSwaps::pendingCount($u)],
            ['rota.swaps', null, 'orange', ':n eigener Dienst ohne Ersatz|:n eigene Dienste ohne Ersatz',
                fn (User $u) => RotaSwaps::deadCount($u)],
            ['people.contact-requests', 'people.contact.approve', 'orange', ':n Kontaktanfrage für eine Person ohne Konto|:n Kontaktanfragen für Personen ohne Konto',
                fn () => ContactRequests::pendingOfficeCount()],
            ['admin.resources', 'reservations.resources', 'orange', ':n Raum ohne Verantwortliche|:n Räume ohne Verantwortliche',
                fn () => Rooms::withoutOwner('room')],
            ['admin.resources', 'reservations.resources', 'orange', ':n Raum, dessen Name noch fehlt|:n Räume, deren Name noch fehlt',
                fn () => Rooms::withoutName()],
            ['admin.material', 'reservations.resources', 'orange', ':n Material ohne Verantwortliche|:n Materialien ohne Verantwortliche',
                fn () => Rooms::withoutOwner('material')],
            ['admin.access-groups', 'reservations.resources', 'orange', ':n Berechtigung im Schliesssystem ohne passende Gruppe|:n Berechtigungen im Schliesssystem ohne passende Gruppe',
                fn () => AccessGroups::openCount()],
            ['keys.index', 'keys.assign', 'orange', ':n Schlüssel bei einer ehemaligen oder gelöschten Person|:n Schlüssel bei ehemaligen oder gelöschten Personen',
                fn () => Keys::goneCount()],
            ['admin.plugins', 'admin.plugins', 'orange', ':n Plugin mit neuer Version|:n Plugins mit neuer Version',
                fn () => Plugins::all()->filter(fn ($p) => Plugins::updateAvailable($p))->count()],
            ['admin.roles', 'admin.roles', 'orange', ':n Spezialrecht ohne Gruppe nach der Migration|:n Spezialrechte ohne Gruppe nach der Migration',
                fn () => DB::table('people_role_rights_kept')->count()],
            ['admin.views', 'admin.views', 'orange', ':n Ansicht wartet auf Freigabe|:n Ansichten warten auf Freigabe',
                fn () => DB::table('core_views')->where(fn ($w) => $w->where('share_status', 'pending')->orWhere(fn ($x) => $x->where('share_status', 'approved')->whereNotNull('proposed_state')))->count()],
        ];
    }

    /**
     * Offene Aufgaben des Benutzers, nach Routenname.
     *
     * @return array<string, array{count: int, level: string, label: string, route: string}>
     */
    public static function for(?User $user): array
    {
        if (! $user) {
            return [];
        }
        if (isset(self::$cache[$user->id])) {
            return self::$cache[$user->id];
        }
        $out = [];
        foreach (self::tasks() as [$route, $perm, $level, $text, $count]) {
            if (($perm && ! Gate::forUser($user)->allows($perm)) || ($n = (int) $count($user)) < 1) {
                continue;
            }
            [$one, $many] = explode('|', $text);
            $label = str_replace(':n', (string) $n, $n === 1 ? $one : $many);
            $out[$route] = isset($out[$route])   // mehrere Aufgaben auf derselben Seite: zusammenzählen, höchste Stufe
                ? ['count' => $out[$route]['count'] + $n, 'level' => $out[$route]['level'] === 'red' || $level === 'red' ? 'red' : 'orange', 'route' => $route, 'label' => $out[$route]['label'].' · '.$label]
                : ['count' => $n, 'level' => $level, 'route' => $route, 'label' => $label];
        }

        return self::$cache[$user->id] = $out + self::pluginTasks($user);
    }

    /**
     * Aufgaben, die Plugins über die Plugin-API melden (core_plugin_todos), zusammengefasst je Plugin unter «apps.<id>»:
     * Zahl am Menüpunkt des Plugins und Hinweis auf seiner Rahmen-Seite. Recht: plugin.<id>.<permission>, sonst das Recht zum Ansehen.
     *
     * @return array<string, array{count: int, level: string, label: string, route: string}>
     */
    private static function pluginTasks(User $user): array
    {
        $out = [];
        try {
            $rows = DB::table('core_plugin_todos')->get();
        } catch (\Throwable) {
            return [];
        }
        foreach ($rows->groupBy('plugin_id') as $id => $todos) {
            $p = Plugins::find((string) $id);
            if (! $p || ! Plugins::canView($p, $user)) {
                continue;
            }
            $mine = $todos->filter(fn ($t) => ! $t->permission || Permissions::can($user, Plugins::permissionKey($p->id, $t->permission)));
            if ($mine->isEmpty()) {
                continue;
            }
            $out['apps.'.$p->id] = ['count' => (int) $mine->sum('count'), 'level' => $mine->contains('level', 'red') ? 'red' : 'orange', 'route' => 'apps.'.$p->id,
                'label' => $mine->pluck('text')->implode(' · ')];
        }

        return $out;
    }

    /** Aufgabe zu einer Seite (für den Hinweis auf der Seite und das Menü). @return array{count: int, level: string, label: string, route: string}|null */
    public static function forRoute(?User $user, string $route): ?array
    {
        return self::for($user)[$route] ?? null;
    }

    /** Summe und höchste Stufe über alle Aufgaben (Zahnrad). @return array{count: int, level: string}|null */
    public static function summary(?User $user): ?array
    {
        $all = self::for($user);
        if (! $all) {
            return null;
        }

        return ['count' => array_sum(array_column($all, 'count')), 'level' => in_array('red', array_column($all, 'level'), true) ? 'red' : 'orange'];
    }

    /** Datenbank-Anpassungen (Laravel-Migrationen), die im Code liegen, aber noch nicht ausgeführt sind. */
    public static function pendingMigrations(): int
    {
        try {
            $files = array_map(fn ($f) => basename($f, '.php'), glob(database_path('migrations/*.php')) ?: []);

            return count(array_diff($files, DB::table('migrations')->pluck('migration')->all()));
        } catch (\Throwable) {
            return 0;
        }
    }

    /** Nach Änderungen und in Tests. */
    public static function flush(): void
    {
        self::$cache = [];
    }
}
