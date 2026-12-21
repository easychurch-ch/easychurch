<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Dienstbörse: Eine eingeteilte Person sucht für ihren Dienst Ersatz; angefragt werden die verfügbaren Personen des Dienstes.
 *  · rota_swaps: die Anfrage. status open | taken (übernommen) | swapped (abgetauscht) | cancelled (zurückgezogen).
 *    swap_event_ids: Termine, an denen die anfragende Person dafür einspringen würde (null = kein Abtauschen).
 *  · rota_swap_people: angefragte Personen; answer = 'no', wenn jemand nicht kann.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rota_swaps', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('slot_id')->nullable()->constrained('rota_slots')->nullOnDelete();
            $table->foreignUuid('event_id')->constrained('events_events')->cascadeOnDelete();
            $table->foreignUuid('duty_id')->constrained('rota_duties')->cascadeOnDelete();
            $table->foreignUuid('person_id')->constrained('people_persons')->cascadeOnDelete();
            $table->string('note', 300)->nullable();
            $table->json('swap_event_ids')->nullable();
            $table->string('status', 10)->default('open');
            $table->foreignUuid('taken_by')->nullable()->constrained('people_persons')->nullOnDelete();
            $table->foreignUuid('swapped_event_id')->nullable()->constrained('events_events')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'closed_at']);
        });
        Schema::create('rota_swap_people', function (Blueprint $table) {
            $table->foreignUuid('swap_id')->constrained('rota_swaps')->cascadeOnDelete();
            $table->foreignUuid('person_id')->constrained('people_persons')->cascadeOnDelete();
            $table->string('answer', 8)->nullable();
            $table->primary(['swap_id', 'person_id']);
            $table->index('person_id');
        });

        // Menüpunkt «Dienstbörse»: gleiche Stufen wie «Meine Dienste»
        foreach (DB::table('core_level_grants')->where('key', 'menu.rota.mine')->pluck('level') as $level) {
            DB::table('core_level_grants')->insertOrIgnore(['level' => $level, 'key' => 'menu.rota.swaps']);
        }
    }

    public function down(): void
    {
        // vorwärts-only
    }
};
