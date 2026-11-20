<?php

namespace App\Modules\People\Import;

use App\Support\Import\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** Beziehung aus Sicht von `person`: spouse, parent (related ist Elternteil), child (related ist Kind). */
class RelationshipTarget extends PeopleTargetBase
{
    public function entity(): string
    {
        return 'people.relationship';
    }

    public function label(): string
    {
        return 'people.import.entities.relationship';
    }

    public function fields(): array
    {
        return [
            ['key' => 'person', 'label' => self::l('person'), 'type' => 'ref', 'ref' => 'people.person', 'required' => true],
            ['key' => 'related', 'label' => self::l('related'), 'type' => 'ref', 'ref' => 'people.person', 'required' => true],
            ['key' => 'type', 'label' => self::l('relationshipType'), 'type' => 'select', 'options' => ['spouse', 'parent', 'child'], 'required' => true],
        ];
    }

    /** Gespeichert wird „person_id ist Elternteil von related_id“; Ehepartner in fester Reihenfolge. */
    private static function normalize(array $v): array
    {
        $p = (string) $v['person'];
        $r = (string) $v['related'];
        if ($p === $r) {
            throw new InvalidArgumentException('Eine Person kann nicht mit sich selbst verknüpft werden');
        }

        return match ($v['type']) {
            'child' => ['person_id' => $p, 'related_id' => $r, 'type' => 'parent'],
            'parent' => ['person_id' => $r, 'related_id' => $p, 'type' => 'parent'],
            default => ['person_id' => min($p, $r), 'related_id' => max($p, $r), 'type' => 'spouse'],
        };
    }

    public function find(array $v, array $keys = []): ?string
    {
        return empty($v['person']) || empty($v['related']) || empty($v['type']) ? null
            : DB::table('people_relationships')->where(self::normalize($v))->value('id');
    }

    public function create(array $v, Context $ctx): string
    {
        $n = self::normalize($v);
        if (DB::table('people_relationships')->where($n)->exists()) {
            // Nicht als „angelegt“ melden – Rückgängig würde sonst eine bestehende Beziehung löschen
            throw new InvalidArgumentException('Beziehung besteht schon');
        }
        $id = (string) Str::uuid7();
        DB::table('people_relationships')->insert($n + ['id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    public function update(string $id, array $v, Context $ctx): array
    {
        return [];
    }

    public function remove(string $id): void
    {
        DB::table('people_relationships')->where('id', $id)->delete();
    }

    public function restore(string $id, array $previous): void {}
}
