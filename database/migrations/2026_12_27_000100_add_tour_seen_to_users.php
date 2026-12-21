<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rundgang durch das Portal beim ersten Login (App\Support\Tour): null = noch nicht gesehen, «visitor» = als Besucher gesehen, «full» = ganz gesehen.
 * Bewusst ohne Vorbelegung: Nach dem Update bekommt ihn jedes Konto einmal, auch wer schon angemeldet war.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('tour_seen', 16)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('tour_seen');
        });
    }
};
