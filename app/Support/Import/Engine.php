<?php

namespace App\Support\Import;

use App\Support\CustomFields\CustomFields;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

/**
 * Import ausführen (ADR-0008, wie core/import/engine.ts). Alles in einer Transaktion; für die Vorschau
 * wird sie am Ende zurückgerollt – die Vorschau prüft also genau dasselbe wie der echte Lauf.
 * Jede Zeile hat einen eigenen Savepoint: eine fehlerhafte Zeile wird übersprungen, der Rest läuft weiter.
 */
final class Engine
{
    public const MAX_ERRORS = 200;

    public const SAMPLE = 3;

    private const CF = 'cf.';

    private int $seq = 0;

    /** @return array<string, Target> */
    public static function targets(): array
    {
        $out = [];
        foreach (config('import.targets', []) as $class) {
            $t = app($class);
            $out[$t->entity()] = $t;
        }

        return $out;
    }

    public static function target(string $entity): ?Target
    {
        return self::targets()[$entity] ?? null;
    }

    /**
     * @param  list<array{name: string, bytes: string}>  $files
     * @return array{formats: list<array>, created: int, updated: int, errors: int}
     */
    public function run(array $profile, array $files, Context $ctx, bool $dryRun): array
    {
        $result = ['formats' => [], 'created' => 0, 'updated' => 0, 'errors' => 0];
        DB::beginTransaction();
        try {
            foreach ($profile['formats'] as $fmt) {
                $target = self::target($fmt['target']);
                $file = collect($files)->first(fn ($f) => Profile::fileMatches($fmt['file'], $f['name']));
                $r = ['key' => $fmt['key'], 'target' => $fmt['target'], 'file' => $file['name'] ?? null, 'rows' => 0,
                    'created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'errors' => [], 'sample' => [], 'problem' => null];
                if (! $file) {
                    $r['problem'] = "Keine Datei passt zu „{$fmt['file']}“";
                    $result['formats'][] = $r;

                    continue;
                }
                ['header' => $header, 'records' => $records] = Csv::records($file['bytes'], $fmt['encoding'], $fmt['delimiter']);
                $r['rows'] = count($records);
                if ($problem = $this->check($fmt, $target, $header)) {
                    $r['problem'] = $problem;
                    $result['formats'][] = $r;

                    continue;
                }
                foreach ($records as $i => $rec) {
                    try {
                        $outcome = DB::transaction(fn () => $this->row($profile, $fmt, $target, $rec, $ctx)); // Savepoint
                        $r[$outcome['kind']]++;
                        if (count($r['sample']) < self::SAMPLE) {
                            $r['sample'][] = $outcome['values'];
                        }
                    } catch (Throwable $e) {
                        $r['skipped']++;
                        if (count($r['errors']) < self::MAX_ERRORS) {
                            $msg = $e instanceof ValidationException ? implode('; ', $e->validator->errors()->all()) : $e->getMessage();
                            $r['errors'][] = ['row' => $i + 2, 'message' => $msg]; // Zeile in der Datei (1 = Kopf)
                        }
                    }
                }
                $result['created'] += $r['created'];
                $result['updated'] += $r['updated'];
                $result['errors'] += $r['skipped'];
                $result['formats'][] = $r;
            }
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        return $result;
    }

    /** Prüft ein Satzformat gegen das Ziel (Felder vorhanden, Spalten in der Datei). */
    private function check(array $fmt, ?Target $target, array $header): ?string
    {
        if (! $target) {
            return "Unbekanntes Importziel „{$fmt['target']}“";
        }
        $fields = [...array_column($fmt['columns'], 'field'), ...array_keys($fmt['defaults'])];
        foreach ($fields as $f) {
            if (str_starts_with($f, self::CF)) {
                if (! $target->customFields()) {
                    return "{$fmt['target']} hat keine Zusatzfelder („{$f}“)";
                }
            } elseif (! $target->field($f)) {
                return "Unbekanntes Feld „{$f}“ für {$fmt['target']}";
            }
        }
        $missing = array_diff([...array_column($fmt['columns'], 'column'), ...($fmt['externalId'] ? [$fmt['externalId']] : [])], $header);
        if ($missing) {
            return 'Spalten fehlen in der Datei: '.implode(', ', $missing);
        }
        foreach ($fmt['match'] as $m) {
            if (! $target->field($m)) {
                return "Abgleichsfeld „{$m}“ unbekannt";
            }
        }

        return null;
    }

    /** Zelle → Zielfeld (mit Wertübersetzung und Standardwerten). @return array<string, string> */
    private static function mapRow(array $rec, array $fmt): array
    {
        $out = [];
        foreach ($fmt['defaults'] as $field => $v) {
            $out[$field] = (string) $v;
        }
        foreach ($fmt['columns'] as $c) {
            $raw = trim((string) ($rec[$c['column']] ?? ''));
            if ($raw === '' && isset($c['default'])) {
                $raw = (string) $c['default'];
            }
            if ($raw !== '' && isset($c['map'][$raw])) {
                $raw = (string) $c['map'][$raw];
            }
            if ($raw !== '' || ! isset($out[$c['field']])) {
                $out[$c['field']] = $raw;
            }
        }

        return $out;
    }

    /** @return array{kind: string, values: array} */
    private function row(array $profile, array $fmt, Target $target, array $rec, Context $ctx): array
    {
        $values = [];
        $custom = [];
        foreach (self::mapRow($rec, $fmt) as $field => $raw) {
            if (str_starts_with($field, self::CF)) {
                $custom[substr($field, strlen(self::CF))] = $raw === '' ? null : $raw;

                continue;
            }
            $def = $target->field($field);
            try {
                $v = Profile::convert($def, $raw, $fmt['dateFormat']);
            } catch (InvalidArgumentException $e) {
                throw new InvalidArgumentException("{$field}: {$e->getMessage()}");
            }
            if ($def['type'] === 'ref' && $v !== null) {
                $id = self::lookup($profile['source'], $def['ref'], (string) $v);
                if (! $id) {
                    throw new InvalidArgumentException("{$field}: Verweis „{$v}“ ({$def['ref']}) nicht gefunden");
                }
                $v = $id;
            }
            $values[$field] = $v;
        }

        $extId = $fmt['externalId'] ? (trim((string) ($rec[$fmt['externalId']] ?? '')) ?: null) : null;
        $existing = $extId ? self::lookup($profile['source'], $fmt['target'], $extId)
            : ($fmt['match'] ? $target->find($values, $fmt['match']) : null);
        $shown = $values + array_combine(array_map(fn ($k) => self::CF.$k, array_keys($custom)), array_values($custom));

        if (($existing && $fmt['mode'] === 'create') || (! $existing && $fmt['mode'] === 'update')) {
            return ['kind' => 'skipped', 'values' => $shown];
        }

        if (! $existing) {
            $missing = array_values(array_filter(array_map(fn ($f) => ! empty($f['required']) && ($values[$f['key']] ?? null) === null ? $f['key'] : null, $target->fields())));
            if ($missing) {
                throw new InvalidArgumentException('Pflichtfeld fehlt: '.implode(', ', $missing));
            }
            $id = $target->create($values, $ctx);
            if ($custom && $target->customFields()) {
                CustomFields::set($target->customFields(), $id, $custom, true);
            }
            if ($extId) {
                self::remember($profile['source'], $fmt['target'], $extId, $id, $ctx->runId);
            }
            $this->change($ctx->runId, $fmt['target'], $id, 'created', null);

            return ['kind' => 'created', 'values' => $shown];
        }

        $previous = $target->update($existing, $values, $ctx);
        if ($custom && $target->customFields()) {
            foreach (CustomFields::set($target->customFields(), $existing, $custom, true, raw: true) as $k => $d) {
                $previous[$k] = $d['from'];
            }
        }
        if ($extId) {
            self::remember($profile['source'], $fmt['target'], $extId, $existing, $ctx->runId);
        }
        if ($previous === []) {
            return ['kind' => 'unchanged', 'values' => $shown];
        }
        $this->change($ctx->runId, $fmt['target'], $existing, 'updated', $previous);

        return ['kind' => 'updated', 'values' => $shown];
    }

    private function change(int $runId, string $entity, string $recordId, string $action, ?array $previous): void
    {
        DB::table('core_import_changes')->insert([
            'run_id' => $runId, 'seq' => ++$this->seq, 'entity' => $entity, 'record_id' => $recordId, 'action' => $action,
            'previous' => $previous === null ? null : json_encode($previous, JSON_UNESCAPED_UNICODE),
        ]);
    }

    public static function lookup(string $source, string $entity, string $externalId): ?string
    {
        return DB::table('core_external_ids')->where(['source' => $source, 'entity' => $entity, 'external_id' => $externalId])->value('local_id');
    }

    private static function remember(string $source, string $entity, string $externalId, string $recordId, int $runId): void
    {
        DB::table('core_external_ids')->updateOrInsert(
            ['source' => $source, 'entity' => $entity, 'external_id' => $externalId],
            ['local_id' => $recordId, 'run_id' => $runId, 'updated_at' => now(), 'created_at' => now()],
        );
    }

    /** Lauf rückgängig machen: Änderungen in umgekehrter Reihenfolge zurücknehmen. Gibt die Anzahl zurück. */
    public static function undo(int $runId): int
    {
        $changes = DB::table('core_import_changes')->where('run_id', $runId)->orderByDesc('seq')->get();
        DB::transaction(function () use ($changes) {
            foreach ($changes as $c) {
                $target = self::target($c->entity) ?? throw new InvalidArgumentException("Importziel {$c->entity} fehlt");
                if ($c->action === 'created') {
                    if ($target->customFields()) {
                        CustomFields::deleteAll($target->customFields(), $c->record_id);
                    }
                    $target->remove($c->record_id);
                    DB::table('core_external_ids')->where(['entity' => $c->entity, 'local_id' => $c->record_id])->delete();
                } else {
                    $previous = (array) json_decode((string) $c->previous, true);
                    $fields = array_filter($previous, fn ($k) => ! str_starts_with($k, self::CF), ARRAY_FILTER_USE_KEY);
                    $custom = [];
                    foreach ($previous as $k => $v) {
                        if (str_starts_with($k, self::CF)) {
                            $custom[substr($k, strlen(self::CF))] = $v === null ? null : (string) $v;
                        }
                    }
                    if ($fields) {
                        $target->restore($c->record_id, $fields);
                    }
                    if ($custom && $target->customFields()) {
                        // Rohwerte zurückschreiben (Mehrfachauswahl liegt als JSON vor)
                        foreach ($custom as $key => $v) {
                            $fid = DB::table('core_fields')->where(['entity' => $target->customFields(), 'key' => $key])->value('id');
                            if (! $fid) {
                                continue;
                            }
                            $v === null
                                ? DB::table('core_field_values')->where(['field_id' => $fid, 'record_id' => $c->record_id])->delete()
                                : DB::table('core_field_values')->updateOrInsert(['field_id' => $fid, 'record_id' => $c->record_id], ['value' => $v, 'updated_at' => now()]);
                        }
                    }
                }
            }
        });

        return $changes->count();
    }
}
