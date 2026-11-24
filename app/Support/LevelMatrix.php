<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Master-Matrix der Freischaltstufen: Besucher, Mitglied, Mitarbeiter, Leiter, Angestellte, Gemeindeleitung
 * (die Stufe Administration hat immer alles und ist nicht editierbar).
 *
 * Einträge in core_level_grants (Stufe, Schlüssel):
 *   <modul>.<objekt>.<aktion>              Recht (wie in Rollen, config/permissions.php)
 *   menu.<haupt>[.<unter>] / menu.admin.*  Menüpunkt sichtbar (blendet nur aus – der Zugriff selbst hängt an den Rechten)
 *   field.<entity>.<feld>.read|write       Feld sehen / ändern
 */
class LevelMatrix
{
    /** @return list<string> */
    public static function levels(): array
    {
        return User::LEVELS;
    }

    /** Recht, Menüpunkt und Feld je Schlüssel gruppiert für die Anzeige. @return array{permissions: array, menu: array, fields: array} */
    public static function catalog(): array
    {
        $permissions = collect(config('permissions'))->map(fn ($d, $k) => ['key' => $k, 'label' => $d['label'], 'sensitive' => (bool) ($d['sensitive'] ?? false)])
            ->groupBy(fn ($d, $k) => config("permissions.{$k}.module"))->all();

        $fields = [];
        foreach (config('field_access') as $entity => $def) {
            foreach ($def['fields'] as $f => $fd) {
                $fields[$def['label']][] = ['field' => $f, 'label' => $fd['label'], 'sensitive' => (bool) ($fd['sensitive'] ?? false),
                    'read' => FieldAccess::key($entity, $f, 'read'), 'write' => FieldAccess::key($entity, $f, 'write')];
            }
        }

        return ['permissions' => $permissions, 'menu' => Navigation::catalog(), 'fields' => $fields];
    }

    /** @return list<string> alle gültigen Schlüssel */
    public static function allKeys(): array
    {
        $c = self::catalog();
        $keys = array_keys(config('permissions'));
        foreach ($c['menu'] as $items) {
            array_push($keys, ...array_column($items, 'key'));
        }
        foreach ($c['fields'] as $rows) {
            foreach ($rows as $r) {
                array_push($keys, $r['read'], $r['write']);
            }
        }

        return $keys;
    }

    /** Gruppen/Teams, die eine Rolle erteilen. @return array<string, list<object>> Stufe → Gruppen */
    public static function groupsByLevel(): array
    {
        return DB::table('people_groups')->whereNotNull('grants_level')->orderBy('name')->get(['id', 'name', 'is_team', 'is_active', 'grants_level'])->groupBy('grants_level')->map->all()->all();
    }

    /** @return array<string, array<string, true>> Stufe → Schlüssel → true */
    public static function grants(): array
    {
        $out = array_fill_keys(self::levels(), []);
        foreach (DB::table('core_level_grants')->get() as $r) {
            $out[$r->level][$r->key] = true;
        }

        return $out;
    }

    /**
     * Ausgangsstand, der das bisherige Verhalten abbildet: Besucher sehen Portal, Termine und Reservationen; alle anderen Stufen alle
     * Menüpunkte (die Rechte entscheiden weiterhin über den Zugriff); Mitarbeiter-Stufen sehen und ändern die nicht sensiblen Personenfelder.
     * Rechte selbst vergibt bis dahin nur die Rolle.
     *
     * @return list<array{level: string, key: string}>
     */
    public static function defaults(): array
    {
        $rows = [];
        $menu = Navigation::catalog();
        $visitorMain = ['portal', 'events', 'reservations'];
        foreach (self::levels() as $level) {
            foreach ($menu as $items) {
                foreach ($items as $m) {
                    $main = explode('.', $m['key'])[1] ?? '';
                    if ($level === 'visitor' && ! in_array($main, $visitorMain, true)) {
                        continue;
                    }
                    $rows[] = ['level' => $level, 'key' => $m['key']];
                }
            }
            if (in_array($level, ['staff', 'leader', 'employee', 'leadership'], true)) {
                foreach (config('field_access') as $entity => $def) {
                    foreach ($def['fields'] as $f => $fd) {
                        if ($fd['sensitive'] ?? false) {
                            continue;
                        }
                        $rows[] = ['level' => $level, 'key' => FieldAccess::key($entity, $f, 'read')];
                        $rows[] = ['level' => $level, 'key' => FieldAccess::key($entity, $f, 'write')];
                    }
                }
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

    /**
     * Matrix speichern (nur Administrator). Ändern schliesst Sehen ein. Gibt die Änderungen je Stufe zurück.
     *
     * @param  array<string, list<string>>  $selected  Stufe → Schlüssel
     * @return array<string, array{added: list<string>, removed: list<string>}>
     */
    public static function save(array $selected): array
    {
        $valid = array_flip(self::allKeys());
        $before = self::grants();
        $changes = [];
        DB::transaction(function () use ($selected, $valid, $before, &$changes) {
            foreach (self::levels() as $level) {
                $keys = array_values(array_unique(array_filter($selected[$level] ?? [], fn ($k) => isset($valid[$k]))));
                foreach ($keys as $k) {
                    if (str_ends_with($k, '.write') && str_starts_with($k, 'field.')) {
                        $keys[] = substr($k, 0, -6).'.read';
                    }
                }
                $keys = array_values(array_unique($keys));
                $old = array_keys($before[$level]);
                $added = array_values(array_diff($keys, $old));
                $removed = array_values(array_diff($old, $keys));
                if (! $added && ! $removed) {
                    continue;
                }
                DB::table('core_level_grants')->where('level', $level)->whereIn('key', $removed)->delete();
                foreach ($added as $k) {
                    DB::table('core_level_grants')->insert(['level' => $level, 'key' => $k]);
                }
                sort($added);
                sort($removed);
                $changes[$level] = ['added' => $added, 'removed' => $removed];
            }
        });
        Permissions::flush();

        return $changes;
    }
}
