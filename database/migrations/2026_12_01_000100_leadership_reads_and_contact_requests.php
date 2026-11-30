<?php

use App\Support\Navigation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gemeindeleitung steht neu vor den Angestellten (User::LEVELS): Sie sieht alles, ändert aber nur wie ein Mitarbeiter.
 * Was bisher erst ab «Angestellte» galt, gilt damit für die Gemeindeleitung nicht mehr – die Leserechte (Personen ansehen, sensible Felder,
 * Protokoll, Dienstplan mit Namen, Systemadministration ansehen) werden deshalb auf «Gemeindeleitung» gesetzt.
 *
 * Kontaktanfragen: Mitarbeiter sehen in der Personensuche Adresse und Telefon und fragen E-Mail und Handy bei der Person an.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('people_contact_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('person_id')->constrained('people_persons')->cascadeOnDelete();   // angefragte Person
            $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
            $table->string('status', 10)->default('pending');   // pending | approved | rejected | revoked
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['person_id', 'status']);
            $table->index(['requested_by', 'person_id']);
        });

        $reads = array_merge(['people.read', 'people.fields.sensitive', 'admin.audit', 'rota.names'], Navigation::systemMenuKeys());
        $hasLeadership = DB::table('core_level_grants')->where('level', 'leadership')->pluck('key')->all();
        DB::table('core_level_grants')->whereIn('key', $hasLeadership)->where('level', 'employee')->delete();   // doppelt nach dem Tausch
        DB::table('core_level_grants')->whereIn('key', $reads)->where('level', 'employee')->update(['level' => 'leadership']);
        foreach (['people.directory.address' => 'staff', 'people.directory.phone' => 'staff', 'people.contact.request' => 'staff'] as $key => $level) {
            if (! DB::table('core_level_grants')->where('key', $key)->exists()) {
                DB::table('core_level_grants')->insert(['level' => $level, 'key' => $key]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('people_contact_requests');
    }
};
