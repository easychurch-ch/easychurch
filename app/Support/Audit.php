<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** Protokoll (core_audit_log). Sensible Werte nie im Klartext – nur „***“ (diff mit $sensitive). */
class Audit
{
    public static function log(string $entity, ?string $entityId, string $action, ?array $diff = null, ?int $userId = null): void
    {
        $impersonator = Impersonation::impersonatorId();
        if ($impersonator) {   // Administrator mit angenommener Identität: auch ins Anwendungsprotokoll (storage/logs)
            \Illuminate\Support\Facades\Log::info('Änderung mit angenommener Identität', ['admin_id' => $impersonator, 'user_id' => $userId ?? auth()->id(), 'entity' => $entity, 'id' => $entityId, 'action' => $action]);
        }
        DB::table('core_audit_log')->insert([
            'user_id' => $userId ?? auth()->id(),
            'impersonator_id' => $impersonator,
            'entity' => $entity,
            'entity_id' => $entityId,
            'action' => $action,
            'diff' => $diff === null ? null : json_encode($diff, JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
        ]);
    }

    /**
     * Geänderte Felder als ['feld' => ['from' => alt, 'to' => neu]], sensible als ***. Leer = keine Änderung.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @param  list<string>  $sensitive
     * @return array<string, array{from: mixed, to: mixed}>
     */
    public static function diff(array $before, array $after, array $sensitive = []): array
    {
        $out = [];
        foreach ($after as $k => $to) {
            $from = $before[$k] ?? null;
            $norm = fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : ($v === '' ? null : $v);
            if ((string) $norm($from) === (string) $norm($to)) {
                continue;
            }
            $out[$k] = in_array($k, $sensitive, true) ? ['from' => '***', 'to' => '***'] : ['from' => $norm($from), 'to' => $norm($to)];
        }

        return $out;
    }
}
