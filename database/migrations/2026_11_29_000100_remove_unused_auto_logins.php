<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Frühere Versionen haben für Personen, auf die eine Rollenregel zutrifft, vorab ein Konto angelegt. Das ist nicht gewollt: Ein Konto soll erst
 * bei der ersten Anmeldung entstehen. Hier werden die noch nie benutzten, vorab angelegten Konten entfernt (ohne Passwort, ohne SSO-Anmeldung,
 * ohne letzte Anmeldung); die Personen bleiben, nur die Verknüpfung wird gelöst.
 */
return new class extends Migration
{
    public function up(): void
    {
        $ids = DB::table('users')->where('auto_created', true)->where('is_local', false)->where('tier', '<>', 'admin')
            ->whereNull('password')->whereNull('oidc_sub')->whereNull('last_login_at')->pluck('id')->all();
        foreach (array_chunk($ids, 500) as $chunk) {
            DB::table('people_persons')->whereIn('user_id', $chunk)->update(['user_id' => null]);
            DB::table('sessions')->whereIn('user_id', $chunk)->delete();
            DB::table('core_user_roles')->whereIn('user_id', $chunk)->delete();
            DB::table('users')->whereIn('id', $chunk)->delete();
        }
    }

    public function down(): void
    {
        // vorwärts-only
    }
};
