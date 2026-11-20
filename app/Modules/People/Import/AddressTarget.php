<?php

namespace App\Modules\People\Import;

use App\Support\Import\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** Adresse als eigene Datei (z. B. mit Verlauf: gültig von/bis). */
class AddressTarget extends PeopleTargetBase
{
    private const MAP = self::ADDRESS + ['validFrom' => 'valid_from', 'validTo' => 'valid_to'];

    public function entity(): string
    {
        return 'people.address';
    }

    public function label(): string
    {
        return 'people.import.entities.address';
    }

    public function fields(): array
    {
        return [
            ['key' => 'household', 'label' => self::l('household'), 'type' => 'ref', 'ref' => 'people.household'],
            ['key' => 'person', 'label' => self::l('person'), 'type' => 'ref', 'ref' => 'people.person'],
            ...self::addressFields(),
            ['key' => 'validFrom', 'label' => self::l('validFrom'), 'type' => 'date'],
            ['key' => 'validTo', 'label' => self::l('validTo'), 'type' => 'date'],
        ];
    }

    public function create(array $v, Context $ctx): string
    {
        if (empty($v['household']) && empty($v['person'])) {
            throw new InvalidArgumentException('Haushalt oder Person angeben');
        }
        $id = (string) Str::uuid7();
        DB::table('people_addresses')->insert(self::columns($v, self::MAP) + [
            'id' => $id, 'household_id' => $v['household'] ?? null, 'person_id' => empty($v['household']) ? ($v['person'] ?? null) : null,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    public function update(string $id, array $v, Context $ctx): array
    {
        $cur = DB::table('people_addresses')->where('id', $id)->first() ?? throw new InvalidArgumentException('Adresse nicht gefunden');
        [$previous, $set] = self::changed($cur, self::columns($v, self::MAP));
        if ($set) {
            DB::table('people_addresses')->where('id', $id)->update($set + ['updated_at' => now()]);
        }

        return $previous;
    }

    public function remove(string $id): void
    {
        DB::table('people_addresses')->where('id', $id)->delete();
    }

    public function restore(string $id, array $previous): void
    {
        DB::table('people_addresses')->where('id', $id)->update($previous);
    }
}
