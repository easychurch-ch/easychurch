<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Master-Matrix der Standardrollen: Registriert (Grundrecht nach der Registrierung), Mitglied, Mitarbeiter, Leiter, Gemeindeleitung,
 * Angestellte. Die Stufe Administration hat immer alles und ist nicht editierbar.
 *
 * Die Rechte sind aufsteigend vererbt: Was Mitglied hat, haben alle Rollen rechts davon auch. Gespeichert wird deshalb je Schlüssel
 * nur die niedrigste Stufe, die ihn hat (core_level_grants).
 *
 * Schlüssel:
 *   <modul>.<objekt>.<aktion>              Recht (wie in config/permissions.php)
 *   menu.<haupt>[.<unter>] / menu.<route>  Menüpunkt sichtbar (blendet nur aus – der Zugriff selbst hängt an den Rechten)
 *   field.<entity>.<feld>.read|write       Feld sehen / ändern
 *
 * Spezialrechte: Gruppen/Teams, die als Rolle markiert sind (people_groups.is_role), erhalten eine Basisrolle (grants_level) und
 * einzelne zusätzliche Schlüssel (people_group_grants).
 */
class LevelMatrix
{
    /** Themen = Hauptmenü und die drei Bereiche der Administration; Reihenfolge wie im Menü. */
    public const THEMES = [
        'portal' => 'Portal', 'overview' => 'Übersicht', 'people' => 'Personen', 'search' => 'Personensuche', 'groups' => 'Gruppen', 'mygroups' => 'Meine Gruppen', 'events' => 'Termine',
        'reservations' => 'Reservationen', 'rota' => 'Dienstplan', 'chat' => 'Austausch', 'plugins' => 'Plugins', 'management' => 'Verwaltung', 'infrastructure' => 'Infrastruktur', 'system' => 'Systemadministration',
    ];

    /**
     * Standardstufe von Rechten, die nicht erst ab «Angestellte» gelten. Mitarbeiter sehen über die Personensuche nur Adresse und Telefon
     * und fragen E-Mail und Handy bei der Person an; die Gemeindeleitung sieht alles (Leserechte), ändert aber nur wie ein Mitarbeiter.
     */
    public const DEFAULT_LEVEL = [
        'people.search' => 'visitor',
        'people.directory.address' => 'staff', 'people.directory.phone' => 'staff', 'people.contact.request' => 'staff',
        'people.read' => 'leadership', 'people.fields.sensitive' => 'leadership', 'admin.audit' => 'leadership', 'rota.names' => 'staff', 'chat.use' => 'member',
        'reservations.behalf' => 'leadership', 'keys.view' => 'leadership',
    ];

    /** Rechte der Infrastruktur und der Systemadministration: standardmässig nur der Administrator (Angestellte sehen die Seiten nur an); in der Matrix vergebbar. */
    public const ADMIN_ONLY = ['admin.roles', 'admin.import', 'events.groups', 'reservations.resources', 'admin.system', 'admin.auth', 'admin.settings', 'admin.design', 'admin.views', 'admin.fields', 'people.groups.roles', 'chat.manage', 'admin.plugins'];

    /** Menüpunkte, die nicht schon ab «Mitglied» gelten: Infrastruktur und Systemadministration (nur ansehen) ab «Gemeindeleitung», Personensuche ab «Registriert». */
    public static function menuDefaultLevel(string $key): string
    {
        $main = explode('.', $key)[1] ?? '';
        if (in_array($main, ['portal', 'events', 'reservations', 'search'], true)) {
            return 'visitor';
        }

        return in_array($key, Navigation::systemMenuKeys(), true) ? 'leadership' : 'member';
    }

    /** Thema je Recht (alles andere: Verwaltung). */
    private const RIGHT_THEME = [
        'people.search' => 'search', 'people.directory.address' => 'search', 'people.directory.phone' => 'search', 'people.contact.request' => 'search', 'people.read' => 'people', 'people.write' => 'people', 'people.restore' => 'people', 'people.import' => 'people',
        'people.export' => 'people', 'people.fields.sensitive' => 'people', 'people.groups' => 'groups', 'people.groups.approve' => 'groups', 'people.groups.roles' => 'groups', 'people.changes.approve' => 'people', 'people.contact.approve' => 'people',
        'events.write' => 'events', 'reservations.manage' => 'reservations', 'reservations.behalf' => 'reservations',
        'rota.write' => 'rota', 'rota.names' => 'rota', 'chat.use' => 'chat', 'chat.manage' => 'chat',
        'admin.roles' => 'system', 'admin.import' => 'system', 'events.groups' => 'system', 'reservations.resources' => 'infrastructure', 'keys.view' => 'infrastructure', 'keys.assign' => 'infrastructure', 'admin.system' => 'system', 'admin.auth' => 'system', 'admin.settings' => 'system', 'admin.design' => 'system', 'admin.views' => 'system', 'admin.fields' => 'system', 'admin.plugins' => 'system',
    ];

    /** @return list<string> */
    public static function levels(): array
    {
        return User::LEVELS;
    }

    /** Rollen, die einer Gruppe als Basisrolle zugewiesen werden können (ohne «Registriert»). @return list<string> */
    public static function baseRoles(): array
    {
        return array_slice(User::LEVELS, 1);
    }

    /**
     * Alle Zeilen der Matrix nach Thema gegliedert, schwache Rechte oben, sensible unten.
     *
     * @return array<string, array{title: string, rows: list<array{key: string, label: string, kind: string, sensitive: bool, hint?: string}>}>
     */
    public static function catalog(): array
    {
        $themes = [];
        foreach (self::THEMES as $id => $title) {
            $themes[$id] = ['title' => $title, 'menu' => [], 'weak' => [], 'strong' => []];
        }
        foreach (Navigation::catalog() as $m) {
            $themes[$m['theme']]['menu'][] = ['key' => $m['key'], 'label' => $m['label'], 'kind' => 'menu', 'sensitive' => false];
        }
        foreach (config('permissions') as $key => $d) {
            $theme = self::RIGHT_THEME[$key] ?? (str_starts_with((string) $key, 'plugin.') ? 'plugins' : 'management');
            $row = ['key' => $key, 'label' => $d['label'], 'kind' => 'right', 'sensitive' => (bool) ($d['sensitive'] ?? false), 'hint' => $key];
            $themes[$theme][$row['sensitive'] ? 'strong' : 'weak'][] = $row;
        }
        foreach (config('field_access') as $entity => $def) {
            foreach ($def['fields'] as $f => $fd) {
                $sens = (bool) ($fd['sensitive'] ?? false);
                foreach (['read' => 'sehen', 'write' => 'ändern'] as $mode => $verb) {
                    $themes['people'][$sens ? 'strong' : 'weak'][] = ['key' => FieldAccess::key($entity, $f, $mode), 'label' => "Feld {$fd['label']} {$verb}", 'kind' => 'field', 'sensitive' => $sens];
                }
            }
        }
        $out = [];
        foreach ($themes as $id => $t) {
            $out[$id] = ['title' => $t['title'], 'rows' => array_merge($t['menu'], $t['weak'], $t['strong'])];
        }

        return $out;
    }

    /** @return list<string> alle gültigen Schlüssel */
    public static function allKeys(): array
    {
        $keys = [];
        foreach (self::catalog() as $t) {
            array_push($keys, ...array_column($t['rows'], 'key'));
        }

        return $keys;
    }

    /** Index der Stufe in der Reihenfolge (Registriert = 0). Unbekannt: 0. */
    public static function rank(?string $level): int
    {
        $i = array_search($level, User::LEVELS, true);

        return $i === false ? 0 : $i;
    }

    /** Alle Stufen bis und mit dieser (Vererbung nach rechts). @return list<string> */
    public static function upTo(string $level): array
    {
        return array_slice(User::LEVELS, 0, self::rank($level) + 1);
    }

    /** @return array<string, string> Schlüssel → niedrigste Stufe, die ihn hat */
    public static function lowest(): array
    {
        $out = [];
        foreach (DB::table('core_level_grants')->get() as $r) {
            if (! isset($out[$r->key]) || self::rank($r->level) < self::rank($out[$r->key])) {
                $out[$r->key] = $r->level;
            }
        }

        return $out;
    }

    /** Gruppen/Teams, die als Rolle markiert sind, mit Basisrolle und zusätzlichen Schlüsseln. @return list<object> */
    public static function roleGroups(): array
    {
        $extra = DB::table('people_group_grants')->get()->groupBy('group_id');
        $members = DB::table('people_group_members')->selectRaw('group_id, count(*) n')->groupBy('group_id')->pluck('n', 'group_id');

        return DB::table('people_groups')->where('is_role', true)->orderBy('name')->get(['id', 'name', 'is_team', 'is_active', 'grants_level'])
            ->map(fn ($g) => (object) ((array) $g + ['extra' => ($extra[$g->id] ?? collect())->pluck('key')->all(), 'members' => (int) ($members[$g->id] ?? 0)]))->all();
    }

    /**
     * Ausgangsstand, der das bisherige Verhalten abbildet (je Schlüssel die niedrigste Stufe): Registrierte sehen Portal, Termine und
     * Reservationen; ab Mitglied alle übrigen Menüpunkte (die Rechte entscheiden weiterhin über den Zugriff); ab Mitarbeiter die nicht
     * sensiblen Personenfelder. Rechte selbst vergibt bis dahin nur die Rolle.
     *
     * @return list<array{level: string, key: string}>
     */
    public static function defaults(): array
    {
        $rows = [];
        foreach (Navigation::catalog() as $m) {
            $rows[] = ['level' => self::menuDefaultLevel($m['key']), 'key' => $m['key']];
        }
        // Rechte: alle, auch die sensiblen, ab «Angestellte»; die Matrix ändert nur der Administrator
        foreach (array_keys(config('permissions')) as $key) {
            // Plugin-Rechte haben keinen Ausgangsstand: Wer ein Plugin sieht, bestimmt die Systemadministration in der Matrix
            if (in_array($key, self::ADMIN_ONLY, true) || str_starts_with((string) $key, 'plugin.')) {
                continue;
            }
            $rows[] = ['level' => self::DEFAULT_LEVEL[$key] ?? 'employee', 'key' => $key];
        }
        foreach (config('field_access') as $entity => $def) {
            foreach ($def['fields'] as $f => $fd) {
                if ($fd['sensitive'] ?? false) {
                    continue;
                }
                $rows[] = ['level' => 'staff', 'key' => FieldAccess::key($entity, $f, 'read')];
                $rows[] = ['level' => 'staff', 'key' => FieldAccess::key($entity, $f, 'write')];
            }
        }

        return $rows;
    }

    /** Ausgangsstand (neu) einspielen: bei der Installation und nach einem Werkreset. */
    public static function seedDefaults(): void
    {
        DB::table('core_level_grants')->truncate();
        foreach (array_chunk(self::defaults(), 200) as $chunk) {
            DB::table('core_level_grants')->insert($chunk);
        }
        Permissions::flush();
    }

    /** Je Schlüssel nur die niedrigste Stufe behalten (nach Vererbung genügt sie). */
    public static function normalize(): void
    {
        foreach (self::lowest() as $key => $level) {
            DB::table('core_level_grants')->where('key', $key)->where('level', '<>', $level)->delete();
        }
    }

    /**
     * Matrix speichern (nur Administrator). Je Schlüssel zählt die niedrigste angehakte Stufe, alle rechts davon erben sie.
     * Ändern schliesst Sehen ein. Gibt die Änderungen je Stufe zurück (nach Vererbung).
     *
     * @param  array<string, list<string>>  $selected  Stufe → angehakte Schlüssel
     * @return array<string, array{added: list<string>, removed: list<string>}>
     */
    public static function save(array $selected): array
    {
        $valid = array_flip(self::allKeys());
        $before = self::lowest();
        $min = [];
        foreach (self::levels() as $level) {
            foreach ($selected[$level] ?? [] as $k) {
                if (isset($valid[$k]) && (! isset($min[$k]) || self::rank($level) < self::rank($min[$k]))) {
                    $min[$k] = $level;
                }
            }
        }
        foreach ($min as $k => $level) {   // Ändern schliesst Sehen ein
            if (str_starts_with($k, 'field.') && str_ends_with($k, '.write')) {
                $read = substr($k, 0, -6).'.read';
                if (! isset($min[$read]) || self::rank($level) < self::rank($min[$read])) {
                    $min[$read] = $level;
                }
            }
        }
        $changes = [];
        DB::transaction(function () use ($min, $before, &$changes) {
            foreach (self::levels() as $level) {
                $r = self::rank($level);
                $was = array_keys(array_filter($before, fn ($l) => self::rank($l) <= $r));
                $now = array_keys(array_filter($min, fn ($l) => self::rank($l) <= $r));
                $added = array_values(array_diff($now, $was));
                $removed = array_values(array_diff($was, $now));
                if ($added || $removed) {
                    sort($added);
                    sort($removed);
                    $changes[$level] = ['added' => $added, 'removed' => $removed];
                }
            }
            DB::table('core_level_grants')->whereIn('key', array_unique(array_merge(array_keys($before), array_keys($min))))->delete();
            foreach ($min as $k => $level) {
                DB::table('core_level_grants')->insert(['level' => $level, 'key' => $k]);
            }
        });
        Permissions::flush();

        return $changes;
    }

    /**
     * Spezialrechte einer Gruppe speichern: Basisrolle (Ausgangslage) und zusätzliche Schlüssel. Was die Basisrolle schon vererbt,
     * wird nicht doppelt gespeichert.
     *
     * @param  list<string>  $keys
     * @return array{base: array{from: ?string, to: ?string}, added: list<string>, removed: list<string>}
     */
    public static function saveGroup(string $groupId, ?string $base, array $keys): array
    {
        $base = in_array($base, self::baseRoles(), true) ? $base : null;
        $valid = array_flip(self::allKeys());
        $inherited = $base ? self::inheritedKeys($base) : [];
        $keys = array_values(array_unique(array_filter($keys, fn ($k) => isset($valid[$k]) && ! isset($inherited[$k]))));
        foreach ($keys as $k) {
            if (str_starts_with($k, 'field.') && str_ends_with($k, '.write')) {
                $read = substr($k, 0, -6).'.read';
                if (isset($valid[$read]) && ! isset($inherited[$read])) {
                    $keys[] = $read;
                }
            }
        }
        $keys = array_values(array_unique($keys));
        $old = DB::table('people_group_grants')->where('group_id', $groupId)->pluck('key')->all();
        $oldBase = DB::table('people_groups')->where('id', $groupId)->value('grants_level');
        DB::transaction(function () use ($groupId, $base, $keys) {
            DB::table('people_groups')->where('id', $groupId)->update(['grants_level' => $base, 'updated_at' => now()]);
            DB::table('people_group_grants')->where('group_id', $groupId)->delete();
            foreach ($keys as $k) {
                DB::table('people_group_grants')->insert(['group_id' => $groupId, 'key' => $k]);
            }
        });
        Permissions::flush();
        AccessLevel::reapplyGroup($groupId);
        $added = array_values(array_diff($keys, $old));
        $removed = array_values(array_diff($old, $keys));
        sort($added);
        sort($removed);

        return ['base' => ['from' => $oldBase, 'to' => $base], 'added' => $added, 'removed' => $removed];
    }

    /** Schlüssel, die eine Rolle (inkl. Vererbung) hat. @return array<string, true> */
    public static function inheritedKeys(string $level): array
    {
        $rank = self::rank($level);
        $out = [];
        foreach (self::lowest() as $k => $l) {
            if (self::rank($l) <= $rank) {
                $out[$k] = true;
            }
        }

        return $out;
    }
}
