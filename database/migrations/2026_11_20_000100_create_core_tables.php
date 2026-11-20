<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kern: Einstellungen, Protokoll, Fremd-IDs (kOOL-Zuordnung) und Importläufe.
 * Tabellenklassen (config/data/identity/system) stehen in config/tables.php.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('core_settings', function (Blueprint $table) {
            $table->string('namespace', 64);
            $table->string('key', 64);
            $table->json('value');
            $table->foreignId('updated_by')->nullable();
            $table->timestamps();
            $table->primary(['namespace', 'key']);
        });

        Schema::create('core_audit_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('entity', 64);
            $table->string('entity_id', 64)->nullable();
            $table->string('action', 32);
            // Änderungen als JSON; sensible Felder nur als ***
            $table->json('diff')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
            $table->index(['entity', 'entity_id']);
        });

        // Fremd-ID aus einem Altsystem → lokale ID. Wiederholte Migrationen aktualisieren statt doppelt anzulegen.
        Schema::create('core_external_ids', function (Blueprint $table) {
            $table->id();
            $table->string('source', 32);
            $table->string('entity', 64);
            $table->string('external_id', 128);
            $table->uuid('local_id');
            $table->timestamps();
            $table->unique(['source', 'entity', 'external_id']);
            $table->index(['entity', 'local_id']);
        });

        Schema::create('core_import_runs', function (Blueprint $table) {
            $table->id();
            $table->string('source', 32);
            $table->foreignId('user_id')->nullable();
            $table->string('status', 16); // running / done / failed
            $table->boolean('dry_run')->default(false);
            $table->json('stats')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('core_import_runs');
        Schema::dropIfExists('core_external_ids');
        Schema::dropIfExists('core_audit_log');
        Schema::dropIfExists('core_settings');
    }
};
