<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/**
 * Menü im Aufbau des Prototyps (legacy/templates/layout.php):
 *   Hauptmenü mit Untermenü der aktiven App, Zahnrad-Panel „Administration“ mit
 *   Verwaltung (Sekretariat), Infrastruktur (Räume, Material, Schliessgruppen, Schlüssel) und Systemadministration (IT, privilegiert), untere Leiste auf dem Handy.
 * Ein Eintrag erscheint nur, wenn seine Bedingung erfüllt ist (Gast, Stufe, Recht).
 */
class Navigation
{
    /** So viele Punkte stehen in der unteren Leiste auf dem Handy direkt, der Rest unter «Mehr». */
    private const BAR_ITEMS = 6;

    /**
     * Hauptmenü. who: 'all' (auch Gäste), 'user' (angemeldet), 'leads' (leitet eine Gruppe), 'duty' (Dienste/Dienstgruppe), Stufe, oder ['tier', Rechte…].
     *
     * @return list<array{key: string, label: string, icon: string, route: string, active: string, who: mixed, children: list<array>}>
     */
    private static function main(): array
    {
        return [
            ['key' => 'portal', 'label' => __('nav.portal'), 'icon' => 'grid', 'route' => 'home', 'active' => 'home', 'who' => 'all', 'children' => []],
            ['key' => 'overview', 'label' => __('nav.dashboard'), 'icon' => 'home', 'route' => 'overview', 'active' => 'overview', 'who' => 'user', 'children' => []],
            ['key' => 'people', 'label' => __('nav.people'), 'icon' => 'person', 'route' => 'people.index', 'active' => ['people.*', 'persons.search'], 'except' => 'people.groups*', 'who' => 'people.search', 'alt' => 'menu.search', 'children' => [
                ['all', 'Listenansicht', 'people.index', [], ['staff', 'people.read']],   // ohne Leserecht: nur die Suche, ohne Untermenü
                ['changes', 'Änderungen bestätigen', 'people.changes', [], 'people.changes.approve'],
                ['contacts', 'Kontaktanfragen', 'people.contact-requests', [], 'people.contact.approve'],
                ['trash', __('people.trash'), 'people.trash', [], 'people.restore'],
            ]],
            // Nur noch für die Matrix: Wer «Personensuche» hat, sieht den Menüpunkt «Personen» (Seite zeigt dann nur die Suche)
            ['key' => 'search', 'label' => 'Personensuche', 'icon' => 'search', 'route' => 'persons.search', 'active' => 'persons.search', 'who' => 'people.search', 'hidden' => true, 'children' => []],
            ['key' => 'groups', 'label' => 'Gruppen', 'icon' => 'users', 'route' => 'people.groups', 'active' => 'people.groups*', 'who' => ['staff', 'people.read'], 'alt_who' => 'leads', 'alt' => 'menu.mygroups', 'children' => [
                ['all', 'Alle', 'people.groups', [], null],
                ['mine', 'Meine Gruppen', 'people.groups.mine', [], 'leads'],
                ['teams', 'Teams', 'people.groups.teams', [], 'people.read'],
                ['small', 'Kleingruppen', 'people.groups.small', [], 'people.read'],
                ['requests', 'Aufnahmen bestätigen', 'people.groups.requests', [], 'people.groups.approve'],
                ['changes', 'Rollen und Teams bestätigen', 'people.groups.changes', [], 'people.groups.roles'],
            ]],
            ['key' => 'mygroups', 'label' => 'Meine Gruppen', 'icon' => 'users', 'route' => 'people.groups.mine', 'active' => 'people.groups.mine', 'who' => 'leads', 'hidden' => true, 'children' => []],
            ['key' => 'events', 'label' => 'Termine', 'icon' => 'calendar', 'route' => 'events.index', 'active' => ['events.*', 'finder.*'], 'who' => 'all', 'children' => [
                ['list', 'Terminliste', 'events.list', [], 'user'],
                ['month', 'Kalender', 'events.index', ['view' => 'month'], null],
                ['polls', 'Termin finden', 'finder.index', [], 'user'],
                ['absences', 'Abwesenheiten', 'finder.index', ['view' => 'absences'], 'user'],
            ]],
            ['key' => 'reservations', 'label' => 'Reservationen', 'icon' => 'building', 'route' => 'reservations.index', 'active' => ['reservations.*', 'rooms.*'], 'who' => 'all', 'children' => [
                ['month', 'Kalender', 'reservations.index', [], null],
                ['plan', 'Belegungsplan', 'reservations.index', ['view' => 'plan'], null],
                ['list', 'Liste', 'reservations.list', [], 'user'],
                ['rooms', 'Räume', 'rooms.index', [], 'user'],
                ['new', 'Reservation erfassen', 'reservations.create', [], 'user'],
            ]],
            ['key' => 'rota', 'label' => 'Dienstplan', 'icon' => 'list', 'route' => 'rota.index', 'active' => 'rota.*', 'who' => 'duty', 'children' => [
                ['public', 'Öffentlicher Dienstplan', 'rota.index', [], null],
                ['edit', 'Einteilen', 'rota.index', ['view' => 'edit'], 'rota.write'],
                ['overview', 'Planungsübersicht', 'rota.index', ['view' => 'overview'], 'rota.write'],
                ['mine', 'Meine Dienste', 'rota.index', ['view' => 'mine'], 'user'],
                ['swaps', 'Dienstbörse', 'rota.swaps', [], 'user'],
                ['consensus', 'Verfügbarkeit', 'rota.consensus', [], 'user'],
                ['list', 'Liste', 'rota.list', [], 'user'],
                ['duties', 'Dienste', 'rota.duties', [], 'rota.write'],
                ['ical', 'iCal-Links', 'rota.ical', [], 'rota.write'],
                ['settings', 'Einstellungen', 'rota.settings', [], 'user'],
            ]],
            ['key' => 'chat', 'label' => 'Austausch', 'icon' => 'chat', 'route' => 'chat.index', 'active' => 'chat.*', 'who' => 'chat.use', 'children' => []],
            // Steht im Abschnitt «Infrastruktur» des Hauptmenüs (siehe for()), in der Matrix beim gleichen Thema
            ['key' => 'keys', 'label' => 'Schlüssel', 'icon' => 'key', 'route' => 'keys.index', 'active' => 'keys.*', 'who' => 'keys.view', 'theme' => 'infrastructure', 'tile' => 'Wer welchen Schlüssel hat', 'children' => []],
        ];
    }

    /** Schlüssel (menu.<route>) der Menüpunkte, die ab «Gemeindeleitung» zum Ansehen offen sind: Infrastruktur und Systemadministration. @return list<string> */
    public static function systemMenuKeys(): array
    {
        $admin = self::admin();

        return array_map(fn ($i) => 'menu.'.$i[0], array_merge($admin['infrastructure'], $admin['system']));
    }

    /**
     * easychurch-Punkte des Hauptmenüs zum Zusammenstellen (Darstellung → Menü), ohne Rücksicht auf Rechte.
     *
     * @return list<array{key: string, label: string, icon: string, section: string, kind: string}>
     */
    public static function coreEntries(): array
    {
        $visible = array_filter(self::main(), fn ($i) => empty($i['hidden']) && Route::has($i['route']));

        return array_values(array_map(fn ($i) => ['key' => $i['key'], 'label' => $i['label'], 'icon' => $i['icon'], 'section' => $i['theme'] ?? '', 'kind' => 'core'], $visible));
    }

    /** Zahnrad-Panel: Punkte, die eingerückt unter einem anderen stehen (Route => Route darüber). */
    private const INDENTED = ['admin.access-groups' => 'admin.keys'];

    /** Zahnrad-Panel: [Route, aktiv bei, Text, Icon, Mindeststufe, Rechte (eines genügt) oder null, Recht, das allein schon genügt (ohne Stufe und Menüpunkt)] */
    private static function admin(): array
    {
        return [
            'management' => [
                ['admin.pages', 'admin.pages*', 'Infoseiten', 'book', 'staff', ['portal.pages.manage']],
                ['admin.news', 'admin.news*', 'News', 'globe', 'staff', ['portal.pages.manage']],
                ['admin.users', 'admin.users*', __('nav.users'), 'users', 'staff', ['admin.users']],
                ['admin.registrations', 'admin.registrations*', 'Registrierungen', 'user-plus', 'staff', ['admin.users']],
                ['admin.audit', 'admin.audit*', __('nav.audit'), 'scroll', 'staff', ['admin.audit', 'admin.system']],
            ],
            // Infrastruktur: eigenes Recht, damit ein Team sie ohne weitere Rechte der Administration betreuen kann
            'infrastructure' => [
                ['admin.resources', 'admin.resources*', 'Räume', 'building', 'staff', null, 'reservations.resources'],
                ['admin.units', 'admin.units*', 'Buchungseinheiten', 'calendar', 'staff', null, 'reservations.resources'],
                ['admin.material', 'admin.material*', 'Material', 'grid', 'staff', null, 'reservations.resources'],
                ['admin.keys', 'admin.keys*', 'Schlüsselverwaltung', 'key', 'staff', null, 'reservations.resources'],
                ['admin.access-groups', 'admin.access-groups*', 'Schliessgruppen', 'lock', 'staff', null, 'reservations.resources'],
            ],
            // Systemadministration: Mitarbeiter sehen, was es gibt (Menüpunkt in der Matrix); ändern nur mit dem jeweiligen Recht (AdminAccess)
            'system' => [
                ['admin.system', 'admin.system*', __('nav.system'), 'activity', 'staff', null],
                ['admin.schedule', 'admin.schedule*', __('nav.schedule'), 'clock', 'staff', null],
                ['admin.security', 'admin.security*', __('nav.security'), 'shield', 'staff', ['admin.system'], 'admin.system'],   // auch das Ansehen braucht das Recht
                ['admin.roles', 'admin.roles*', __('nav.roles'), 'shield', 'staff', null],
                ['admin.event-groups', 'admin.event-groups*', 'Termingruppen', 'calendar', 'staff', null],
                ['admin.support', 'admin.support*', 'Austausch-Kanäle', 'chat', 'staff', ['chat.manage']],
                ['admin.import', 'admin.import*', __('nav.import'), 'upload', 'staff', null],
                ['admin.migration', 'admin.migration*', __('nav.migration'), 'database', 'admin', null],
                ['admin.reset', 'admin.reset*', __('nav.reset'), 'database', 'admin', null],
                ['admin.auth', 'admin.auth*', 'Anmeldung & SSO', 'key', 'staff', null],
                ['admin.views', 'admin.views*', 'Ansichten', 'list', 'staff', null],
                ['admin.plugins', 'admin.plugins*', 'Plugins', 'puzzle', 'staff', null],
                ['admin.design', 'admin.design*', __('nav.design'), 'palette', 'staff', null],
                ['admin.menu', 'admin.menu*', 'Menü', 'list', 'staff', null],
                ['admin.fields', 'admin.fields*', __('nav.fields'), 'fields', 'staff', null],
                ['admin.settings', 'admin.settings*', __('nav.settings'), 'settings', 'staff', null],
            ],
        ];
    }

    /**
     * Systemadministration im Zahnrad-Panel: wenige Hauptpunkte, die Seiten darunter erscheinen als Tabs oben auf der Seite.
     * Jeder Tab ist eine eigene Seite (eigene URL, Menüpunkt in der Matrix wie bisher). [Schlüssel, Text, Icon, Tabs: Route => Tab-Text oder null (Text aus admin())]
     * Ein Tab kann Seiten als Untertabs zusammenfassen: Schlüssel => ['label' => Text, 'danger' => rot, 'routes' => Tabs wie oben].
     *
     * @return list<array{0: string, 1: string, 2: string, 3: array<string, string|array|null>}>
     */
    private static function systemSections(): array
    {
        return [
            ['system', __('nav.system'), 'activity', ['admin.system' => 'Übersicht', 'admin.settings' => null, 'admin.schedule' => null, 'admin.security' => null,
                'danger' => ['label' => __('nav.dangerZone'), 'danger' => true, 'routes' => ['admin.auth' => null, 'admin.import' => null, 'admin.migration' => null, 'admin.reset' => null]]]],
            ['roles', __('nav.roles'), 'shield', ['admin.roles' => null]],
            ['content', 'Inhalte', 'fields', ['admin.fields' => null, 'admin.event-groups' => null, 'admin.support' => null]],
            ['display', 'Darstellung', 'palette', ['admin.views' => null, 'admin.design' => null, 'admin.menu' => null]],
            ['plugins', 'Plugins', 'puzzle', ['admin.plugins' => null]],
        ];
    }

    /**
     * Sichtbare Seiten als Tabs. Fasst ein Tab mehrere Seiten zusammen, führt er auf die erste sichtbare und trägt sie als «children» (Untertabs).
     *
     * @param  array<string, string|array|null>  $routes  aus systemSections()
     * @param  array<string, array>  $pages  sichtbare Seiten (Route => Eintrag)
     * @return list<array>
     */
    private static function sectionTabs(array $routes, array $pages): array
    {
        $tabs = [];
        foreach ($routes as $route => $tab) {
            if (is_array($tab)) {
                if ($children = self::sectionTabs($tab['routes'], $pages)) {
                    $tabs[] = ['label' => $tab['label'], 'url' => $children[0]['url'], 'active' => in_array(true, array_column($children, 'active'), true),
                        'todo' => self::sumTodos(array_column($children, 'todo')), 'danger' => $tab['danger'] ?? false, 'children' => $children];
                }
            } elseif (isset($pages[$route])) {
                $tabs[] = ['label' => $tab ?? $pages[$route]['label'], 'danger' => false, 'children' => []] + $pages[$route];
            }
        }

        return $tabs;
    }

    /** Ampel mehrerer Seiten zusammenfassen (Summe, höchste Stufe). */
    public static function sumTodos(array $todos): ?array
    {
        $todos = array_values(array_filter($todos));
        if (! $todos) {
            return null;
        }
        $count = array_sum(array_column($todos, 'count'));

        return ['count' => $count, 'level' => in_array('red', array_column($todos, 'level'), true) ? 'red' : 'orange', 'label' => count($todos) === 1 ? $todos[0]['label'] : $count.' offene Aufgaben'];
    }

    /**
     * Alle Menüpunkte für die Matrix, je Thema (Hauptmenü-Eintrag bzw. Verwaltung/Infrastruktur/Systemadministration).
     * Schlüssel: menu.<haupt>, menu.<haupt>.<unter>, menu.<route> (Administration).
     *
     * @return list<array{key: string, label: string, theme: string}>
     */
    public static function catalog(): array
    {
        $out = [];
        foreach (self::main() as $item) {
            $out[] = ['key' => 'menu.'.$item['key'], 'label' => 'Menü «'.$item['label'].'»', 'theme' => $item['theme'] ?? $item['key']];
            foreach ($item['children'] as $c) {
                $out[] = ['key' => 'menu.'.$item['key'].'.'.$c[0], 'label' => 'Menü «'.$item['label'].'» → '.$c[1], 'theme' => $item['key']];
            }
        }
        foreach (self::admin() as $group => $items) {
            foreach ($items as [$route, , $label]) {
                $out[] = ['key' => 'menu.'.$route, 'label' => 'Menü «'.$label.'»', 'theme' => $group];
            }
        }

        return $out;
    }

    /** Menüpunkt für die Stufe des Benutzers freigegeben (Matrix). Administratoren und nicht angemeldete Besucher sehen alles, was sonst erlaubt ist. */
    private static function visible(?User $user, string $key): bool
    {
        return ! $user || Permissions::can($user, $key);
    }

    private static function allowed(?User $user, mixed $who): bool
    {
        if ($who === 'all' || $who === null) {
            return true;
        }
        if (! $user) {
            return false;
        }
        if ($who === 'duty') {
            return \App\Support\RotaAccess::involved($user);   // Dienstplan nur für Beteiligte (Dienste, Dienstgruppe) und Planer
        }
        if ($who === 'leads') {
            return \App\Support\GroupAccess::leadsAny($user);   // Leiter einer Gruppe oder Kleingruppe
        }
        if ($who === 'user') {
            return ! $user->isVisitor();   // Besucher: nur öffentlicher Kalender und Raumreservierung
        }
        if (is_string($who)) {
            return array_key_exists($who, config('permissions')) ? Gate::forUser($user)->allows($who) : $user->hasTier($who);
        }
        [$tier, $perms] = [$who[0], array_slice($who, 1)];

        return $user->hasTier($tier) && Gate::forUser($user)->any($perms);
    }

    /** Aktuelle Unter-Ansicht (?view=…) für die Markierung im Untermenü. */
    private static function currentSub(array $children): ?string
    {
        $view = (string) request()->query('view', '');
        foreach ($children as [$key, , $route, $params]) {
            if (request()->routeIs($route) && ($params['view'] ?? '') === $view) {
                return $key;
            }
        }

        return null;
    }

    /** Menüpunkte samt den untergeordneten, als flache Liste. */
    public static function flatten(array $items): array
    {
        return array_merge([], ...array_map(fn ($i) => array_merge([$i], $i['nested'] ?? []), $items));
    }

    /** Ist der Menüpunkt oder einer der untergeordneten offen? */
    public static function isOpen(array $item): bool
    {
        return in_array(true, array_column(self::flatten([$item]), 'active'), true);
    }

    /**
     * Alles im Hauptmenü ausser den easychurch-Punkten mit eigener Kachel, je Abschnitt (für Portal und Tutorial).
     * Was einem Punkt mit eigener Kachel untergeordnet ist, gehört dorthin (nestedApps) und fehlt hier.
     *
     * @return list<array{label: string, items: list<array>}>
     */
    public static function appSections(array $nav): array
    {
        $core = array_column($nav['main'], 'key');
        $out = [];
        foreach (array_merge($nav['sections'], [['label' => 'Weitere Apps', 'items' => $nav['top']]]) as $s) {
            $items = array_filter(self::flatten(array_filter($s['items'], fn ($i) => ! in_array($i['key'], $core, true))), fn ($i) => ! in_array($i['key'], $core, true));
            if ($items) {
                $out[] = ['label' => $s['label'], 'items' => array_values($items)];
            }
        }

        return $out;
    }

    /** Plugins, eigene Menüpunkte und Dienste, die einem easychurch-Punkt untergeordnet sind. @return list<array> */
    public static function nestedApps(array $nav, string $key): array
    {
        $item = collect($nav['top'])->concat(array_merge([], ...array_column($nav['sections'], 'items')))->firstWhere('key', $key);

        return array_values(array_filter($item['nested'] ?? [], fn ($i) => ! in_array($i['key'], array_column($nav['main'], 'key'), true)));
    }

    /**
     * Seiten zum geöffneten Menüpunkt als Knöpfe (Handy): seine Unterseiten; hat er keine, die Punkte, die mit ihm zusammengehören.
     *
     * @return list<array>
     */
    public static function pills(array $nav): array
    {
        foreach (array_merge($nav['top'], ...array_column($nav['sections'], 'items')) as $i) {
            if (! self::isOpen($i)) {
                continue;
            }
            $open = collect(self::flatten([$i]))->firstWhere('active', true);
            if ($open['key'] !== $i['key'] && ! empty($open['children'])) {
                return $open['children'];
            }
            if ($i['active'] && ! empty($i['children'])) {
                return array_merge($i['children'], $i['nested']);
            }

            return $i['nested'] ? array_merge([$i], $i['nested']) : [];
        }

        return [];
    }

    /**
     * Untere Leiste auf dem Handy: die ersten Punkte des Hauptmenüs direkt, alles Übrige der Seitenleiste unter «Mehr».
     * Neue Menüpunkte, Plugins und Synology-Dienste erscheinen damit von selbst auch auf dem Handy.
     *
     * @param  array  $nav  Ergebnis von for()
     * @return array{bar: list<array>, groups: list<array{label: string, items: list<array>}>, active: bool, todo: ?array}
     */
    public static function mobile(array $nav): array
    {
        $main = collect($nav['top']);
        $apps = $main->reject(fn ($i) => $i['key'] === 'portal')->values();
        // Was einem Punkt der Leiste untergeordnet ist, steht unter «Mehr»
        $rest = collect(self::flatten($apps->take(self::BAR_ITEMS)->all()))->reject(fn ($i) => $apps->take(self::BAR_ITEMS)->contains('key', $i['key']))->concat($apps->slice(self::BAR_ITEMS))->values();
        $groups = array_merge(
            [['label' => '', 'items' => $main->where('key', 'portal')->concat($rest)->values()->all()]],
            array_map(fn ($s) => ['label' => $s['label'], 'items' => $s['items']], $nav['sections']),
            [['label' => __('nav.management'), 'items' => $nav['management']], ['label' => __('nav.infrastructure'), 'items' => $nav['infrastructure']], ['label' => __('nav.systemAdmin'), 'items' => $nav['system']]],
        );
        $items = collect(self::flatten($rest->concat(array_merge([], ...array_column($nav['sections'], 'items')))->all()))->concat($nav['management'])->concat($nav['infrastructure'])->concat($nav['system']);

        return [
            'bar' => $apps->take(self::BAR_ITEMS)->all(),
            // Nur das Portal allein braucht kein «Mehr» (Tipp auf den Namen oben links)
            'groups' => $items->isEmpty() ? [] : array_values(array_filter($groups, fn ($g) => $g['items'])),
            'active' => $items->contains(fn ($i) => $i['active']),
            'todo' => self::sumTodos($items->pluck('todo')->all()),
        ];
    }

    /**
     * main = sichtbare easychurch-Punkte (ohne Infrastruktur) in fester Reihenfolge, für Portal, Hilfe und Tutorial.
     * Das Menü selbst steht in top (oberster Teil) und sections, so wie es unter Darstellung → Menü zusammengestellt ist; untergeordnete Punkte unter «nested».
     *
     * @return array{main: list<array>, top: list<array>, custom: list<array>, external: list<array>, plugins: list<array>, extra: list<array>, sections: list<array{key: string, label: string, items: list<array>}>, management: list<array>, infrastructure: list<array>, system: list<array>, tabs: list<array>, section: ?string, inAdmin: bool} */
    public static function for(?User $user): array
    {
        $main = [];
        $infra = [];   // Punkte des Hauptmenüs im Abschnitt «Infrastruktur»
        $section = null;
        foreach (self::main() as $item) {
            if (! empty($item['hidden']) || ! Route::has($item['route']) || ! (self::allowed($user, $item['who']) || (isset($item['alt_who']) && self::allowed($user, $item['alt_who']))) || ! (self::visible($user, 'menu.'.$item['key']) || (isset($item['alt']) && ! ($user && Gate::forUser($user)->allows('people.read') && $user->hasTier('staff')) && self::visible($user, $item['alt']))) || ($user?->isVisitor() && ! in_array($item['key'], ['portal', 'events', 'reservations', 'people'], true))) {
                continue;
            }
            $children = array_values(array_filter($item['children'], fn ($c) => Route::has($c[2]) && self::allowed($user, $c[4]) && self::visible($user, 'menu.'.$item['key'].'.'.$c[0])));
            $active = request()->routeIs(...(array) $item["active"]) && ! (isset($item["except"]) && request()->routeIs($item["except"]));
            if ($active) {
                $section = $item['key'];
            }
            $sub = $active ? self::currentSub($children) : null;
            $childTodos = array_map(fn ($c) => Todos::forRoute($user, $c[2]), $children);   // Ampel der Unterseiten: am Unterpunkt und gesammelt am Menüpunkt
            $entry = [
                'key' => $item['key'], 'label' => $item['label'], 'icon' => $item['icon'], 'url' => route($item['route'], $item['key'] === 'rota' ? \App\Modules\Rota\RotaRepo::startParams() : []), 'active' => $active, 'todo' => self::sumTodos($childTodos),
                'children' => array_map(fn ($c, $todo) => ['key' => $c[0], 'label' => $c[1], 'url' => route($c[2], $c[3]), 'active' => $c[0] === $sub, 'todo' => $todo], $children, $childTodos),
            ];
            if (($item['theme'] ?? null) === 'infrastructure') {
                $infra[] = ['todo' => Todos::forRoute($user, $item['route']), 'tile' => $item['tile'] ?? '', 'section' => \App\Support\CustomMenu::INFRASTRUCTURE] + $entry;
            } else {
                $main[] = $entry + ['section' => ''];
            }
        }

        // Plugins: je eingeschaltetes Plugin ein Menüpunkt im zugewiesenen Abschnitt (Darstellung → Menü), sichtbar mit dem Recht plugin.<id>.view (nicht über die Menü-Matrix)
        $plugins = [];
        if ($user && ! $user->isVisitor()) {
            foreach (\App\Support\Plugins\Plugins::active() as $p) {
                if (! \App\Support\Plugins\Plugins::canView($p, $user)) {
                    continue;
                }
                $active = request()->routeIs('apps.show') && request()->route('id') === $p->id;
                $section = $active ? 'plugin-'.$p->id : $section;
                $plugins[] = ['key' => 'plugin-'.$p->id, 'label' => $p->manifest['menu']['label'] ?: $p->name, 'icon' => $p->manifest['menu']['icon'] ?? 'grid', 'url' => route('apps.show', $p->id),
                    'active' => $active, 'children' => [], 'todo' => Todos::forRoute($user, 'apps.'.$p->id), 'tile' => $p->manifest['menu']['tile'] ?? '', 'section' => \App\Support\CustomMenu::pluginSection($p->id)];
            }
        }

        $groups = ['management' => [], 'infrastructure' => [], 'system' => []];
        foreach (self::admin() as $group => $items) {
            foreach ($items as $item) {
                [$route, $active, $label, $icon, $tier, $perms] = $item;
                $opens = $user && isset($item[6]) && Gate::forUser($user)->allows($item[6]);
                if (! $user || ! Route::has($route) || (! $opens && (! self::visible($user, 'menu.'.$route) || ! $user->hasTier($tier) || ($perms && ! Gate::forUser($user)->any($perms))))) {
                    continue;
                }
                $groups[$group][$route] = ['url' => route($route), 'active' => request()->routeIs($active), 'label' => $label, 'icon' => $icon, 'todo' => Todos::forRoute($user, $route),
                    'indent' => isset($groups[$group][self::INDENTED[$route] ?? ''])];   // nur eingerückt, wenn der Punkt darüber sichtbar ist
            }
        }
        $groups['management'] = array_values($groups['management']);
        $groups['infrastructure'] = array_values($groups['infrastructure']);

        // Systemadministration: Hauptpunkte mit Tabs; der Hauptpunkt führt auf den ersten sichtbaren Tab
        $pages = $groups['system'];
        $groups['system'] = [];
        $tabs = [];
        foreach (self::systemSections() as [$key, $label, $icon, $routes]) {
            $sectionTabs = self::sectionTabs($routes, $pages);
            if (! $sectionTabs) {
                continue;
            }
            $active = in_array(true, array_column($sectionTabs, 'active'), true);
            if ($active && count($sectionTabs) > 1) {
                $tabs = $sectionTabs;
            }
            $groups['system'][] = ['key' => $key, 'url' => $sectionTabs[0]['url'], 'active' => $active, 'label' => $label, 'icon' => $icon, 'todo' => self::sumTodos(array_column($sectionTabs, 'todo'))];
        }

        // Ampel am Zahnrad: Summe der offenen Aufgaben in den sichtbaren Administrationsseiten, höchste Stufe
        $todos = array_filter(array_column(array_merge($groups['management'], $groups['infrastructure'], $groups['system']), 'todo'));
        $todoSummary = $todos ? ['count' => array_sum(array_column($todos, 'count')), 'level' => in_array('red', array_column($todos, 'level'), true) ? 'red' : 'orange'] : null;

        // Eigene Menüpunkte (Darstellung → Menü) und Synology-Dienste (Anmeldung & SSO), nicht über die Menü-Matrix
        $custom = \App\Support\CustomMenu::menu($user);
        $section = collect($custom)->firstWhere('active', true) ? 'custom' : $section;
        $external = Synology::menu($user);
        $section = collect($external)->firstWhere('active', true) ? 'synology' : $section;

        // Auf die Abschnitte verteilen: Standard ist die Reihenfolge hier, unter Darstellung → Menü lässt sich alles verschieben und unterordnen
        $external = array_map(fn ($i) => $i + ['section' => \App\Support\CustomMenu::SYNOLOGY], $external);
        $layout = \App\Support\CustomMenu::arrange(array_merge($main, $infra, $external, $custom, $plugins));
        $top = array_shift($layout)['items'];
        $sections = array_map(fn ($s) => ['key' => $s['id'], 'label' => $s['label'], 'items' => $s['items']], array_values(array_filter($layout, fn ($s) => $s['items'])));
        $extra = array_filter($top, fn ($i) => ! in_array($i['key'], array_column($main, 'key'), true));

        return $groups + ['top' => $top, 'custom' => $custom, 'external' => $external, 'plugins' => $plugins, 'extra' => array_values($extra), 'sections' => $sections, 'tabs' => $tabs, 'todoSummary' => $todoSummary, 'main' => $main, 'section' => $section, 'inAdmin' => request()->routeIs('admin.*') && ($groups['management'] || $groups['infrastructure'] || $groups['system'])];
    }
}
