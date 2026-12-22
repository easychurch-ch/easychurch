<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Die aus kOOL übernommene Gruppe «Raum» heisst neu «Räume» (Mehrzahl, wie im Haus beim Reservieren). */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('reservations_groups')->where('name', 'Raum')->update(['name' => 'Räume']);
    }

    public function down(): void
    {
        // Name bleibt
    }
};
