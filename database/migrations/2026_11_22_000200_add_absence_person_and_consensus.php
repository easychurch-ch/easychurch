<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Absenzen werden einer Person zugeordnet (person_id; bisher nur Name), damit auch für andere erfasst werden kann.
 * Konsensus (Verfügbarkeitsumfrage wie kOOL): pro Dienst einschaltbar; Antwort je Termin, Dienst und Person (yes/maybe/no),
 * dazu ein Kommentar der Person pro Dienst.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('finder_absences', function (Blueprint $table) {
            $table->foreignUuid('person_id')->nullable()->after('user_id')->constrained('people_persons')->nullOnDelete();
        });
        Schema::table('rota_duties', function (Blueprint $table) {
            $table->boolean('allow_consensus')->default(false)->after('description');
            $table->text('consensus_description')->nullable()->after('allow_consensus');
        });
        Schema::create('rota_consensus', function (Blueprint $table) {
            $table->foreignUuid('event_id')->constrained('events_events')->cascadeOnDelete();
            $table->foreignUuid('duty_id')->constrained('rota_duties')->cascadeOnDelete();
            $table->foreignUuid('person_id')->constrained('people_persons')->cascadeOnDelete();
            $table->string('answer', 8);   // yes / maybe / no
            $table->timestamps();
            $table->primary(['event_id', 'duty_id', 'person_id']);
            $table->index(['person_id', 'duty_id']);
        });
        Schema::create('rota_consensus_comments', function (Blueprint $table) {
            $table->foreignUuid('duty_id')->constrained('rota_duties')->cascadeOnDelete();
            $table->foreignUuid('person_id')->constrained('people_persons')->cascadeOnDelete();
            $table->text('comment');
            $table->timestamps();
            $table->primary(['duty_id', 'person_id']);
        });

        // Bestehende Absenzen: Person über das Benutzerkonto, sonst über den vollen Namen
        foreach (DB::table('finder_absences')->get() as $a) {
            $pid = $a->user_id ? DB::table('people_persons')->where('user_id', $a->user_id)->value('id') : null;
            $pid ??= DB::table('people_persons')->whereNull('deleted_at')->whereRaw("trim(concat_ws(' ', first_name, last_name)) = ?", [trim($a->person_name)])->value('id');
            if ($pid) {
                DB::table('finder_absences')->where('id', $a->id)->update(['person_id' => $pid]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rota_consensus_comments');
        Schema::dropIfExists('rota_consensus');
        Schema::table('rota_duties', fn (Blueprint $t) => $t->dropColumn(['allow_consensus', 'consensus_description']));
        Schema::table('finder_absences', function (Blueprint $t) {
            $t->dropConstrainedForeignId('person_id');
        });
    }
};
