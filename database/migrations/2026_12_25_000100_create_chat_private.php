<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Private Unterhaltungen im Austausch (z. B. Rückfragen zu einer Reservation): nur die Beteiligten sehen sie, auch Besucher.
 * Ungelesene Nachrichten zeigt die Glocke oben rechts; per E-Mail benachrichtigt ein Sammelmail nach der Einstellung der Person
 * (users.notify_minutes: 5, 15, 30, 60 oder 180 Minuten).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_private_threads', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('subject', 190);
            $table->foreignUuid('reservation_id')->nullable()->constrained('reservations_reservations')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 10)->default('open');   // open | done
            $table->timestamp('done_at')->nullable();
            $table->timestamps();
            $table->index('updated_at');
        });
        Schema::create('chat_private_members', function (Blueprint $table) {
            $table->foreignUuid('thread_id')->constrained('chat_private_threads')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('last_read_at')->nullable();
            $table->primary(['thread_id', 'user_id']);
            $table->index('user_id');
        });
        Schema::create('chat_private_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('thread_id')->constrained('chat_private_threads')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamps();
            $table->index(['thread_id', 'created_at']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedSmallInteger('notify_minutes')->default(60);   // Sammelmail für neue Nachrichten: spätestens nach so vielen Minuten
            $table->timestamp('notified_at')->nullable();                  // letztes Sammelmail
        });
    }

    public function down(): void
    {
        // vorwärts-only
    }
};
