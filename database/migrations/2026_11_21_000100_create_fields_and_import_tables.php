<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Zusatzfelder (ADR-0009) und Import (ADR-0008) wie in myChurchPortal:
 * Felder je Entität mit Werten als Text, Importprofile (JSON), Änderungen je Lauf (für Rückgängig).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('core_fields', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('entity', 64);           // z. B. people.person – nie umbenennen
            $table->string('key', 40);              // Kurzname, fest
            $table->string('label', 80);
            $table->string('type', 16);             // text, longtext, number, date, select, multiselect, boolean, email, phone, url
            $table->json('options')->nullable();    // Auswahlwerte
            $table->string('sensitivity', 16)->default('internal');
            $table->boolean('required')->default(false);
            $table->boolean('filterable')->default(true);
            $table->boolean('in_list')->default(false);
            $table->string('section', 60)->nullable();
            $table->integer('position')->default(0);
            $table->string('help_text', 200)->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->unique(['entity', 'key']);
        });

        Schema::create('core_field_values', function (Blueprint $table) {
            $table->foreignUuid('field_id')->constrained('core_fields')->cascadeOnDelete();
            $table->string('record_id', 64);
            $table->text('value');
            $table->timestamps();
            $table->primary(['field_id', 'record_id']);
            $table->index('record_id');
        });

        Schema::create('core_import_profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 120);
            $table->json('definition');             // formatVersion, source, formats[]
            $table->timestamps();
        });

        Schema::table('core_import_runs', function (Blueprint $table) {
            $table->uuid('profile_id')->nullable()->after('source');
            $table->string('profile_name', 120)->nullable()->after('profile_id');
            $table->json('files')->nullable()->after('stats');
            $table->string('storage_key', 64)->nullable()->after('files'); // hochgeladene Dateien bis zur Ausführung
        });

        Schema::create('core_import_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('run_id')->constrained('core_import_runs')->cascadeOnDelete();
            $table->integer('seq');
            $table->string('entity', 64);
            $table->string('record_id', 64);
            $table->string('action', 16);          // created / updated
            $table->json('previous')->nullable();
            $table->index(['run_id', 'seq']);
        });

        Schema::table('core_external_ids', function (Blueprint $table) {
            $table->unsignedBigInteger('run_id')->nullable()->after('local_id');
        });
    }

    public function down(): void
    {
        Schema::table('core_external_ids', fn (Blueprint $t) => $t->dropColumn('run_id'));
        Schema::dropIfExists('core_import_changes');
        Schema::table('core_import_runs', fn (Blueprint $t) => $t->dropColumn(['profile_id', 'profile_name', 'files', 'storage_key']));
        Schema::dropIfExists('core_import_profiles');
        Schema::dropIfExists('core_field_values');
        Schema::dropIfExists('core_fields');
    }
};
