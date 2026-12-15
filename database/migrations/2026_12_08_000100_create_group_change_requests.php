<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Änderungswünsche zu «Ist eine Rolle», «Ist ein Team» und «Basisrolle» einer Gruppe: Angestellte wünschen,
 * die Systemadministration (Recht people.groups.roles) gibt frei oder lehnt ab.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('people_group_change_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('group_id')->constrained('people_groups')->cascadeOnDelete();
            $table->json('changes');                   // {is_role, is_team, grants_level}: gewünschter Stand
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 10)->default('pending');   // pending | approved | rejected
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('people_group_change_requests');
    }
};
