<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Automatisches Einteilen:
 *  · rota_preferences: wie oft eine Person einen Dienst höchstens pro Monat leisten möchte (0 = bis auf Weiteres nicht; keine Zeile = keine Vorgabe).
 *  · rota_duties.people_needed: so viele Personen teilt die Automatik je Termin ein (0 = dieser Dienst wird nicht automatisch besetzt).
 *    Vorbelegung: so viele, wie bisher üblicherweise eingeteilt waren, sonst 1.
 *  · rota_drafts / rota_draft_slots: der eine Entwurf; er steht erst nach dem Annehmen im Plan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rota_preferences', function (Blueprint $table) {
            $table->foreignUuid('duty_id')->constrained('rota_duties')->cascadeOnDelete();
            $table->foreignUuid('person_id')->constrained('people_persons')->cascadeOnDelete();
            $table->unsignedTinyInteger('max_per_month');
            $table->timestamps();
            $table->primary(['duty_id', 'person_id']);
        });
        Schema::table('rota_duties', function (Blueprint $table) {
            $table->unsignedTinyInteger('people_needed')->default(1)->after('description');
        });
        Schema::create('rota_drafts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->date('from_date');
            $table->date('to_date');   // ausschliesslich
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('rota_draft_slots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('draft_id')->constrained('rota_drafts')->cascadeOnDelete();
            $table->foreignUuid('event_id')->constrained('events_events')->cascadeOnDelete();
            $table->foreignUuid('duty_id')->constrained('rota_duties')->cascadeOnDelete();
            $table->foreignUuid('person_id')->constrained('people_persons')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['event_id', 'duty_id', 'person_id']);
        });

        $usual = DB::table('rota_slots')->selectRaw('duty_id, event_id, count(*) n')->groupBy('duty_id', 'event_id')->get()->groupBy('duty_id');
        foreach ($usual as $dutyId => $rows) {
            $counts = $rows->pluck('n')->sort()->values();
            DB::table('rota_duties')->where('id', $dutyId)->update(['people_needed' => min(20, max(1, (int) $counts[intdiv($counts->count(), 2)]))]);
        }
    }

    public function down(): void
    {
        // vorwärts-only
    }
};
