<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Chat-Kanäle bekommen einen Typ: «chat» (Unterhaltung), «ideas» (Ideen mit Daumen hoch/runter, Kommentaren und Status durch den
 * Administrator) und «tickets» (Support mit Kategorien, Moderatoren, Board und Liste). Dazu Erwähnungen (@Person).
 * Ausgangskanäle: Feedback, Ideen, Support (Kategorie «easychurch»).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_channels', function (Blueprint $table) {
            $table->string('type', 10)->default('chat')->after('slug');   // chat | ideas | tickets
        });

        Schema::create('chat_categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('channel_id')->constrained('chat_channels')->cascadeOnDelete();
            $table->string('name', 80);
            $table->boolean('is_default')->default(false);
            $table->foreignUuid('moderator_group_id')->nullable()->constrained('people_groups')->nullOnDelete();   // Gruppe/Team, das Tickets der Kategorie bearbeitet
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::table('chat_messages', function (Blueprint $table) {
            $table->foreignUuid('parent_id')->nullable()->after('channel_id')->constrained('chat_messages')->cascadeOnDelete();   // Kommentar zu einer Idee oder einem Ticket
            $table->string('title', 150)->nullable()->after('user_id');
            $table->string('status', 20)->nullable()->after('body');   // Ideen: acknowledged | planned | done | rejected; Tickets: open | in_progress | waiting | done
            $table->string('status_note', 255)->nullable()->after('status');   // erscheint beim Status als Tooltip
            $table->foreignId('status_by')->nullable()->after('status_note')->constrained('users')->nullOnDelete();
            $table->timestamp('status_at')->nullable()->after('status_by');
            $table->foreignUuid('category_id')->nullable()->after('status_at')->constrained('chat_categories')->nullOnDelete();
            $table->index(['channel_id', 'parent_id', 'created_at']);
        });

        Schema::create('chat_votes', function (Blueprint $table) {
            $table->foreignUuid('message_id')->constrained('chat_messages')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->tinyInteger('value');   // 1 = Daumen hoch, -1 = Daumen runter
            $table->timestamps();
            $table->primary(['message_id', 'user_id']);
        });

        Schema::create('chat_mentions', function (Blueprint $table) {
            $table->foreignUuid('message_id')->constrained('chat_messages')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->primary(['message_id', 'user_id']);
        });

        $now = now();
        DB::table('chat_channels')->where('slug', 'feedback-und-ideen')->update(['name' => 'Feedback', 'slug' => 'feedback', 'type' => 'chat', 'sort_order' => 1, 'description' => 'Was gefällt dir, was nicht? Rückmeldungen zu easychurch.']);
        DB::table('chat_channels')->insert([
            'id' => (string) Str::uuid7(), 'name' => 'Ideen', 'slug' => 'ideen', 'type' => 'ideas', 'sort_order' => 2,
            'description' => 'Was soll easychurch können? Stimme mit Daumen hoch oder runter und kommentiere.', 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('chat_channels')->where('slug', 'support')->update(['type' => 'tickets', 'sort_order' => 3, 'description' => 'Etwas klappt nicht oder du brauchst Hilfe? Eröffne ein Ticket.']);
        foreach (DB::table('chat_channels')->where('type', 'tickets')->pluck('id') as $channelId) {
            DB::table('chat_categories')->insert(['id' => (string) Str::uuid7(), 'channel_id' => $channelId, 'name' => 'easychurch', 'is_default' => true, 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        // vorwärts-only
    }
};
