<?php

use App\Support\LevelRules;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Regeln für die Standardrollen: Eine Person erhält eine Rolle, wenn die Regel zutrifft (Personenfelder und/oder Gruppenmitgliedschaft).
 * Gruppen werden über ihren Namen angesprochen, damit die Regeln schon vor der Migration der Gruppen bestehen.
 * users.auto_created: Konten, die das System aus einer Regel angelegt hat (ohne Passwort, ohne Mail) – das Onboarding folgt später.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('core_level_rules', function (Blueprint $table) {
            $table->string('level', 16)->primary();
            $table->string('match', 3)->default('any');   // any = eine Bedingung genügt (ODER), all = alle müssen zutreffen (UND)
            $table->json('conditions');
            $table->timestamps();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('auto_created')->default(false)->after('is_local');
        });
        LevelRules::seedDefaults();
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('auto_created'));
        Schema::dropIfExists('core_level_rules');
    }
};
