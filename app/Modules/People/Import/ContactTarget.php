<?php

namespace App\Modules\People\Import;

use App\Http\Controllers\People\PersonPartsController;
use App\Support\Import\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class ContactTarget extends PeopleTargetBase
{
    public function entity(): string
    {
        return 'people.contact';
    }

    public function label(): string
    {
        return 'people.import.entities.contact';
    }

    public function fields(): array
    {
        return [
            ['key' => 'person', 'label' => self::l('person'), 'type' => 'ref', 'ref' => 'people.person', 'required' => true],
            ['key' => 'type', 'label' => self::l('contactType'), 'type' => 'select', 'options' => PersonPartsController::CONTACT_TYPES, 'required' => true],
            ['key' => 'value', 'label' => self::l('value'), 'type' => 'text', 'required' => true],
            ['key' => 'label', 'label' => self::l('label'), 'type' => 'text'],
            ['key' => 'preferred', 'label' => self::l('preferred'), 'type' => 'boolean'],
            ['key' => 'sensitivity', 'label' => self::l('sensitivity'), 'type' => 'select', 'options' => PersonPartsController::SENSITIVITY],
        ];
    }

    public function find(array $v, array $keys = []): ?string
    {
        if (empty($v['person']) || empty($v['type']) || empty($v['value'])) {
            return null;
        }

        return DB::table('people_contacts')->where(['person_id' => $v['person'], 'type' => $v['type'], 'value' => $v['value']])->value('id');
    }

    public function create(array $v, Context $ctx): string
    {
        $id = (string) Str::uuid7();
        DB::table('people_contacts')->insert([
            'id' => $id, 'person_id' => $v['person'], 'type' => $v['type'],
            'value' => $v['type'] === 'email' ? mb_strtolower((string) $v['value']) : (string) $v['value'],
            'label' => $v['label'] ?? null, 'preferred' => ($v['preferred'] ?? false) === true, 'sensitivity' => $v['sensitivity'] ?? 'internal',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    public function update(string $id, array $v, Context $ctx): array
    {
        $cur = DB::table('people_contacts')->where('id', $id)->first() ?? throw new InvalidArgumentException('Kontakt nicht gefunden');
        [$previous, $set] = self::changed($cur, self::columns($v, ['label' => 'label', 'preferred' => 'preferred', 'sensitivity' => 'sensitivity']));
        if ($set) {
            DB::table('people_contacts')->where('id', $id)->update($set);
        }

        return $previous;
    }

    public function remove(string $id): void
    {
        DB::table('people_contacts')->where('id', $id)->delete();
    }

    public function restore(string $id, array $previous): void
    {
        DB::table('people_contacts')->where('id', $id)->update($previous);
    }
}
