<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Freischaltstufen: Besucher, Mitglied, Mitarbeiter, Leiter, Angestellte, Gemeindeleitung.
 * Die Stufe steht auf dem Personendatensatz und wird auf das verknüpfte Konto übertragen.
 * Bestehende Konten behalten ihre bisherigen Möglichkeiten und gelten als E-Mail-bestätigt.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('level', 16)->default('visitor')->after('tier');
        });
        Schema::table('people_persons', function (Blueprint $table) {
            $table->string('level', 16)->default('visitor')->after('status');
        });
        DB::table('users')->where('tier', 'staff')->update(['level' => 'staff']);
        DB::table('users')->where('tier', 'community')->update(['level' => 'member']);
        DB::table('users')->whereNull('email_verified_at')->update(['email_verified_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('people_persons', fn (Blueprint $t) => $t->dropColumn('level'));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('level'));
    }
};
