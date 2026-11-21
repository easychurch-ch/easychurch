<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Persönliche iCal-Abo-Links für Dienst-Einsätze: ein geheimer Token pro Person (erneuerbar). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rota_ical_tokens', function (Blueprint $table) {
            $table->foreignUuid('person_id')->primary()->constrained('people_persons')->cascadeOnDelete();
            $table->string('token', 64)->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rota_ical_tokens');
    }
};
