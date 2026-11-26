<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Auch die als sensibel markierten Rechte (Administration, Import, sensible Felder) stehen ab «Angestellte» zur Verfügung.
 * Wieder nur für Rechte, die noch keiner Stufe zugewiesen sind; Einstellungen aus der Matrix bleiben.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (config('permissions') as $key => $def) {
            if (! DB::table('core_level_grants')->where('key', $key)->exists()) {
                DB::table('core_level_grants')->insert(['level' => 'employee', 'key' => $key]);
            }
        }
    }

    public function down(): void
    {
        // vorwärts-only
    }
};
