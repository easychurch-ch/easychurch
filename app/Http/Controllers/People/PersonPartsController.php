<?php

namespace App\Http\Controllers\People;

use App\Http\Controllers\Controller;
use App\Modules\People\Models\Household;
use App\Modules\People\Models\Person;
use App\Modules\People\PeopleLists;
use App\Support\Audit;
use App\Support\CustomFields\CustomFields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Teile der Personen-Detailseite: Kontakte, Adressen (mit Umzug), Haushalt, Beziehungen. */
class PersonPartsController extends Controller
{
    public const CONTACT_TYPES = ['email', 'mobile', 'phone', 'fax', 'web', 'other'];

    public const SENSITIVITY = ['public', 'internal', 'sensitive'];

    private function activePerson(string $id): Person
    {
        $p = Person::findOrFail($id);
        abort_if($p->status === 'anonymized', 422, 'Anonymisierte Personen können nicht bearbeitet werden.');

        return $p;
    }

    public function storeContact(Request $request, string $id): RedirectResponse
    {
        abort_unless(\App\Support\GroupAccess::editsContacts($request->user(), $id), 403);   // Personen bearbeiten oder Leitung einer Gruppe der Person
        $person = $this->activePerson($id);
        $data = $request->validate([
            'type' => ['required', Rule::in(self::CONTACT_TYPES)],
            'value' => ['required', 'string', 'max:200'],
            'label' => ['nullable', 'string', 'max:60'],
            'preferred' => ['nullable', 'boolean'],
            'sensitivity' => ['required', Rule::in(self::SENSITIVITY)],
        ], ['value.required' => 'Wert fehlt.']);
        $data['value'] = trim($data['value']);
        if ($data['type'] === 'email') {
            $data['value'] = Str::lower($data['value']);
            $request->validate(['value' => ['email']], ['value.email' => 'Ungültige E-Mail-Adresse.']);
        }
        if (in_array($data['type'], ['mobile', 'phone'], true) && ! preg_match('/^[+0-9 ()\/.-]{6,30}$/', $data['value'])) {
            return back()->withErrors(['value' => 'Ungültige Telefonnummer.'])->withInput();
        }
        if ($data['sensitivity'] === 'sensitive') {
            Gate::authorize('people.fields.sensitive');
        }
        $data['preferred'] = (bool) ($data['preferred'] ?? false);

        DB::transaction(function () use ($person, $data) {
            if ($data['preferred']) {
                DB::table('people_contacts')->where(['person_id' => $person->id, 'type' => $data['type']])->update(['preferred' => false]);
            }
            $id = (string) Str::uuid7();
            DB::table('people_contacts')->insert($data + ['id' => $id, 'person_id' => $person->id, 'created_at' => now(), 'updated_at' => now()]);
            Audit::log('people_contact', $id, 'created', ['person' => ['from' => null, 'to' => $person->id], 'type' => ['from' => null, 'to' => $data['type']],
                'value' => ['from' => null, 'to' => $data['sensitivity'] === 'sensitive' ? '***' : $data['value']]]);
        });

        return redirect()->route('people.show', $person->id);
    }

    public function destroyContact(string $id, string $contact): RedirectResponse
    {
        abort_unless(\App\Support\GroupAccess::editsContacts(auth()->user(), $id), 403);   // Personen bearbeiten oder Leitung einer Gruppe der Person
        $k = DB::table('people_contacts')->where(['id' => $contact, 'person_id' => $id])->first();
        abort_if(! $k, 404);
        if ($k->sensitivity === 'sensitive') {
            Gate::authorize('people.fields.sensitive');
        }
        DB::table('people_contacts')->where('id', $k->id)->delete();
        Audit::log('people_contact', $k->id, 'deleted', ['person' => ['from' => $id, 'to' => null], 'type' => ['from' => $k->type, 'to' => null]]);

        return redirect()->route('people.show', $id);
    }

    /** Adresse am Haushalt oder an der Person. Umzug = bisherige Adresse bleibt im Verlauf. */
    public function storeAddress(Request $request, string $id): RedirectResponse
    {
        abort_unless(\App\Support\GroupAccess::editsContacts($request->user(), $id), 403);   // Personen bearbeiten oder Leitung einer Gruppe der Person
        $person = $this->activePerson($id);
        $data = $request->validate([
            'target' => ['required', Rule::in(['household', 'person'])],
            'street' => ['nullable', 'string', 'max:120'],
            'street2' => ['nullable', 'string', 'max:120'],
            'postal_code' => ['nullable', 'string', 'max:10'],
            'city' => ['nullable', 'string', 'max:80'],
            'country' => ['nullable', 'string', 'size:2'],
            'move' => ['nullable', 'boolean'],
            'valid_from' => ['nullable', 'date_format:Y-m-d'],
        ]);
        if (blank($data['street'] ?? null) && blank($data['city'] ?? null)) {
            return back()->withErrors(['city' => 'Strasse oder Ort angeben.'])->withInput();
        }
        // Leitung ohne «Personen bearbeiten» ändert nur die Adresse der Person selbst, nie die des ganzen Haushalts
        $target = $data['target'] === 'household' && $person->household_id && Gate::allows('people.write') ? 'household' : 'person';
        $column = $target === 'household' ? 'household_id' : 'person_id';
        $targetId = $target === 'household' ? $person->household_id : $person->id;
        $values = [
            'street' => $data['street'] ?? null, 'street2' => $data['street2'] ?? null, 'postal_code' => $data['postal_code'] ?? null,
            'city' => $data['city'] ?? null, 'country' => strtoupper($data['country'] ?? 'CH') ?: 'CH',
        ];

        DB::transaction(function () use ($column, $targetId, $values, $data, $target) {
            $current = DB::table('people_addresses')->where($column, $targetId)->whereNull('valid_to')
                ->orderByDesc('valid_from')->orderByDesc('created_at')->first();
            if ($current && empty($data['move'])) {
                DB::table('people_addresses')->where('id', $current->id)->update($values + ['updated_at' => now()]);
                Audit::log('people_address', $current->id, 'corrected', Audit::diff((array) $current, $values));

                return;
            }
            $from = $data['valid_from'] ?? now()->toDateString();
            if ($current) {
                DB::table('people_addresses')->where('id', $current->id)->update(['valid_to' => $from, 'updated_at' => now()]);
            }
            $newId = (string) Str::uuid7();
            DB::table('people_addresses')->insert($values + ['id' => $newId, $column => $targetId, 'valid_from' => $from, 'created_at' => now(), 'updated_at' => now()]);
            Audit::log('people_address', $newId, $current ? 'moved' : 'created', [$target => ['from' => null, 'to' => $targetId], 'city' => ['from' => $current?->city, 'to' => $values['city']]]);
        });

        return redirect()->route('people.show', $person->id);
    }

    public function destroyAddress(string $id, string $address): RedirectResponse
    {
        abort_unless(\App\Support\GroupAccess::editsContacts(auth()->user(), $id), 403);   // Personen bearbeiten oder Leitung einer Gruppe der Person
        $person = $this->activePerson($id);
        $deleted = DB::table('people_addresses')->where('id', $address)
            ->where(fn ($w) => $w->where('person_id', $person->id)->orWhere('household_id', $person->household_id ?? '-'))->delete();
        abort_if(! $deleted, 404);
        Audit::log('people_address', $address, 'deleted');

        return redirect()->route('people.show', $person->id);
    }

    public function updateHousehold(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('people.write');
        $person = $this->activePerson($id);
        $household = Household::findOrFail($person->household_id);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'addressee_override' => ['nullable', 'string', 'max:200'],
            'main_contact_id' => ['nullable', 'string'],
        ]);
        // Hauptkontakt muss zum Haushalt gehören
        if (! empty($data['main_contact_id']) && ! Person::where(['id' => $data['main_contact_id'], 'household_id' => $household->id])->exists()) {
            return back()->withErrors(['main_contact_id' => 'Hauptkontakt gehört nicht zum Haushalt.']);
        }
        $values = ['name' => $data['name'], 'addressee_override' => $data['addressee_override'] ?? null, 'main_contact_id' => $data['main_contact_id'] ?: null];
        $before = $household->only(array_keys($values));
        DB::transaction(function () use ($household, $values, $before, $request) {
            $household->update($values);
            $custom = CustomFields::saveFromRequest($request, 'people.household', $household->id, Gate::allows('people.fields.sensitive'));
            if ($diff = Audit::diff($before, $values) + $custom) {
                Audit::log('people_household', $household->id, 'updated', $diff);
            }
        });

        return redirect()->route('people.show', $person->id);
    }

    /** Beziehung anlegen (aus Sicht dieser Person: Ehepartner, Elternteil, Kind). Doppelte werden ignoriert. */
    public function storeRelationship(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('people.write');
        $person = $this->activePerson($id);
        $data = $request->validate(['related_id' => ['required', 'string', Rule::notIn([$person->id])], 'type' => ['required', Rule::in(['spouse', 'parent', 'child'])]]);
        $other = $this->activePerson($data['related_id']);
        // Gespeichert wird „person_id ist Elternteil von related_id“: bei „Kind“ ist diese Person der Elternteil,
        // bei „Elternteil“ die andere. Ehepartner in fester Reihenfolge (keine Doppelten).
        [$a, $c] = match ($data['type']) {
            'child' => [$person->id, $other->id],
            'parent' => [$other->id, $person->id],
            default => collect([$person->id, $other->id])->sort()->values()->all(),
        };
        $type = $data['type'] === 'child' ? 'parent' : $data['type'];
        if (! DB::table('people_relationships')->where(['person_id' => $a, 'related_id' => $c, 'type' => $type])->exists()) {
            $rid = (string) Str::uuid7();
            DB::table('people_relationships')->insert(['id' => $rid, 'person_id' => $a, 'related_id' => $c, 'type' => $type, 'created_at' => now(), 'updated_at' => now()]);
            Audit::log('people_relationship', $rid, 'created', ['person' => ['from' => null, 'to' => $a], 'related' => ['from' => null, 'to' => $c], 'type' => ['from' => null, 'to' => $type]]);
        }

        return redirect()->route('people.show', $person->id);
    }

    public function destroyRelationship(string $id, string $relationship): RedirectResponse
    {
        Gate::authorize('people.write');
        $b = DB::table('people_relationships')->where('id', $relationship)
            ->where(fn ($w) => $w->where('person_id', $id)->orWhere('related_id', $id))->first();
        abort_if(! $b, 404);
        DB::table('people_relationships')->where('id', $b->id)->delete();
        Audit::log('people_relationship', $b->id, 'deleted', ['type' => ['from' => $b->type, 'to' => null]]);

        return redirect()->route('people.show', $id);
    }
}
