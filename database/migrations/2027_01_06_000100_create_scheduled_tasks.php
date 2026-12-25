<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Geplante Aufgaben (App\Support\ScheduledTasks): letzter Lauf je Aufgabe und wann der Anstoss zuletzt kam. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('core_scheduled_tasks', function (Blueprint $table) {
            $table->string('key', 40)->primary();
            $table->dateTime('next_at');
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->dateTime('last_ok_at')->nullable();
            $table->dateTime('locked_until')->nullable();   // so lange gilt ein Lauf als «läuft»; danach wurde er abgebrochen
            $table->string('status', 10)->nullable();   // running, ok, failed
            $table->string('source', 10)->nullable();   // url, cli, manual
            $table->string('message', 500)->nullable();
        });
        Schema::create('core_schedule_triggers', function (Blueprint $table) {
            $table->string('source', 10)->primary();   // url, cli
            $table->dateTime('last_at');
            $table->dateTime('previous_at')->nullable();
        });
        // Wie die übrigen Seiten der Systemadministration ab Gemeindeleitung sichtbar
        if (DB::table('core_level_grants')->exists() && ! DB::table('core_level_grants')->where('key', 'menu.admin.schedule')->exists()) {
            DB::table('core_level_grants')->insert(['level' => 'leadership', 'key' => 'menu.admin.schedule']);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('core_scheduled_tasks');
        Schema::dropIfExists('core_schedule_triggers');
    }
};
