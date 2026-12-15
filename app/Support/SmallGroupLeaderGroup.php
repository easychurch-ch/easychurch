<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Die Gruppe «Kleingruppen-Leiter» (in kOOL «HK-Leiter»): alle, die aktiv Kleingruppen leiten, stellvertreten oder co-leiten, sind
 * Mitglieder. Die «Leitung» der Gruppe ist das Leitungsteam der Kleingruppenleiter und wird von Hand bestimmt.
 * Die Gruppenseite empfiehlt, wer fehlt (+) und wer keine Kleingruppe mehr leitet (−). Empfehlungen sind nicht gespeichert und zählen nirgends.
 */
class SmallGroupLeaderGroup
{
    public const PURPOSE = 'small_group_leaders';

    public const KOOL_NAME = 'hk-leiter';

    public const NAME = 'Kleingruppen-Leiter';

    public const DESCRIPTION = 'Kleingruppenleiter die aktiv Kleingruppen leiten, stellvertreten oder Co-Leiter sind.';

    /** Personen, die derzeit mindestens eine Kleingruppe leiten oder stellvertreten. @return Collection<int, string> */
    public static function leadingPersonIds(): Collection
    {
        return DB::table('people_small_group_members')->whereIn('role', ['leader', 'deputy'])->distinct()->pluck('person_id');
    }

    /**
     * @return array{add: Collection<int, object>, remove: list<string>} add: leiten eine Kleingruppe, sind nicht in der Gruppe;
     *                                                                 remove: Mitglieder (nicht Leitung), die keine Kleingruppe leiten
     */
    public static function suggestions(string $groupId): array
    {
        $leading = self::leadingPersonIds();
        $inGroup = DB::table('people_group_members')->where('group_id', $groupId)->get(['person_id', 'role']);
        $add = DB::table('people_persons')->whereIn('id', $leading)->whereNotIn('id', $inGroup->pluck('person_id'))->whereNull('deleted_at')
            ->orderBy('last_name')->orderBy('first_name')->get(['id', 'first_name', 'last_name']);
        $remove = $inGroup->where('role', 'member')->pluck('person_id')->diff($leading)->values()->all();

        return ['add' => $add, 'remove' => $remove];
    }
}
