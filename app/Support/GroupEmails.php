<?php

namespace App\Support;

use App\Modules\People\PeopleLists;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * «Alle E-Mail-Adressen kopieren» bei Gruppen und Kleingruppen (Leitung und Mitglieder, ohne Empfehlungen).
 * Darf: wer Personen exportieren darf oder die Gruppe leitet bzw. verwaltet. Jeder Abruf wird protokolliert.
 */
class GroupEmails
{
    public static function allowed(bool $manages): bool
    {
        return ($manages || Gate::allows('people.export')) && Nda::satisfied(auth()->user());
    }

    public static function response(string $table, string $column, string $id, bool $manages): JsonResponse
    {
        abort_unless(self::allowed($manages), 403);
        $ids = DB::table("$table as m")->join('people_persons as p', 'p.id', '=', 'm.person_id')->where("m.$column", $id)->whereNull('p.deleted_at')
            ->where('p.status', '<>', 'anonymized')->orderBy('p.last_name')->orderBy('p.first_name')->pluck('p.id')->all();
        $out = PeopleLists::emailList($ids, Gate::allows('people.fields.sensitive'));
        Audit::log('export', $table, 'exported', ['format' => 'email-list', 'group' => $id, 'amount' => $out['count']]);

        return response()->json($out);
    }
}
