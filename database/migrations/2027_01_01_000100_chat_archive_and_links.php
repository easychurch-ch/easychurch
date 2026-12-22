<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Austausch: Archivieren gilt pro Person (bisher «Erledigt» für alle), neu dazugeholte Personen sehen einen privaten Chat erst ab
 * ihrer Aufnahme, und Beiträge merken sich Verweise (#Gruppe, #Raum …) als JSON: [{"k": Art, "id": …, "n": Name im Text}].
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_private_members', function (Blueprint $table) {
            $table->timestamp('archived_at')->nullable();
            $table->uuid('visible_from')->nullable();   // erste sichtbare Nachricht (uuid7, zeitlich sortiert); leer = alles
        });
        Schema::table('chat_private_messages', function (Blueprint $table) {
            $table->string('event', 10)->nullable();    // added | renamed: Hinweis im Verlauf, keine Nachricht
            $table->json('refs')->nullable();
        });
        Schema::table('chat_messages', fn (Blueprint $table) => $table->json('refs')->nullable());

        foreach (DB::table('chat_private_threads')->where('status', 'done')->get(['id', 'done_at', 'updated_at']) as $t) {
            DB::table('chat_private_members')->where('thread_id', $t->id)->update(['archived_at' => $t->done_at ?? $t->updated_at]);
        }
    }

    public function down(): void
    {
        // vorwärts-only
    }
};
