<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Schliessgruppen des Schliesssystems und welche Gruppen und Teams darauf berechtigt sind.
 * group_id ohne Fremdschlüssel: Die Berechtigung überlebt das Leeren vor einer kOOL-Migration. Leer = Gruppe noch nicht gefunden, group_name sagt, welche gemeint ist.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('access_groups', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('name', 190)->unique();
            $t->string('description', 500)->nullable();
            $t->timestamps();
        });
        Schema::create('access_group_grants', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('access_group_id')->constrained('access_groups')->cascadeOnDelete();
            $t->uuid('group_id')->nullable()->index();
            $t->string('group_name', 190);
            $t->boolean('include_subgroups')->default(false);
            $t->boolean('from_file')->default(false);
            $t->timestamps();
            $t->unique(['access_group_id', 'group_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('access_group_grants');
        Schema::dropIfExists('access_groups');
    }
};
