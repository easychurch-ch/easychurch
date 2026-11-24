<?php

use App\Support\LevelMatrix;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Master-Matrix der Freischaltstufen (Administration → Rollen & Rechte): Recht, Menüpunkt oder Feld je Stufe.
 * Der Ausgangsstand bildet das bisherige Verhalten ab (LevelMatrix::defaults).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('core_level_grants', function (Blueprint $table) {
            $table->string('level', 16);
            $table->string('key', 120);
            $table->primary(['level', 'key']);
        });
        LevelMatrix::seedDefaults();
    }

    public function down(): void
    {
        Schema::dropIfExists('core_level_grants');
    }
};
