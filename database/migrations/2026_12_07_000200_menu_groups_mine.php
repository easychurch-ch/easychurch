<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * «Meine Gruppen» ist jetzt ein Untermenüpunkt von «Gruppen». Er erhält die Stufe des bisherigen Menüpunkts «Meine Gruppen»
 * (sonst bliebe er in bestehenden Installationen unsichtbar, bis die Matrix gespeichert wird).
 */
return new class extends Migration
{
    public function up(): void
    {
        $levels = DB::table('core_level_grants')->where('key', 'menu.mygroups')->pluck('level')->all();
        foreach ($levels as $level) {
            if (! DB::table('core_level_grants')->where(['key' => 'menu.groups.mine', 'level' => $level])->exists()) {
                DB::table('core_level_grants')->insert(['level' => $level, 'key' => 'menu.groups.mine']);
            }
        }
    }

    public function down(): void
    {
        // vorwärts-only
    }
};
