<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Menüpunkt «Support-Kategorien» in der Systemadministration: für bestehende Installationen in die Rechte-Matrix eintragen. */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('core_level_grants')->exists() && ! DB::table('core_level_grants')->where('key', 'menu.admin.support')->exists()) {
            DB::table('core_level_grants')->insert(['level' => 'leadership', 'key' => 'menu.admin.support']);
        }
    }

    public function down(): void
    {
        // vorwärts-only
    }
};
