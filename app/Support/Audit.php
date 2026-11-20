<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** Protokoll (core_audit_log). Sensible Werte nie im Klartext übergeben – nur „***“. */
class Audit
{
    public static function log(string $entity, ?string $entityId, string $action, ?array $diff = null, ?int $userId = null): void
    {
        DB::table('core_audit_log')->insert([
            'user_id' => $userId ?? auth()->id(),
            'entity' => $entity,
            'entity_id' => $entityId,
            'action' => $action,
            'diff' => $diff === null ? null : json_encode($diff, JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
        ]);
    }
}
