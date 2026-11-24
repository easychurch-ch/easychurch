<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Weitere Standardfelder der Person (aus kOOL): Firma, Abteilung, Schlüssel, Versand, Eintritt/Austritt, Taufe, Todestag.
 * Alles nullable – bestehende Daten bleiben unberührt (rückwärtskompatibel).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('people_persons', function (Blueprint $table) {
            $table->string('company')->nullable();
            $table->string('department')->nullable();
            $table->string('key_codes')->nullable();                // Schlüsselcodes, sensibel
            $table->boolean('monthly_mailing')->default(false);     // Monatsversand
            $table->string('mailing_items')->nullable();            // Versand-Objekte, z. B. «Dienstplan»
            $table->string('export_address', 16)->nullable();       // default / yes / no – Adresse für Export
            $table->date('joined_on')->nullable();                  // Eintritt
            $table->date('left_on')->nullable();                    // Austritt
            $table->date('baptized_on')->nullable();                // Taufe
            $table->date('died_on')->nullable();                    // Todestag
        });
    }

    public function down(): void
    {
        Schema::table('people_persons', fn (Blueprint $t) => $t->dropColumn([
            'company', 'department', 'key_codes', 'monthly_mailing', 'mailing_items', 'export_address', 'joined_on', 'left_on', 'baptized_on', 'died_on',
        ]));
    }
};
