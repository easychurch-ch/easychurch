<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Passende Person in der Datenbank zu jedem Synology-Benutzer (Spalte «Person in Datenbank»). Nur Anzeige, es wird nichts verknüpft.
 * Reihenfolge: Person des easychurch-Kontos mit demselben Benutzernamen, sonst E-Mail-Adresse und/oder Vor- und Nachname.
 * Teilen sich mehrere Personen die Adresse, entscheidet der Name (wie PersonMatch); bleibt es unklar, gilt «mehrdeutig» ohne Person.
 */
class SynologyPersonMatch
{
    public const KINDS = ['account', 'both', 'email', 'name', 'ambiguous', 'none'];

    /** Alle Treffer neu bestimmen; schreibt nur geänderte Zeilen. */
    public static function refresh(): void
    {
        $rows = DB::table('core_synology_users')->get(['id', 'username', 'name', 'email', 'person_id', 'person_match']);
        if ($rows->isEmpty()) {
            return;
        }
        $persons = DB::table('people_persons')->whereNull('deleted_at')->where('status', '<>', 'anonymized')->get(['id', 'first_name', 'last_name', 'user_id'])->keyBy('id');
        $byName = $byEmail = [];
        foreach ($persons as $p) {
            $byName[self::norm("{$p->first_name} {$p->last_name}")][$p->id] = $p;
            $byName[self::norm("{$p->last_name} {$p->first_name}")][$p->id] = $p;
        }
        foreach (DB::table('people_contacts')->where('type', 'email')->whereNotNull('person_id')->get(['person_id', 'value']) as $c) {
            if ($p = $persons->get($c->person_id)) {
                $byEmail[Str::lower(trim((string) $c->value))][$p->id] = $p;
            }
        }
        $byUser = $persons->whereNotNull('user_id')->keyBy('user_id');
        $accounts = DB::table('users')->whereNotNull('oidc_sub')->pluck('id', DB::raw('lower(username)'));

        foreach ($rows as $r) {
            $linked = $byUser->get($accounts[mb_strtolower($r->username)] ?? 0);
            [$person, $kind] = $linked ? [$linked->id, 'account'] : self::find($r, $byEmail, $byName);
            if ($person !== $r->person_id || $kind !== $r->person_match) {
                DB::table('core_synology_users')->where('id', $r->id)->update(['person_id' => $person, 'person_match' => $kind]);
            }
        }
    }

    /** @return array{0: ?string, 1: string} Person und Art des Treffers */
    private static function find(object $row, array $byEmail, array $byName): array
    {
        $email = $row->email ? ($byEmail[Str::lower(trim($row->email))] ?? []) : [];
        $display = self::norm((string) $row->name);
        $name = $display !== '' ? ($byName[$display] ?? []) : [];
        $both = array_intersect_key($email, $name);
        if (count($both) === 1) {
            return [array_key_first($both), 'both'];
        }
        if (count($email) > 1) {   // gemeinsame Adresse (Familie): nach dem Vornamen entscheiden
            $login = self::norm($row->username);
            $email = array_filter($both ?: $email, function ($p) use ($login, $display) {
                $first = self::norm($p->first_name);

                return $first !== '' && (str_starts_with($login, $first) || in_array($first, explode(' ', $display), true));
            });

            return count($email) === 1 ? [array_key_first($email), 'email'] : [null, 'ambiguous'];
        }
        if ($email) {
            return [array_key_first($email), 'email'];
        }

        return match (count($name)) {
            0 => [null, 'none'],
            1 => [array_key_first($name), 'name'],
            default => [null, 'ambiguous'],
        };
    }

    private static function norm(string $s): string
    {
        return Str::squish(Str::lower(Str::ascii($s)));
    }
}
