<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Synology-Benutzer: Angaben aus dem persönlichen Ordner unter «homes» (siehe SynologyHomes). Gespeichert werden nur Zeitpunkte, nie Dateinamen. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('core_synology_users', function (Blueprint $table) {
            $table->boolean('home_exists')->nullable();       // null = unbekannt (nicht lesbar)
            $table->dateTime('home_created_at')->nullable();  // Ordner erstellt = Konto besteht seit
            $table->dateTime('home_active_at')->nullable();   // jüngstes Änderungsdatum aller Dateien und Ordner darin
            $table->dateTime('home_checked_at')->nullable();
            $table->boolean('is_protected')->default(false);  // Administrator, Systemkonto oder DSM-Konto von easychurch: nie zum Löschen empfehlen
        });
    }

    public function down(): void
    {
        // vorwärts-only
    }
};
