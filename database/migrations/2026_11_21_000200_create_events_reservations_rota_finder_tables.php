<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module aus dem Prototyp (legacy/src/Schema.php): Termine, Reservationen, Dienstplan, Terminfinder.
 * Tabellenpräfix = Modulname, UUIDs, Klassen in config/tables.php.
 */
return new class extends Migration
{
    public function up(): void
    {
        // --- Termine
        Schema::create('events_groups', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 120);
            $table->char('color', 7)->default('#777777');
            $table->boolean('is_public')->default(true);
            $table->boolean('has_rota')->default(false);   // Termine dieser Gruppe erscheinen im Dienstplan
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });
        Schema::create('events_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('group_id')->nullable()->constrained('events_groups')->nullOnDelete();
            $table->string('title');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at')->nullable();
            $table->boolean('all_day')->default(false);
            $table->string('location')->nullable();
            $table->text('description')->nullable();
            $table->string('url')->nullable();
            $table->boolean('is_published')->default(false);   // auf der Webseite / für Gäste sichtbar
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('starts_at');
        });

        // --- Reservationen
        Schema::create('reservations_groups', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 120);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });
        Schema::create('reservations_resources', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('group_id')->nullable()->constrained('reservations_groups')->nullOnDelete();
            $table->string('name', 190);
            $table->char('color', 7)->default('#3281be');
            $table->text('description')->nullable();
            $table->integer('capacity')->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('reservations_reservations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('resource_id')->constrained('reservations_resources')->cascadeOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('purpose')->nullable();
            $table->string('contact_name', 190)->nullable();
            $table->string('contact_email', 190)->nullable();
            $table->string('contact_phone', 60)->nullable();
            $table->string('status', 16)->default('pending');   // pending / confirmed / rejected
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['resource_id', 'starts_at']);
        });

        // --- Dienstplan
        Schema::create('rota_teams', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 120);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });
        Schema::create('rota_slots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('event_id')->constrained('events_events')->cascadeOnDelete();
            $table->foreignUuid('team_id')->constrained('rota_teams')->cascadeOnDelete();
            $table->foreignUuid('person_id')->nullable()->constrained('people_persons')->nullOnDelete();
            $table->string('assignee_name', 190)->nullable();   // freier Name, wenn keine Person passt
            $table->timestamps();
            $table->index(['event_id', 'team_id']);
        });

        // --- Terminfinder
        Schema::create('finder_polls', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('location')->nullable();
            $table->date('deadline')->nullable();
            $table->string('status', 16)->default('open');   // open / closed
            $table->uuid('chosen_option_id')->nullable();
            $table->foreignUuid('event_id')->nullable()->constrained('events_events')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('finder_options', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('poll_id')->constrained('finder_polls')->cascadeOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at')->nullable();
            $table->integer('sort_order')->default(0);
        });
        Schema::create('finder_votes', function (Blueprint $table) {
            $table->foreignUuid('option_id')->constrained('finder_options')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('answer', 8);   // yes / maybe / no
            $table->timestamps();
            $table->primary(['option_id', 'user_id']);
        });
        Schema::create('finder_absences', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('person_name', 190);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('reason')->nullable();
            $table->timestamps();
            $table->index(['starts_on', 'ends_on']);
        });
    }

    public function down(): void
    {
        foreach (['finder_absences', 'finder_votes', 'finder_options', 'finder_polls', 'rota_slots', 'rota_teams',
            'reservations_reservations', 'reservations_resources', 'reservations_groups', 'events_events', 'events_groups'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
