<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Gruppenart «Kleingruppe» (neben «Team»): erscheint im Bereich Kleingruppen und in der Gruppenauswahl bei den Personen. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('people_groups', fn (Blueprint $t) => $t->boolean('is_small_group')->default(false)->after('is_team'));
    }

    public function down(): void
    {
        Schema::table('people_groups', fn (Blueprint $t) => $t->dropColumn('is_small_group'));
    }
};
