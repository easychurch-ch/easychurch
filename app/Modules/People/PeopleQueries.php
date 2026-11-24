<?php

namespace App\Modules\People;

use App\Modules\People\Models\Person;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Lesende Abfragen des Personenmoduls (wie queries.ts in myChurchPortal). */
class PeopleQueries
{
    /** Sensible Personenfelder: ohne Recht people.fields.sensitive nie anzeigen, nie ändern, im Protokoll nur ***. */
    public const SENSITIVE_FIELDS = ['birth_date', 'notes', 'key_codes'];

    /** Aktuelle Adresse = ohne valid_to, die jüngste zuerst. */
    public static function current(Collection $addresses): ?object
    {
        return $addresses->whereNull('valid_to')
            ->sortByDesc(fn ($a) => ($a->valid_from ?? '').'|'.$a->created_at)
            ->first();
    }

    /** Alles zu einer Person, sensible Teile nur mit Recht. null = nicht vorhanden oder gelöscht. */
    public static function detail(string $id, bool $sensitive): ?array
    {
        $person = Person::find($id);
        if (! $person) {
            return null;
        }
        $household = $person->household_id ? DB::table('people_households')->where('id', $person->household_id)->whereNull('deleted_at')->first() : null;
        $members = $household
            ? DB::table('people_persons')->where('household_id', $household->id)->whereNull('deleted_at')->orderBy('first_name')->get(['id', 'first_name', 'last_name', 'status'])
            : collect();
        $sorted = fn (string $col, string $val) => DB::table('people_addresses')->where($col, $val)
            ->orderByRaw('valid_to is not null')->orderByDesc('valid_from')->orderByDesc('created_at')->get();
        $householdAddresses = $household ? $sorted('household_id', $household->id) : collect();
        $personAddresses = $sorted('person_id', $person->id);

        $allContacts = DB::table('people_contacts')->where('person_id', $person->id)
            ->orderBy('type')->orderByDesc('preferred')->orderBy('created_at')->get();
        $contacts = $allContacts->filter(fn ($k) => $k->sensitivity !== 'sensitive' || $sensitive)->values();

        if (! $sensitive) {
            foreach (self::SENSITIVE_FIELDS as $f) {
                $person->setAttribute($f, null);
            }
        }

        return [
            'person' => $person,
            'household' => $household,
            'addressee' => $household ? ($household->addressee_override ?: $household->name) : null,
            'members' => $members,
            'mainContact' => $household?->main_contact_id ? $members->firstWhere('id', $household->main_contact_id) : null,
            'currentAddress' => self::current($personAddresses) ?? self::current($householdAddresses),
            'addressDiffers' => self::current($personAddresses) !== null,
            'history' => $householdAddresses->merge($personAddresses)->whereNotNull('valid_to')->values(),
            'contacts' => $contacts,
            'hiddenContacts' => $allContacts->count() - $contacts->count(),
            'relationships' => self::relationshipsOf($person->id),
            'account' => $person->user_id ? DB::table('users')->where('id', $person->user_id)->first(['id', 'username', 'tier']) : null,
        ];
    }

    /** Beziehungen aus Sicht einer Person: Ehepartner, Eltern, Kinder (gelöschte Personen markiert). */
    public static function relationshipsOf(string $personId): Collection
    {
        $rows = DB::table('people_relationships')->where('person_id', $personId)->orWhere('related_id', $personId)->get();
        $others = DB::table('people_persons')->whereIn('id', $rows->map(fn ($b) => $b->person_id === $personId ? $b->related_id : $b->person_id))
            ->get(['id', 'first_name', 'last_name', 'deleted_at'])->keyBy('id');
        $order = ['spouse' => 0, 'parent' => 1, 'child' => 2];

        return $rows->map(function ($b) use ($personId, $others) {
            $other = $others[$b->person_id === $personId ? $b->related_id : $b->person_id] ?? null;
            if (! $other) {
                return null;
            }
            // gespeichert: person_id ist Elternteil von related_id → aus meiner Sicht ist die andere Person Kind bzw. Elternteil
            $kind = $b->type === 'spouse' ? 'spouse' : ($b->person_id === $personId ? 'child' : 'parent');

            return (object) ['id' => $b->id, 'kind' => $kind, 'person' => $other, 'deleted' => $other->deleted_at !== null];
        })->filter()->sortBy(fn ($r) => $order[$r->kind].'|'.$r->person->first_name)->values();
    }

    /** Personen für das Verknüpfen suchen (aktive, ohne die Person selbst), höchstens 10. */
    public static function candidates(string $q, string $excludeId): Collection
    {
        $term = trim(str_replace(['%', '_', '\\'], '', $q));
        if (mb_strlen($term) < 2) {
            return collect();
        }
        $m = "%{$term}%";

        return DB::table('people_persons as p')->leftJoin('people_households as h', 'h.id', '=', 'p.household_id')
            ->whereNull('p.deleted_at')->where('p.status', '<>', 'anonymized')->where('p.id', '<>', $excludeId)
            ->where(fn ($w) => $w->whereRaw("concat(p.first_name, ' ', p.last_name) like ?", [$m])->orWhereRaw("concat(p.last_name, ' ', p.first_name) like ?", [$m]))
            ->orderBy('p.last_name')->orderBy('p.first_name')->limit(10)
            ->get(['p.id', 'p.first_name', 'p.last_name', 'h.name as household_name']);
    }

    /** Haushalte für die Auswahl im Formular, mit Mitgliederzahl. */
    public static function householdOptions(): Collection
    {
        return DB::table('people_households as h')->whereNull('h.deleted_at')
            ->selectRaw('h.id, h.name, (select count(*) from people_persons p where p.household_id = h.id and p.deleted_at is null) as members')
            ->orderBy('h.name')->get();
    }
}
