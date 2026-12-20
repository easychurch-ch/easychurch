<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Menüpunkt «Darstellung → Menü» (eigene Menüpunkte): wie die übrigen Seiten der Systemadministration ab Gemeindeleitung sichtbar
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('core_level_grants')->exists() && ! DB::table('core_level_grants')->where('key', 'menu.admin.menu')->exists()) {
            DB::table('core_level_grants')->insert(['level' => 'leadership', 'key' => 'menu.admin.menu']);
        }
    }

    public function down(): void
    {
        // vorwärts-only
    }
};
