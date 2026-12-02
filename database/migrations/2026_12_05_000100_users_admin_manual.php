<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Administratorrolle, die in der Anwendung vergeben wurde: Sie bleibt auch ohne Plattform-Admin-Gruppe beim nächsten SSO-Login bestehen. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('admin_manual')->default(false)->after('tier');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('admin_manual'));
    }
};
