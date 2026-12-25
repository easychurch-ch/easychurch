<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Aufgaben der Plugins heissen «plugin.<id>.<schlüssel>» und brauchen mehr Platz. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('core_scheduled_tasks', fn (Blueprint $table) => $table->string('key', 120)->change());
    }

    public function down(): void
    {
        // vorwärts-only
    }
};
