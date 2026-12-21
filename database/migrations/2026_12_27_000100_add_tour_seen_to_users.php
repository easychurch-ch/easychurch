<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rundgang durch das Portal beim ersten Login (App\Support\Tour): null = noch nicht gesehen, «visitor» = als Besucher gesehen, «full» = ganz gesehen.
 * Wer schon einmal angemeldet war, bekommt ihn nicht mehr von selbst (jederzeit über die Hilfe).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('tour_seen', 16)->nullable();
        });
        $known = fn () => DB::table('users')->whereNotNull('last_login_at');
        $known()->update(['tour_seen' => 'full']);
        $known()->where('tier', '!=', 'admin')->where('level', 'visitor')->update(['tour_seen' => 'visitor']);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('tour_seen');
        });
    }
};
