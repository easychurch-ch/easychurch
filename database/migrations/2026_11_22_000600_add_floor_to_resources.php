<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Geschoss eines Raums (für die Übersicht «je Geschoss eine Zeile»). Vorbelegt aus dem Namen: O… Obergeschoss, E… Erdgeschoss, U… Untergeschoss. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations_resources', fn (Blueprint $t) => $t->string('floor', 40)->nullable()->after('group_id'));
        $map = ['O' => 'Obergeschoss', 'E' => 'Erdgeschoss', 'U' => 'Untergeschoss'];
        foreach (DB::table('reservations_resources')->get(['id', 'name']) as $r) {
            if (preg_match('/^([OEU])\d/i', trim($r->name), $m)) {
                DB::table('reservations_resources')->where('id', $r->id)->update(['floor' => $map[strtoupper($m[1])]]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('reservations_resources', fn (Blueprint $t) => $t->dropColumn('floor'));
    }
};
