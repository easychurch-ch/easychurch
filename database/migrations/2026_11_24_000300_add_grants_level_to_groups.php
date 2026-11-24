<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gruppen und Teams können eine Rolle (Freischaltstufe) erteilen: Wer Mitglied ist, erhält die Rechte dieser Stufe aus der Matrix.
 * Mehrere Rollen addieren sich (kumulativ).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('people_groups', function (Blueprint $table) {
            $table->string('grants_level', 16)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('people_groups', fn (Blueprint $t) => $t->dropColumn('grants_level'));
    }
};