<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Synology-Benutzer: passende Person (person_id, wird beim Öffnen der Liste neu bestimmt), Art des Treffers und Zeitpunkt der letzten Einladung. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('core_synology_users', function (Blueprint $table) {
            $table->foreignUuid('person_id')->nullable()->constrained('people_persons')->nullOnDelete();
            $table->string('person_match', 16)->default('none');   // account | both | email | name | ambiguous | none
            $table->dateTime('invited_at')->nullable();
        });
    }

    public function down(): void
    {
        // vorwärts-only
    }
};
