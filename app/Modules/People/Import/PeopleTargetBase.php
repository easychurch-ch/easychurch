<?php

namespace App\Modules\People\Import;

use App\Support\Import\Target;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Gemeinsames der Importziele des Personenmoduls (wie modules/people/imports.ts):
 * Adressfelder, aktuelle Adresse setzen/zurücksetzen. Leere Zellen überschreiben nichts.
 */
abstract class PeopleTargetBase extends Target
{
    /** Importfeld → Spalte der Adresse */
    protected const ADDRESS = ['street' => 'street', 'street2' => 'street2', 'postalCode' => 'postal_code', 'city' => 'city', 'country' => 'country'];

    public function permission(): string
    {
        return 'people.import';
    }

    protected static function l(string $k): string
    {
        return "people.import.fields.{$k}";
    }

    protected static function addressFields(): array
    {
        return array_map(fn ($k) => ['key' => $k, 'label' => self::l($k), 'type' => 'text'], array_keys(self::ADDRESS));
    }

    /** Importwerte → Spalten (nur gesetzte). */
    protected static function columns(array $values, array $map): array
    {
        $out = [];
        foreach ($map as $field => $col) {
            if (array_key_exists($field, $values) && $values[$field] !== null) {
                $out[$col] = is_bool($values[$field]) ? (int) $values[$field] : $values[$field];
            }
        }

        return $out;
    }

    protected static function currentAddress(string $col, string $id): ?object
    {
        return DB::table('people_addresses')->where($col, $id)->whereNull('valid_to')->orderByDesc('valid_from')->orderByDesc('created_at')->first();
    }

    /** Aktuelle Adresse setzen/korrigieren; liefert vorherige Werte (address.*). */
    protected static function writeAddress(string $col, string $id, array $values): array
    {
        $next = self::columns($values, self::ADDRESS);
        if (isset($next['country'])) {
            $next['country'] = strtoupper(substr((string) $next['country'], 0, 2));
        }
        if ($next === []) {
            return [];
        }
        $cur = self::currentAddress($col, $id);
        if (! $cur) {
            DB::table('people_addresses')->insert($next + ['id' => (string) Str::uuid7(), $col => $id, 'created_at' => now(), 'updated_at' => now()]);

            return ['address.created' => true];
        }
        [$previous, $set] = self::changed($cur, $next);
        if ($set) {
            DB::table('people_addresses')->where('id', $cur->id)->update($set + ['updated_at' => now()]);
        }

        return array_combine(array_map(fn ($k) => "address.{$k}", array_keys($previous)), array_values($previous)) ?: [];
    }

    protected static function restoreAddress(string $col, string $id, array $previous): void
    {
        $cur = self::currentAddress($col, $id);
        if (! $cur) {
            return;
        }
        if (! empty($previous['address.created'])) {
            DB::table('people_addresses')->where('id', $cur->id)->delete();

            return;
        }
        $set = [];
        foreach ($previous as $k => $v) {
            if (str_starts_with($k, 'address.')) {
                $set[substr($k, 8)] = $v;
            }
        }
        if ($set) {
            DB::table('people_addresses')->where('id', $cur->id)->update($set);
        }
    }
}
