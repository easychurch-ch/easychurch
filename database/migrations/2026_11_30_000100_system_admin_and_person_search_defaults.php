<?php

use App\Support\Navigation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Systemadministration (nur ansehen) erst ab «Angestellte»; Personensuche für alle ab «Registriert».
 * Die Rechte zum Ändern dort (ADMIN_ONLY) liegen standardmässig nur beim Administrator; ein Haken «Angestellte» wird entfernt (Matrix: neu vergebbar).
 * Menüpunkte der Systemadministration, die noch auf dem alten Standard «Mitglied» stehen, wandern auf «Angestellte»
 * (was ein Administrator anders gesetzt hat, bleibt). Neue Schlüssel werden ergänzt, wenn sie noch keine Stufe haben.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('core_level_grants')->whereIn('key', Navigation::systemMenuKeys())->where('level', 'member')->update(['level' => 'employee']);
        foreach (['people.search' => 'visitor', 'menu.search' => 'visitor'] as $key => $level) {
            if (! DB::table('core_level_grants')->where('key', $key)->exists()) {
                DB::table('core_level_grants')->insert(['level' => $level, 'key' => $key]);
            }
        }
        // Ändern in der Systemadministration: standardmässig nur der Administrator (bisher ab «Angestellte»)
        DB::table('core_level_grants')->whereIn('key', \App\Support\LevelMatrix::ADMIN_ONLY)->where('level', 'employee')->delete();
        foreach (Navigation::systemMenuKeys() as $key) {   // z. B. neu verschobene Punkte ohne Eintrag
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