<?php

use App\Modules\Reservations\ReservationsRepo;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Räume und Material getrennt (Administration → Infrastruktur). Bestehende Einträge werden vorbelegt; der neue Menüpunkt «Material» gilt für dieselben Rollen wie bisher «Räume & Material». */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations_resources', fn (Blueprint $t) => $t->string('kind', 10)->default('room')->after('group_id'));
        foreach (DB::table('reservations_resources as r')->leftJoin('reservations_groups as g', 'g.id', '=', 'r.group_id')->get(['r.id', 'r.name', 'r.floor', 'r.capacity', 'g.name as group_name']) as $r) {
            DB::table('reservations_resources')->where('id', $r->id)->update(['kind' => ReservationsRepo::guessKind($r->name, $r->group_name, $r->floor, $r->capacity)]);
        }

        // Menüpunkt in Matrix und Spezialrechten: gleiche Freigabe wie der bisherige gemeinsame Punkt
        foreach (['core_level_grants' => 'level', 'people_group_grants' => 'group_id'] as $table => $owner) {
            if (DB::table($table)->where('key', 'menu.admin.material')->exists()) {
                continue;
            }
            foreach (DB::table($table)->where('key', 'menu.admin.resources')->pluck($owner) as $id) {
                DB::table($table)->insert([$owner => $id, 'key' => 'menu.admin.material']);
            }
        }
    }

    public function down(): void
    {
        // vorwärts-only
    }
};
