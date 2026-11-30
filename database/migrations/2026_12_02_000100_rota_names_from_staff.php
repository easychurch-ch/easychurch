<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Dienstplan mit vollen Namen (rota.names) neu ab «Mitarbeiter» statt ab «Gemeindeleitung»/«Angestellte».
 * Wer das Recht in der Matrix schon tiefer (Registriert, Mitglied) vergeben hat, behält diese Stufe.
 */
return new class extends Migration
{
    public function up(): void
    {
        $current = DB::table('core_level_grants')->where('key', 'rota.names')->pluck('level')->all();
        if (array_intersect($current, ['visitor', 'member', 'staff'])) {
            return;
        }
        DB::table('core_level_grants')->where('key', 'rota.names')->delete();
        DB::table('core_level_grants')->insert(['level' => 'staff', 'key' => 'rota.names']);
    }

    public function down(): void
    {
        // vorwärts-only
    }
};
