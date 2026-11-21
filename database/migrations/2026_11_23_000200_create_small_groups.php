<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kleingruppen sind ein eigener Gruppentyp (wie in kOOL ko_kleingruppen): eigene Tabelle mit eigenen Feldern,
 * nicht verschachtelt und ohne Bezug zum Gruppenbaum. Bisherige Kleingruppen aus people_groups werden übernommen
 * (gleiche IDs, damit Verknüpfungen und kOOL-Zuordnung erhalten bleiben). Die Spalte people_groups.is_small_group bleibt
 * vorerst bestehen (ungenutzt) und fällt später weg.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('people_small_groups', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('type', 100)->nullable();            // frei, z. B. «Klassische Kleingruppen», «Saisonale Kleingruppe»
            $table->string('weekday', 16)->nullable();          // monday … sunday
            $table->string('meeting_time', 50)->nullable();     // z. B. «19.30 - 21.30»
            $table->string('rhythm', 16)->nullable();           // weekly / biweekly / monthly / irregular
            $table->string('location')->nullable();
            $table->string('region', 100)->nullable();
            $table->string('age_range', 20)->nullable();        // z. B. «20-30»
            $table->string('gender', 16)->nullable();           // mixed / female / male
            $table->unsignedSmallInteger('free_places')->nullable();
            $table->string('url')->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index('name');
        });

        Schema::create('people_small_group_members', function (Blueprint $table) {
            $table->foreignUuid('small_group_id')->constrained('people_small_groups')->cascadeOnDelete();
            $table->foreignUuid('person_id')->constrained('people_persons')->cascadeOnDelete();
            $table->string('role', 16)->default('member');      // member / leader / deputy
            $table->timestamps();
            $table->primary(['small_group_id', 'person_id']);
        });

        // Bisherige Kleingruppen übernehmen (Beschreibung mit Treffpunkt usw. bleibt als Text erhalten)
        $old = DB::table('people_groups')->where('is_small_group', true)->get();
        foreach ($old as $g) {
            DB::table('people_small_groups')->insert(['id' => $g->id, 'name' => $g->name, 'description' => $g->description, 'is_active' => $g->is_active, 'sort_order' => $g->sort_order,
                'created_at' => $g->created_at, 'updated_at' => $g->updated_at]);
            foreach (DB::table('people_group_members')->where('group_id', $g->id)->get() as $m) {
                DB::table('people_small_group_members')->insert(['small_group_id' => $g->id, 'person_id' => $m->person_id, 'role' => $m->role, 'created_at' => $m->created_at, 'updated_at' => $m->updated_at]);
            }
        }
        if ($old->isNotEmpty()) {
            $ids = $old->pluck('id')->all();
            DB::table('core_external_ids')->where('entity', 'people.group')->whereIn('local_id', $ids)->update(['entity' => 'people.small_group']);
            DB::table('people_groups')->whereIn('id', $ids)->delete();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('people_small_group_members');
        Schema::dropIfExists('people_small_groups');
    }
};
