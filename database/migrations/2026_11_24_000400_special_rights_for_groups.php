<?php

use App\Support\LevelMatrix;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Spezialrechte: Gruppen/Teams werden als Rolle markiert (is_role), erhalten eine Basisrolle (grants_level) und einzelne Zusatzrechte.
 * Die Matrix der Standardrollen vererbt nach rechts; je Schlüssel bleibt nur die niedrigste Stufe gespeichert.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('people_groups', function (Blueprint $table) {
            $table->boolean('is_role')->default(false);
        });
        DB::table('people_groups')->whereNotNull('grants_level')->update(['is_role' => true]);
        Schema::create('people_group_grants', function (Blueprint $table) {
            $table->foreignUuid('group_id')->constrained('people_groups')->cascadeOnDelete();
            $table->string('key', 120);
            $table->primary(['group_id', 'key']);
        });
        LevelMatrix::normalize();
    }

    public function down(): void
    {
        Schema::dropIfExists('people_group_grants');
        Schema::table('people_groups', fn (Blueprint $t) => $t->dropColumn('is_role'));
    }
};