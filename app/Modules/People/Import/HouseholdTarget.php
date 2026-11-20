<?php

namespace App\Modules\People\Import;

use App\Support\Import\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class HouseholdTarget extends PeopleTargetBase
{
    private const MAP = ['name' => 'name', 'addresseeOverride' => 'addressee_override'];

    public function entity(): string
    {
        return 'people.household';
    }

    public function label(): string
    {
        return 'people.entities.household';
    }

    public function customFields(): ?string
    {
        return 'people.household';
    }

    public function fields(): array
    {
        return [
            ['key' => 'name', 'label' => self::l('householdName'), 'type' => 'text', 'required' => true],
            ['key' => 'addresseeOverride', 'label' => self::l('addressee'), 'type' => 'text'],
            ...self::addressFields(),
        ];
    }

    public function create(array $values, Context $ctx): string
    {
        $id = (string) Str::uuid7();
        DB::table('people_households')->insert(self::columns($values, self::MAP) + ['id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        self::writeAddress('household_id', $id, $values);

        return $id;
    }

    public function update(string $id, array $values, Context $ctx): array
    {
        $cur = DB::table('people_households')->where('id', $id)->first() ?? throw new InvalidArgumentException('Haushalt nicht gefunden');
        [$previous, $set] = self::changed($cur, self::columns($values, self::MAP));
        if ($set) {
            DB::table('people_households')->where('id', $id)->update($set + ['updated_at' => now()]);
        }

        return $previous + self::writeAddress('household_id', $id, $values);
    }

    public function remove(string $id): void
    {
        DB::table('people_addresses')->where('household_id', $id)->delete();
        DB::table('people_persons')->where('household_id', $id)->update(['household_id' => null]);
        DB::table('people_households')->where('id', $id)->delete();
    }

    public function restore(string $id, array $previous): void
    {
        $set = array_filter($previous, fn ($k) => ! str_contains($k, '.'), ARRAY_FILTER_USE_KEY);
        if ($set) {
            DB::table('people_households')->where('id', $id)->update($set);
        }
        self::restoreAddress('household_id', $id, $previous);
    }
}
