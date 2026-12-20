<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Spezialrechte, die nach einer Migration mit Leeren keiner Gruppe mehr zugeordnet werden konnten.
 * Klasse «config» (config/tables.php): bleibt beim Leeren stehen, bis jemand sie einer Gruppe zuweist oder verwirft.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('people_role_rights_kept', function (Blueprint $table) {
            $table->id();
            $table->string('group_name');
            $table->string('group_path', 1000)->nullable();
            $table->string('kool_id', 64)->nullable();
            $table->boolean('is_team')->default(false);
            $table->string('grants_level', 40)->nullable();
            $table->json('grant_keys');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('people_role_rights_kept');
    }
};
