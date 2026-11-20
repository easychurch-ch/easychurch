<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gespeicherte Ansichten einer Liste (Spalten, Sortierung, Filter, Suche, Seitengrösse).
 *  - privat: nur für den Besitzer
 *  - für alle: Besitzer schlägt vor (share_status = pending), die Systemadministration bewilligt (approved) oder lehnt ab.
 *    Änderungen an einer bewilligten Ansicht liegen als proposed_state bereit, bis sie bewilligt sind; bis dahin gilt der bewilligte Stand.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('core_views', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('list', 64);                          // Listen-ID, z. B. people.people – nie umbenennen
            $table->string('name', 80);
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->json('state');                               // bewilligter / privater Stand
            $table->json('proposed_state')->nullable();          // vorgeschlagene Änderung einer bewilligten Ansicht
            $table->string('share_status', 12)->default('none'); // none / pending / approved / rejected
            $table->string('reject_reason')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['list', 'owner_id']);
            $table->index(['list', 'share_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('core_views');
    }
};
