<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Änderungswünsche von Personen an ihren eigenen Daten; Angestellte (Recht people.changes.approve) übernehmen sie. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('people_change_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('person_id')->constrained('people_persons')->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('changes');                                   // Feld → neuer Wert
            $table->string('status', 10)->default('pending');          // pending | approved | rejected
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['person_id', 'status']);
        });
        if (! DB::table('core_level_grants')->where('key', 'people.changes.approve')->exists()) {
            DB::table('core_level_grants')->insert(['level' => 'employee', 'key' => 'people.changes.approve']);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('people_change_requests');
    }
};
