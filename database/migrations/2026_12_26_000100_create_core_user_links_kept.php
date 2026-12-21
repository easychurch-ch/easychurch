<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Konten, deren Person nach einer Migration mit Leeren nicht mehr eindeutig zu finden war (siehe UserLinkKeeper).
 * Klasse «identity» (config/tables.php): bleibt beim Leeren stehen, bis das Konto wieder verknüpft oder gelöscht ist.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('core_user_links_kept', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $table->uuid('person_id');
            $table->string('kool_id', 64)->nullable();
            $table->string('first_name');
            $table->string('last_name');
            $table->json('emails');
            $table->string('level', 16)->default('visitor');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('core_user_links_kept');
    }
};
