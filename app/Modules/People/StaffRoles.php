<?php

namespace App\Modules\People;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Auswahl «Mitarbeiter» über dem Gruppenfilter der Personenliste: wer in einem Team mitarbeitet oder es leitet, und wer eine Kleingruppe leitet.
 * Es zählen nur aktive Teams (people_groups.is_team) und aktive Kleingruppen. Gewöhnliche Gruppen haben keine offizielle Leitung und zählen nie.
 */
final class StaffRoles
{
    /** Schlüssel => Beschriftung, in der Reihenfolge der Auswahl. */
    public const OPTIONS = ['staff' => 'Mitarbeiter', 'leader' => 'Leiter', 'deputy' => 'Leiter Stellvertreter', 'small' => 'Kleingruppenleiter'];

    /** Rollen im Team je Schlüssel (leer = jede). */
    private const TEAM_ROLES = ['staff' => '', 'leader' => " and stm.role = 'leader'", 'deputy' => " and stm.role = 'deputy'"];

    /** Gültige Schlüssel eines Filterwerts («leader,deputy»), in fester Reihenfolge. @return list<string> */
    public static function keys(mixed $filter): array
    {
        return array_values(array_intersect(array_keys(self::OPTIONS), is_array($filter) ? $filter : explode(',', (string) $filter)));
    }

    /** Bedingung für eine Person (people_persons as p). */
    private static function sql(string $key): string
    {
        return $key === 'small'
            // Leiter und Stellvertreter, wie bei der Gruppe «Kleingruppen-Leiter» (SmallGroupLeaderGroup)
            ? "exists (select 1 from people_small_group_members ssm join people_small_groups ssg on ssg.id = ssm.small_group_id where ssm.person_id = p.id and ssg.is_active = 1 and ssm.role in ('leader', 'deputy'))"
            : 'exists (select 1 from people_group_members stm join people_groups stg on stg.id = stm.group_id where stm.person_id = p.id and stg.is_team = 1 and stg.is_active = 1'.self::TEAM_ROLES[$key].')';
    }

    /** Spalte «Mitarbeit»: alle zutreffenden Bezeichnungen. */
    public static function columnSql(): string
    {
        return "nullif(concat_ws(', ', ".implode(', ', array_map(fn ($k) => 'if('.self::sql($k).", '".self::OPTIONS[$k]."', null)", array_keys(self::OPTIONS))).'), \'\')';
    }

    /** Filter: Personen, auf die mindestens eine gewählte Angabe zutrifft. */
    public static function filter(Builder $q, string $value): void
    {
        if ($keys = self::keys($value)) {
            $q->whereRaw('('.implode(' or ', array_map(self::sql(...), $keys)).')');
        }
    }

    /** Anzahl Personen je Auswahl, wie die Liste ohne weitere Filter sie zeigt. @return array<string, int> */
    public static function counts(): array
    {
        $row = DB::table('people_persons as p')->whereNull('p.deleted_at')->where('p.status', '<>', 'anonymized')
            ->selectRaw(implode(', ', array_map(fn ($k) => 'coalesce(sum('.self::sql($k)."), 0) as `{$k}`", array_keys(self::OPTIONS))))->first();

        return array_map('intval', (array) $row);
    }
}
