<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Zweiter Faktor für Konten mit Passwort (App\Support\TwoFactor): Geheimnis verschlüsselt, Notfallcodes nur als Hash. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('core_two_factor', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $table->text('secret');
            $table->unsignedBigInteger('last_step')->default(0);   // zuletzt benutzter Zeitschritt: jeder Code gilt nur einmal
            $table->json('recovery_codes');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('core_two_factor');
    }
};
