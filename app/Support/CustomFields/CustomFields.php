<?php

namespace App\Support\CustomFields;

use App\Models\User;
use App\Support\Lists\Column;
use App\Support\Permissions;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Illuminate\Validation\ValidationException;

/**
 * Zusatzfelder (ADR-0009): von der Administration angelegte Felder an erweiterbaren Entitäten (config/extensions.php).
 * Module: im Formular <x-custom-field-inputs>, auf der Detailseite <x-custom-field-values>,
 * in der Aktion CustomFields::saveFromRequest(...) (Diff ins Protokoll), in der Liste ListDefinition::extensible.
 */
final class CustomFields
{
    /** Präfix der Formularfelder (cf.<key>) und Listenspalten (cf_<key>). */
    public const FORM_PREFIX = 'cf';

    public const COLUMN_PREFIX = 'cf_';

    /** @var array<string, Collection> pro Request */
    private static array $cache = [];

    public static function entity(string $entity): array
    {
        return config("extensions")[$entity] ?? throw new InvalidArgumentException("Unbekannte Entität {$entity}");
    }

    /** Felder einer Entität in Formular-Reihenfolge (ohne archivierte, ausser $withArchived). */
    public static function fields(string $entity, bool $withArchived = false): Collection
    {
        $k = $entity.($withArchived ? ':all' : '');

        return self::$cache[$k] ??= DB::table('core_fields')->where('entity', $entity)
            ->when(! $withArchived, fn ($q) => $q->whereNull('archived_at'))
            ->orderBy('position')->orderBy('created_at')->get()
            ->map(function ($f) {
                $f->options = (array) (json_decode((string) $f->options, true) ?? []);

                return $f;
            });
    }

    public static function flush(): void
    {
        self::$cache = [];
    }

    /** Darf der Benutzer sensible Felder dieser Entität sehen/bearbeiten? */
    public static function canSeeSensitive(?User $user, string $entity): bool
    {
        $right = self::entity($entity)['rights']['sensitive'] ?? null;

        return $right ? Permissions::can($user, $right) : true;
    }

    public static function visible(string $entity, bool $sensitive): Collection
    {
        return self::fields($entity)->filter(fn ($f) => $sensitive || $f->sensitivity !== 'sensitive')->values();
    }

    /** @return array<string, string> Feld-ID → gespeicherter Text */
    public static function raw(string $recordId, ?array $fieldIds = null): array
    {
        return DB::table('core_field_values')->where('record_id', $recordId)
            ->when($fieldIds !== null, fn ($q) => $q->whereIn('field_id', $fieldIds))
            ->pluck('value', 'field_id')->all();
    }

    /** Für die Anzeige: befüllte, sichtbare Felder mit Text, gruppiert nach Abschnitt. */
    public static function displayValues(string $entity, string $recordId, bool $sensitive): Collection
    {
        $fields = self::visible($entity, $sensitive);
        $raw = self::raw($recordId, $fields->pluck('id')->all());

        return $fields->filter(fn ($f) => isset($raw[$f->id]))
            ->map(fn ($f) => (object) ['field' => $f, 'text' => FieldValue::display($f->type, $raw[$f->id])])
            ->filter(fn ($x) => $x->text !== '')->values();
    }

    /**
     * Werte setzen (aus Formular oder Import). Nur übergebene Felder werden geändert; sensible nur mit Recht.
     * Läuft in der Transaktion des Aufrufers. Gibt den Protokoll-Diff zurück (sensible als ***, ausser $raw).
     *
     * @param  array<string, string|array|null>  $entries  Kurzname → Rohwert
     * @return array<string, array{from: mixed, to: mixed}>
     *
     * @throws ValidationException
     */
    public static function set(string $entity, string $recordId, array $entries, bool $sensitive, bool $raw = false): array
    {
        $fields = self::visible($entity, $sensitive)->filter(fn ($f) => array_key_exists($f->key, $entries));
        if ($fields->isEmpty()) {
            return [];
        }
        $previous = self::raw($recordId, $fields->pluck('id')->all());
        $errors = [];
        $diff = [];
        foreach ($fields as $f) {
            $before = $previous[$f->id] ?? null;
            try {
                $next = FieldValue::validate($f, $entries[$f->key], $before);
            } catch (InvalidArgumentException $e) {
                $errors[self::FORM_PREFIX.'.'.$f->key] = $e->getMessage();

                continue;
            }
            if ($next === $before) {
                continue;
            }
            if ($next === null) {
                DB::table('core_field_values')->where(['field_id' => $f->id, 'record_id' => $recordId])->delete();
            } else {
                DB::table('core_field_values')->updateOrInsert(['field_id' => $f->id, 'record_id' => $recordId], ['value' => $next, 'updated_at' => now(), 'created_at' => now()]);
            }
            $diff[self::FORM_PREFIX.'.'.$f->key] = $f->sensitivity === 'sensitive' && ! $raw ? ['from' => '***', 'to' => '***'] : ['from' => $before, 'to' => $next];
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $diff;
    }

    /** Formular-Variante: nur Felder, die im Formular standen (cf.__fields). */
    public static function saveFromRequest(Request $request, string $entity, string $recordId, bool $sensitive): array
    {
        $shown = (array) $request->input(self::FORM_PREFIX.'.__fields', []);
        $entries = [];
        foreach ($shown as $key) {
            $entries[$key] = $request->input(self::FORM_PREFIX.'.'.$key);
        }

        return self::set($entity, $recordId, $entries, $sensitive);
    }

    /** Alle Werte eines Datensatzes löschen (endgültiges Löschen, Rückgängig eines Imports). */
    public static function deleteAll(string $entity, string $recordId): void
    {
        $ids = self::fields($entity, true)->pluck('id')->all();
        if ($ids) {
            DB::table('core_field_values')->where('record_id', $recordId)->whereIn('field_id', $ids)->delete();
        }
    }

    /** Listenspalten (sortier-, filter-, exportierbar) für die sichtbaren Felder. @return list<Column> */
    public static function columns(string $entity, string $idSql, ?User $user): array
    {
        $sensitive = self::canSeeSensitive($user, $entity);
        $cols = [];
        foreach (self::visible($entity, $sensitive) as $f) {
            $value = "(select v.value from core_field_values v where v.field_id = '{$f->id}' and v.record_id = {$idSql})";
            [$type, $sql, $options] = match ($f->type) {
                'number' => ['number', "cast({$value} as decimal(20,4))", null],
                'date' => ['date', $value, null],
                'boolean' => ['boolean', "cast({$value} as unsigned)", null],
                'select' => ['select', $value, ['values' => $f->options, 'labelPrefix' => '']],
                'multiselect' => ['text', "(select group_concat(j.v separator ', ') from core_field_values w, json_table(w.value, '$[*]' columns (v varchar(200) path '$')) j where w.field_id = '{$f->id}' and w.record_id = {$idSql})", null],
                default => ['text', $value, null],
            };
            $cols[] = new Column(self::COLUMN_PREFIX.$f->key, $f->label, $type, $sql, $options, defaultVisible: (bool) $f->in_list, filterable: (bool) $f->filterable, raw: true);
        }

        return $cols;
    }
}
