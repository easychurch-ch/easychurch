<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Die Rechte-Matrix war ausser «Aufnahmen bestätigen» leer: Rechte kamen nur über freie Rollen. Ab sofort haben alle nicht sensiblen Rechte
 * die Stufe «Angestellte» und höher (sensible – Administration, Import, sensible Felder – bleiben beim Administrator).
 * Nur Rechte, die noch keiner Stufe zugewiesen sind, werden ergänzt; was ein Administrator in der Matrix gesetzt hat, bleibt.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (config('permissions') as $key => $def) {
            if (($def['sensitive'] ?? false) || DB::table('core_level_grants')->where('key', $key)->exists()) {
                continue;
            }
            DB::table('core_level_grants')->insert(['level' => 'employee', 'key' => $key]);
        }
    }

    public function down(): void
    {
        // Rechte der Matrix bleiben bestehen (vorwärts-only)
    }
};
