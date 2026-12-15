<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Personensuche und Personen sind ein Menüpunkt. Neuer Untermenüpunkt «Personen → Personensuche» (für Leser der Personen):
 * erhält die Stufe von «Personen → Alle Personen». Sonst bliebe er in bestehenden Installationen unsichtbar, bis die Matrix gespeichert wird.
 */
return new class extends Migration
{
    public function up(): void
    {
        $levels = DB::table('core_level_grants')->where('key', 'menu.people.all')->pluck('level')->all();
        foreach ($levels as $level) {
            if (! DB::table('core_level_grants')->where(['key' => 'menu.people.search', 'level' => $level])->exists()) {
                DB::table('core_level_grants')->insert(['level' => $level, 'key' => 'menu.people.search']);
            }
        }
    }

    public function down(): void
    {
        // vorwärts-only
    }
};
