<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Benutzer der Synology (Administration → Benutzer → «Synology-Benutzer»): Abbild der DSM-Benutzerliste, nur zum Ansehen.
 * last_login_at kommt aus dem Verbindungsprotokoll der Synology und bleibt hier erhalten, auch wenn DSM alte Einträge löscht.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('core_synology_users', function (Blueprint $table) {
            $table->id();
            $table->string('username', 190)->unique();
            $table->string('name', 255)->nullable();      // Beschreibung in DSM, meist der volle Name
            $table->string('email', 190)->nullable();
            $table->boolean('is_active')->default(true);   // in DSM deaktiviert oder abgelaufen = false
            $table->dateTime('last_login_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        // vorwärts-only
    }
};
