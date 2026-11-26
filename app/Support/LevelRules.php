<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Regeln für die Standardrollen (Mitglied … Gemeindeleitung). Eine Person erhält eine Rolle, wenn ihre Regel zutrifft:
 * Bedingungen auf Personenfeldern (=, <>, like) und/oder auf Gruppenmitgliedschaften (auch mit Untergruppen, nur als Leiter/Stellvertreter).
 * Je Rolle verknüpft «match» die Bedingungen mit ODER (any) oder UND (all). Trifft mehr als eine Regel zu, gilt die höchste;
 * fällt eine weg, gilt automatisch die nächsttiefere zutreffende – bis «Registriert».
 *
 * Gruppen werden über den Namen angesprochen (alle Gruppen dieses Namens, optional samt Untergruppen). So bestehen die Regeln schon vor der Migration.
 * Neu berechnet wird, wenn eine Person gespeichert wird, sich Gruppenmitglieder ändern, Gruppen umbenannt/verschoben/gelöscht werden und wenn eine Regel sich ändert.
 * Trifft eine Regel zu und die Person hat noch kein Konto, wird still ein Konto ohne Passwort angelegt (users.auto_created); das Onboarding folgt später.
 */
class LevelRules
{
    /** Personenfelder für Bedingungen (ohne sensible Felder). */
    public const FIELDS = [
        'status' => 'Status', 'gender' => 'Geschlecht', 'salutation' => 'Anrede', 'marital_status' => 'Zivilstand', 'household_role' => 'Rolle im Haushalt',
        'first_name' => 'Vorname', 'last_name' => 'Nachname', 'company' => 'Firma', 'department' => 'Abteilung', 'mailing_preference' => 'Versandart',
        'monthly_mailing' => 'Monatsversand (1/0)', 'joined_on' => 'Eintritt', 'left_on' => 'Austritt', 'baptized_on' => 'Taufe',
    ];

    public const OPS = ['=' => 'ist gleich', '<>' => 'ist nicht gleich', 'like' => 'enthält / like (% als Platzhalter)'];

    public const ROLES = ['any' => 'beliebige Rolle', 'lead' => 'Leiter oder Stellvertreter', 'leader' => 'nur Leiter', 'deputy' => 'nur Stellvertreter'];

    /** Standardregeln gemäss Konzept: Mitgliedschaft in «Mitglieder», Mitarbeit im ganzen Baum «Mitarbeiter», Leitung in irgendeiner Gruppe, «GL», «Angestellte». */
    public static function defaults(): array
    {
        $g = fn (string $name, bool $children = false, string $role = 'any') => ['type' => 'group', 'group' => $name, 'children' => $children, 'role' => $role];

        return [
            'member' => ['match' => 'any', 'conditions' => [$g('Mitglieder')]],
            'staff' => ['match' => 'any', 'conditions' => [$g('Mitarbeiter', true), ['type' => 'small_group', 'group' => '', 'role' => 'lead']]],   // inkl. Leitung einer Kleingruppe
            'leader' => ['match' => 'any', 'conditions' => [$g('', false, 'lead')]],
            'employee' => ['match' => 'any', 'conditions' => [$g('Angestellte')]],
            'leadership' => ['match' => 'any', 'conditions' => [$g('GL')]],
        ];
    }

    /** Fehlende Regeln mit den Standardregeln anlegen (bestehende bleiben). */
    public static function seedDefaults(): void
    {
        foreach (self::defaults() as $level => $r) {
            DB::table('core_level_rules')->insertOrIgnore(['level' => $level, 'match' => $r['match'], 'conditions' => json_encode($r['conditions']), 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /** @return array<string, array{match: string, conditions: list<array>}> */
    public static function all(): array
    {
        $out = [];
        foreach (DB::table('core_level_rules')->get() as $r) {
            $out[$r->level] = ['match' => $r->match, 'conditions' => json_decode($r->conditions, true) ?: []];
        }

        return $out;
    }

    /** Bedingungen bereinigen: nur bekannte Typen, Felder und Operatoren. @return list<array> */
    public static function sanitize(array $conditions): array
    {
        $out = [];
        foreach ($conditions as $c) {
            $c = (array) $c;
            if (($c['type'] ?? '') === 'field' && isset(self::FIELDS[$c['field'] ?? '']) && isset(self::OPS[$c['op'] ?? ''])) {
                $out[] = ['type' => 'field', 'field' => $c['field'], 'op' => $c['op'], 'value' => mb_substr(trim((string) ($c['value'] ?? '')), 0, 190)];
            } elseif (($c['type'] ?? '') === 'small_group') {
                $out[] = ['type' => 'small_group', 'group' => mb_substr(trim((string) ($c['group'] ?? '')), 0, 120), 'role' => isset(self::ROLES[$c['role'] ?? '']) ? $c['role'] : 'any'];
            } elseif (($c['type'] ?? '') === 'group') {
                $out[] = ['type' => 'group', 'group' => mb_substr(trim((string) ($c['group'] ?? '')), 0, 120), 'children' => filter_var($c['children'] ?? false, FILTER_VALIDATE_BOOLEAN),
                    'role' => isset(self::ROLES[$c['role'] ?? '']) ? $c['role'] : 'any'];
            }
        }

        return $out;
    }

    /**
     * Regel einer Stufe speichern und alle Personen neu berechnen.
     *
     * @return array{from: array, to: array}
     */
    public static function save(string $level, string $match, array $conditions): array
    {
        abort_unless(isset(self::defaults()[$level]), 422);
        $before = self::all()[$level] ?? ['match' => 'any', 'conditions' => []];
        $after = ['match' => $match === 'all' ? 'all' : 'any', 'conditions' => self::sanitize($conditions)];
        DB::table('core_level_rules')->updateOrInsert(['level' => $level], ['match' => $after['match'], 'conditions' => json_encode($after['conditions']), 'updated_at' => now(), 'created_at' => now()]);
        if ($before !== $after) {
            self::syncAll();
        }

        return ['from' => $before, 'to' => $after];
    }

    /** Gruppen, Regeln und (für Massenläufe) Mitgliedschaften einmal laden. */
    private static function context(bool $withMembers = false): array
    {
        $groups = DB::table('people_groups')->get(['id', 'name', 'parent_id']);
        $byName = [];
        $children = [];
        foreach ($groups as $g) {
            $byName[mb_strtolower(trim($g->name))][] = $g->id;
            if ($g->parent_id) {
                $children[$g->parent_id][] = $g->id;
            }
        }
        $ctx = ['rules' => self::all(), 'byName' => $byName, 'children' => $children, 'members' => null, 'small' => null];
        if ($withMembers) {
            $ctx['members'] = [];
            foreach (DB::table('people_group_members')->get(['person_id', 'group_id', 'role']) as $m) {
                $ctx['members'][$m->person_id][] = [$m->group_id, $m->role];
            }
            $ctx['small'] = [];
            foreach (DB::table('people_small_group_members as m')->join('people_small_groups as s', 's.id', '=', 'm.small_group_id')->get(['m.person_id', 's.name', 'm.role']) as $m) {
                $ctx['small'][$m->person_id][] = [mb_strtolower(trim($m->name)), $m->role];
            }
        }

        return $ctx;
    }

    private static function groupSet(string $name, bool $children, array $ctx): array
    {
        $ids = $ctx['byName'][mb_strtolower(trim($name))] ?? [];
        if (! $children) {
            return $ids;
        }
        $all = [];
        $stack = $ids;
        while ($stack) {
            $id = array_pop($stack);
            if (isset($all[$id])) {
                continue;
            }
            $all[$id] = true;
            array_push($stack, ...($ctx['children'][$id] ?? []));
        }

        return array_keys($all);
    }

    private static function memberships(string $personId, array $ctx): array
    {
        if ($ctx['members'] !== null) {
            return $ctx['members'][$personId] ?? [];
        }

        return DB::table('people_group_members')->where('person_id', $personId)->get(['group_id', 'role'])->map(fn ($m) => [$m->group_id, $m->role])->all();
    }

    private static function smallMemberships(string $personId, array $ctx): array
    {
        if ($ctx['small'] !== null) {
            return $ctx['small'][$personId] ?? [];
        }

        return DB::table('people_small_group_members as m')->join('people_small_groups as s', 's.id', '=', 'm.small_group_id')->where('m.person_id', $personId)->get(['s.name', 'm.role'])->map(fn ($m) => [mb_strtolower(trim($m->name)), $m->role])->all();
    }

    private static function roleFits(string $want, string $role): bool
    {
        return $want === 'any' || ($want === 'lead' && in_array($role, ['leader', 'deputy'], true)) || $want === $role;
    }

    private static function fieldMatches(object $person, array $c): bool
    {
        $have = mb_strtolower(trim((string) ($person->{$c['field']} ?? '')));
        $want = mb_strtolower($c['value']);

        return match ($c['op']) {
            '=' => $have === $want,
            '<>' => $have !== $want,
            default => (bool) preg_match('/^'.str_replace(['%', '_'], ['.*', '.'], preg_quote($want, '/')).'$/su', $have),
        };
    }

    private static function conditionMatches(array $c, object $person, array $members, array $ctx): bool
    {
        if ($c['type'] === 'field') {
            return self::fieldMatches($person, $c);
        }
        if ($c['type'] === 'small_group') {
            foreach (self::smallMemberships($person->id, $ctx) as [$name, $role]) {
                if (($c['group'] === '' || $name === mb_strtolower(trim($c['group']))) && self::roleFits($c['role'], $role)) {
                    return true;
                }
            }

            return false;
        }
        $set = $c['group'] === '' ? null : array_flip(self::groupSet($c['group'], (bool) $c['children'], $ctx));
        foreach ($members as [$gid, $role]) {
            if ($set !== null && ! isset($set[$gid])) {
                continue;
            }
            if ($c['role'] === 'any' || ($c['role'] === 'lead' && in_array($role, ['leader', 'deputy'], true)) || $c['role'] === $role) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> alle Stufen, deren Regel für die Person zutrifft (ohne «Registriert») */
    private static function levelsOf(object $person, array $ctx): array
    {
        $members = self::memberships($person->id, $ctx);
        $out = [];
        foreach ($ctx['rules'] as $level => $rule) {
            if (! $rule['conditions']) {
                continue;
            }
            $hits = array_map(fn ($c) => self::conditionMatches($c, $person, $members, $ctx), $rule['conditions']);
            if ($rule['match'] === 'all' ? ! in_array(false, $hits, true) : in_array(true, $hits, true)) {
                $out[] = $level;
            }
        }

        return $out;
    }

    /** @return list<string> Stufen, die die Regeln einer Person zuweisen (leer = nur «Registriert») */
    public static function levelsFor(string $personId): array
    {
        $person = DB::table('people_persons')->where('id', $personId)->whereNull('deleted_at')->first();

        return $person ? self::levelsOf($person, self::context()) : [];
    }

    /** Regeln für eine Person auswerten: Konto bei Bedarf anlegen, Stufe nachrechnen. */
    public static function sync(string $personId, ?array $ctx = null): void
    {
        $ctx ??= self::context();
        $person = DB::table('people_persons')->where('id', $personId)->first();
        if (! $person || $person->deleted_at || $person->status === 'anonymized') {
            return;
        }
        $user = $person->user_id ? User::find($person->user_id) : null;
        if (! $user && self::levelsOf($person, $ctx)) {
            $user = self::createLogin($person);
        }
        if ($user) {
            AccessLevel::apply($user);
        }
    }

    /** @param iterable<string> $personIds */
    public static function syncMany(iterable $personIds): void
    {
        $ctx = self::context();
        foreach (array_unique(is_array($personIds) ? $personIds : iterator_to_array($personIds, false)) as $id) {
            self::sync((string) $id, $ctx);
        }
    }

    /** Alle Personen neu berechnen (Regel geändert, Gruppe umbenannt/verschoben/gelöscht, Migration). */
    public static function syncAll(): int
    {
        $ctx = self::context(withMembers: true);
        $n = 0;
        foreach (DB::table('people_persons')->whereNull('deleted_at')->where('status', '<>', 'anonymized')->pluck('id') as $id) {
            self::sync($id, $ctx);
            $n++;
        }

        return $n;
    }

    /** Konto ohne Passwort und ohne Mail anlegen und mit der Person verknüpfen. */
    private static function createLogin(object $person): User
    {
        $base = Str::slug(trim("{$person->first_name} {$person->last_name}"), '.') ?: 'benutzer';
        $name = $base;
        for ($i = 2; User::where('username', $name)->exists(); $i++) {
            $name = $base.$i;
        }
        $email = DB::table('people_contacts')->where('person_id', $person->id)->where('type', 'email')->orderByDesc('preferred')->value('value');
        $email = $email ? Str::lower(trim($email)) : null;
        if ($email && User::where('email', $email)->exists()) {
            $email = null;
        }
        $user = new User;
        $user->forceFill(['username' => $name, 'name' => trim("{$person->first_name} {$person->last_name}"), 'email' => $email, 'tier' => 'community', 'level' => 'visitor',
            'auto_created' => true, 'email_verified_at' => null, 'password' => null])->save();
        DB::table('people_persons')->where('id', $person->id)->update(['user_id' => $user->id]);
        Audit::log('user', (string) $user->id, 'created', ['username' => ['from' => null, 'to' => $name], 'via' => ['from' => null, 'to' => 'level_rule'], 'person' => ['from' => null, 'to' => $person->id]]);

        return $user;
    }
}
