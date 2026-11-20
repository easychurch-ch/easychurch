<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Termingruppe: Standard für „Auf der Webseite publizieren“. Beim Erfassen eines Termins ist der Haken
 * entsprechend vorbelegt, am einzelnen Termin lässt sich das übersteuern (events_events.is_published).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events_groups', function (Blueprint $table) {
            $table->boolean('publish_default')->default(false)->after('is_public');
        });
    }

    public function down(): void
    {
        Schema::table('events_groups', fn (Blueprint $t) => $t->dropColumn('publish_default'));
    }
};
