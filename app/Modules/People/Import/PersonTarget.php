<?php

namespace App\Modules\People\Import;

use App\Modules\Keys\Keys;
use App\Modules\People\PeopleLists;
use App\Support\Import\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class PersonTarget extends PeopleTargetBase
{
    private const MAP = [
        'salutation' => 'salutation', 'firstName' => 'first_name', 'lastName' => 'last_name', 'birthDate' => 'birth_date',
        'gender' => 'gender', 'status' => 'status', 'maritalStatus' => 'marital_status', 'letterSalutation' => 'letter_salutation',
        'householdRole' => 'household_role', 'mailingPreference' => 'mailing_preference', 'notes' => 'notes', 'household' => 'household_id',
        'company' => 'company', 'department' => 'department', 'monthlyMailing' => 'monthly_mailing', 'mailingItems' => 'mailing_items',
        'exportAddress' => 'export_address', 'joinedOn' => 'joined_on', 'leftOn' => 'left_on', 'baptizedOn' => 'baptized_on', 'diedOn' => 'died_on',
    ];

    /** Kontaktfelder direkt an der Person (einfache Listen); je Typ der erste Kontakt. */
    private const CONTACTS = ['email' => 'email', 'mobile' => 'mobile', 'phone' => 'phone', 'fax' => 'fax'];

    public function entity(): string
    {
        return 'people.person';
    }

    public function label(): string
    {
        return 'people.entities.person';
    }

    public function customFields(): ?string
    {
        return 'people.person';
    }

    public function fields(): array
    {
        $sel = fn ($k, $o) => ['key' => $k, 'label' => self::l($k), 'type' => 'select', 'options' => $o];

        return [
            ['key' => 'salutation', 'label' => self::l('salutation'), 'type' => 'text'],
            ['key' => 'firstName', 'label' => self::l('firstName'), 'type' => 'text', 'required' => true],
            ['key' => 'lastName', 'label' => self::l('lastName'), 'type' => 'text', 'required' => true],
            ['key' => 'birthDate', 'label' => self::l('birthDate'), 'type' => 'date'],
            $sel('gender', PeopleLists::GENDERS),
            $sel('status', ['prospect', 'friend', 'member', 'former', 'contact']),
            $sel('maritalStatus', PeopleLists::MARITAL),
            ['key' => 'letterSalutation', 'label' => self::l('letterSalutation'), 'type' => 'text'],
            $sel('householdRole', PeopleLists::ROLES),
            $sel('mailingPreference', PeopleLists::MAILING),
            ['key' => 'company', 'label' => self::l('company'), 'type' => 'text'],
            ['key' => 'department', 'label' => self::l('department'), 'type' => 'text'],
            ['key' => 'keyCodes', 'label' => self::l('keyCodes'), 'type' => 'text'],
            ['key' => 'monthlyMailing', 'label' => self::l('monthlyMailing'), 'type' => 'boolean'],
            ['key' => 'mailingItems', 'label' => self::l('mailingItems'), 'type' => 'text'],
            $sel('exportAddress', PeopleLists::EXPORT_ADDRESS),
            ['key' => 'joinedOn', 'label' => self::l('joinedOn'), 'type' => 'date'],
            ['key' => 'leftOn', 'label' => self::l('leftOn'), 'type' => 'date'],
            ['key' => 'baptizedOn', 'label' => self::l('baptizedOn'), 'type' => 'date'],
            ['key' => 'diedOn', 'label' => self::l('diedOn'), 'type' => 'date'],
            ['key' => 'notes', 'label' => self::l('notes'), 'type' => 'text'],
            ['key' => 'household', 'label' => self::l('household'), 'type' => 'ref', 'ref' => 'people.household'],
            ['key' => 'deleted', 'label' => self::l('deleted'), 'type' => 'boolean'],
            ['key' => 'deletedOn', 'label' => self::l('deletedOn'), 'type' => 'date'],
            ['key' => 'email', 'label' => self::l('email'), 'type' => 'text'],
            ['key' => 'mobile', 'label' => self::l('mobile'), 'type' => 'text'],
            ['key' => 'phone', 'label' => self::l('phone'), 'type' => 'text'],
            ['key' => 'fax', 'label' => self::l('fax'), 'type' => 'text'],
            ...self::addressFields(),
        ];
    }

    /** Werte → Spalten (Haushalt = Verweis, „gelöscht“ = deleted_at). */
    private static function personColumns(array $v): array
    {
        $out = self::columns($v, self::MAP);
        if (($v['deleted'] ?? null) === true) {
            $out['deleted_at'] = ($v['deletedOn'] ?? null) ? $v['deletedOn'].' 12:00:00' : now()->format('Y-m-d H:i:s');
        }
        if (($v['deleted'] ?? null) === false) {
            $out['deleted_at'] = null;
        }

        return $out;
    }

    public function find(array $values, array $keys): ?string
    {
        $q = DB::table('people_persons');
        foreach ($keys as $k) {
            $col = self::MAP[$k] ?? null;
            if (! $col) {
                return null;
            }
            ($values[$k] ?? null) === null ? $q->whereNull($col) : $q->where($col, $values[$k]);
        }

        return $q->value('id');
    }

    private static function firstContact(string $personId, string $type): ?object
    {
        return DB::table('people_contacts')->where(['person_id' => $personId, 'type' => $type])->orderByDesc('preferred')->orderBy('created_at')->first();
    }

    private static function writeContacts(string $personId, array $v): array
    {
        $previous = [];
        foreach (self::CONTACTS as $field => $type) {
            if (($v[$field] ?? null) === null) {
                continue;
            }
            $next = $type === 'email' ? mb_strtolower((string) $v[$field]) : (string) $v[$field];
            $cur = self::firstContact($personId, $type);
            if (! $cur) {
                DB::table('people_contacts')->insert(['id' => (string) Str::uuid7(), 'person_id' => $personId, 'type' => $type, 'value' => $next, 'preferred' => true, 'created_at' => now(), 'updated_at' => now()]);
                $previous["contact.{$type}"] = null;
            } elseif ($cur->value !== $next) {
                DB::table('people_contacts')->where('id', $cur->id)->update(['value' => $next, 'updated_at' => now()]);
                $previous["contact.{$type}"] = $cur->value;
            }
        }

        return $previous;
    }

    /** Schlüssel in der Schlüsselverwaltung zuweisen (ergänzt nur). @return array<string, string> neue Ausgaben, zum Rückgängigmachen */
    private static function writeKeys(string $personId, array $v): array
    {
        $added = Keys::assignText($personId, $v['keyCodes'] ?? null)['added'];

        return $added ? ['keys.added' => implode(',', $added)] : [];
    }

    public function create(array $values, Context $ctx): string
    {
        $id = (string) Str::uuid7();
        DB::table('people_persons')->insert(['status' => 'prospect'] + self::personColumns($values) + ['id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        self::writeContacts($id, $values);
        self::writeAddress('person_id', $id, $values);
        self::writeKeys($id, $values);
        \App\Support\LevelRules::sync($id);   // Regeln der Standardrollen: Stufe eines bestehenden Kontos nachrechnen

        return $id;
    }

    public function update(string $id, array $values, Context $ctx): array
    {
        $cur = DB::table('people_persons')->where('id', $id)->first() ?? throw new InvalidArgumentException('Person nicht gefunden');
        if ($cur->status === 'anonymized') {
            throw new InvalidArgumentException('Anonymisierte Personen werden nicht geändert');
        }
        $cols = self::personColumns($values);
        // Schon gelöscht und kein Löschdatum in der Datei: Zeitpunkt nicht bei jedem Import neu setzen
        if (($values['deleted'] ?? null) === true && $cur->deleted_at && empty($values['deletedOn'])) {
            unset($cols['deleted_at']);
        }
        if (isset($cols['deleted_at'], $cur->deleted_at) && substr((string) $cur->deleted_at, 0, 10) === substr((string) $cols['deleted_at'], 0, 10)) {
            unset($cols['deleted_at']);
        }
        [$previous, $set] = self::changed($cur, $cols);
        if ($set) {
            DB::table('people_persons')->where('id', $id)->update($set + ['updated_at' => now()]);
        }

        $previous += self::writeContacts($id, $values) + self::writeAddress('person_id', $id, $values) + self::writeKeys($id, $values);
        \App\Support\LevelRules::sync($id);

        return $previous;
    }

    public function remove(string $id): void
    {
        DB::table('people_households')->where('main_contact_id', $id)->update(['main_contact_id' => null]);
        DB::table('keys_assignments')->where('person_id', $id)->delete();
        DB::table('people_persons')->where('id', $id)->delete();
    }

    public function restore(string $id, array $previous): void
    {
        $set = array_filter($previous, fn ($k) => ! str_contains($k, '.'), ARRAY_FILTER_USE_KEY);
        if ($set) {
            DB::table('people_persons')->where('id', $id)->update($set);
        }
        if ($added = $previous['keys.added'] ?? null) {
            DB::table('keys_assignments')->whereIn('id', explode(',', (string) $added))->delete();
        }
        foreach ($previous as $k => $v) {
            if (! str_starts_with($k, 'contact.')) {
                continue;
            }
            $cur = self::firstContact($id, substr($k, 8));
            if ($cur) {
                $v === null ? DB::table('people_contacts')->where('id', $cur->id)->delete() : DB::table('people_contacts')->where('id', $cur->id)->update(['value' => (string) $v]);
            }
        }
        self::restoreAddress('person_id', $id, $previous);
    }
}
