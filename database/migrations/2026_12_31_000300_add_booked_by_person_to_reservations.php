<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reservationen für eine andere Person buchen: booked_by_person_id = «Gebucht von», wenn es nicht das eigene Konto ist; created_by bleibt das Konto,
 * das die Reservation eingetippt hat. Recht reservations.behalf, Standard ab «Gemeindeleitung» (auch «Angestellte»).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('reservations_reservations', 'booked_by_person_id')) {
            Schema::table('reservations_reservations', function (Blueprint $table) {
                $table->foreignUuid('booked_by_person_id')->nullable()->after('created_by')->constrained('people_persons')->nullOnDelete();
            });
        }
        if (! DB::table('core_level_grants')->where('key', 'reservations.behalf')->exists()) {
            DB::table('core_level_grants')->insert(['level' => 'leadership', 'key' => 'reservations.behalf']);
        }
    }

    public function down(): void
    {
        // vorwärts-only
    }
};
