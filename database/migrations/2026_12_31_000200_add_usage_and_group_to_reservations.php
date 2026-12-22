<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Reservationen: für die Gemeinde oder privat, und für welche Gruppe, welches Team oder welche Kleingruppe. Ältere Reservationen bleiben ohne Angabe. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('reservations_reservations', 'usage_type')) {
            return;
        }
        Schema::table('reservations_reservations', function (Blueprint $table) {
            $table->string('usage_type', 16)->nullable()->after('ends_at');   // church / private; null = nicht erfasst
            $table->foreignUuid('for_group_id')->nullable()->after('usage_type')->constrained('people_groups')->nullOnDelete();
            $table->foreignUuid('for_small_group_id')->nullable()->after('for_group_id')->constrained('people_small_groups')->nullOnDelete();
        });
    }

    public function down(): void
    {
        // vorwärts-only
    }
};
