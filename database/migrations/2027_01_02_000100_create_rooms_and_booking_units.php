<?php

use App\Modules\Reservations\Units;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Räume und Buchungseinheiten getrennt: reservations_resources (kind = room) ist, was man reserviert, reservations_rooms der einzelne Raum im Gebäude,
 * auch wenn er nicht buchbar ist. Bestehende Einträge werden auf Räume aufgeteilt (Units::ensureRooms); Reservationen bleiben, wie sie sind.
 * Bewusst ohne Fremdschlüssel: Räume und Zuordnung überleben das Leeren vor einer kOOL-Migration, Buchungseinheiten behalten dabei ihre ID.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('reservations_rooms')) {
            Schema::create('reservations_rooms', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('name', 190);
                $table->string('floor', 40)->nullable();
                $table->unsignedInteger('capacity')->nullable();
                $table->text('description')->nullable();
                $table->string('name_from', 190)->nullable();   // Name noch prüfen: aus dieser Buchungseinheit abgeleitet
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('reservations_resource_rooms')) {
            Schema::create('reservations_resource_rooms', function (Blueprint $table) {
                $table->uuid('resource_id');
                $table->uuid('room_id')->index();
                $table->primary(['resource_id', 'room_id']);
            });
        }
        Units::ensureRooms();

        // Neuer Menüpunkt «Buchungseinheiten»: gleiche Freigabe wie «Räume»
        foreach (['core_level_grants' => 'level', 'people_group_grants' => 'group_id'] as $table => $owner) {
            if (DB::table($table)->where('key', 'menu.admin.units')->exists()) {
                continue;
            }
            foreach (DB::table($table)->where('key', 'menu.admin.resources')->pluck($owner) as $id) {
                DB::table($table)->insert([$owner => $id, 'key' => 'menu.admin.units']);
            }
        }
    }

    public function down(): void
    {
        // vorwärts-only
    }
};
