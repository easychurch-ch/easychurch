<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Primärschlüssel einer Person von Hand bestimmen. Ohne Wahl gilt ihr zuerst eingetragener Schlüssel (KeysLists::PRIMARY). */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('keys_assignments', 'is_primary')) {
            Schema::table('keys_assignments', fn (Blueprint $table) => $table->boolean('is_primary')->default(false)->after('person_name'));
        }
    }

    public function down(): void
    {
        // vorwärts-only
    }
};
