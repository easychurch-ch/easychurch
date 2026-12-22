<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Profilbilder der Konten (siehe App\Support\Avatar). Bilder als Base64, damit die Datenbank-Sicherung sie unverändert mitnimmt. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('core_avatars')) {
            return;
        }
        Schema::create('core_avatars', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $table->mediumText('own')->nullable();                 // selbst hochgeladen, hat immer Vorrang
            $table->dateTime('own_at')->nullable();
            $table->mediumText('gravatar')->nullable();            // Zwischenspeicher; null = Gravatar hat kein Bild
            $table->char('gravatar_hash', 64)->nullable();         // gilt nur, solange die E-Mail-Adresse gleich bleibt
            $table->dateTime('gravatar_at')->nullable();           // zuletzt gefragt; null = neu fragen
        });
    }

    public function down(): void
    {
        // vorwärts-only
    }
};
