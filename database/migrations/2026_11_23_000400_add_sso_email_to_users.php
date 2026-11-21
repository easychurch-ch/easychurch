<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * sso_email = E-Mail-Adresse, wie sie der SSO-Anbieter zuletzt gemeldet hat. Die E-Mail des Kontos (email) wird bei der Anmeldung
 * nicht mehr überschrieben; weicht sie von sso_email ab, ist das eine Abweichung, die die Verwaltung auflöst.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('sso_email')->nullable()->after('email');
        });
        DB::table('users')->whereNotNull('oidc_sub')->whereNotNull('email')->update(['sso_email' => DB::raw('email')]);
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('sso_email'));
    }
};
