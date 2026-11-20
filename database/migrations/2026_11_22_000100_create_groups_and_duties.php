<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gruppen (wie kOOL) und Dienste mit Teams.
 *  · people_groups: Gruppen mit Untergruppen; is_team = kann einem Dienst zugeteilt werden. people_group_members: Mitglieder (Rolle member/leader).
 *  · rota_teams wird zu rota_duties (ein Dienst = Art der Mitarbeit an einem Anlass); rota_slots.team_id → duty_id.
 *  · Dienst: Teams (rota_duty_groups), einzelne Personen direkt (rota_duty_people mode include) oder ausgeschlossen (exclude),
 *    Standard-Termingruppen (rota_duty_event_groups).
 *  · Termin: rota_enabled (null = Standard der Termingruppe), rota_event_duties: ad hoc ergänzte (add) oder abgewählte (exclude) Dienste.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('people_groups', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('parent_id')->nullable()->constrained('people_groups')->nullOnDelete();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->boolean('is_team')->default(false);
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
            $table->index('parent_id');
        });
        Schema::create('people_group_members', function (Blueprint $table) {
            $table->foreignUuid('group_id')->constrained('people_groups')->cascadeOnDelete();
            $table->foreignUuid('person_id')->constrained('people_persons')->cascadeOnDelete();
            $table->string('role', 16)->default('member');   // member / leader
            $table->timestamps();
            $table->primary(['group_id', 'person_id']);
            $table->index('person_id');
        });

        Schema::rename('rota_teams', 'rota_duties');
        Schema::table('rota_slots', fn (Blueprint $t) => $t->renameColumn('team_id', 'duty_id'));
        Schema::table('rota_duties', fn (Blueprint $t) => $t->text('description')->nullable()->after('name'));

        Schema::create('rota_duty_groups', function (Blueprint $table) {
            $table->foreignUuid('duty_id')->constrained('rota_duties')->cascadeOnDelete();
            $table->foreignUuid('group_id')->constrained('people_groups')->cascadeOnDelete();
            $table->primary(['duty_id', 'group_id']);
        });
        Schema::create('rota_duty_people', function (Blueprint $table) {
            $table->foreignUuid('duty_id')->constrained('rota_duties')->cascadeOnDelete();
            $table->foreignUuid('person_id')->constrained('people_persons')->cascadeOnDelete();
            $table->string('mode', 8)->default('include');   // include = direkt dabei, exclude = aus den Teams ausgeschlossen
            $table->primary(['duty_id', 'person_id']);
        });
        Schema::create('rota_duty_event_groups', function (Blueprint $table) {
            $table->foreignUuid('duty_id')->constrained('rota_duties')->cascadeOnDelete();
            $table->foreignUuid('event_group_id')->constrained('events_groups')->cascadeOnDelete();
            $table->primary(['duty_id', 'event_group_id']);
        });
        Schema::create('rota_event_duties', function (Blueprint $table) {
            $table->foreignUuid('event_id')->constrained('events_events')->cascadeOnDelete();
            $table->foreignUuid('duty_id')->constrained('rota_duties')->cascadeOnDelete();
            $table->string('mode', 8);   // add = ad hoc zusätzlich, exclude = Standard abgewählt
            $table->primary(['event_id', 'duty_id']);
        });
        Schema::table('events_events', fn (Blueprint $t) => $t->boolean('rota_enabled')->nullable()->after('is_published'));

        // Bisheriges Verhalten bleibt: jeder Dienst gilt in allen Termingruppen mit Dienstplan
        $groups = DB::table('events_groups')->where('has_rota', true)->pluck('id');
        foreach (DB::table('rota_duties')->pluck('id') as $duty) {
            foreach ($groups as $g) {
                DB::table('rota_duty_event_groups')->insert(['duty_id' => $duty, 'event_group_id' => $g]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('events_events', fn (Blueprint $t) => $t->dropColumn('rota_enabled'));
        foreach (['rota_event_duties', 'rota_duty_event_groups', 'rota_duty_people', 'rota_duty_groups'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('rota_duties', fn (Blueprint $t) => $t->dropColumn('description'));
        Schema::table('rota_slots', fn (Blueprint $t) => $t->renameColumn('duty_id', 'team_id'));
        Schema::rename('rota_duties', 'rota_teams');
        Schema::dropIfExists('people_group_members');
        Schema::dropIfExists('people_groups');
    }
};
