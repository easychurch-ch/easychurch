<?php

namespace Tests;

use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Crypt;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Settings::flush();   // Zwischenspeicher gilt pro Prozess: keine Einstellungen aus dem vorherigen Test übernehmen
        // Test-Benutzer: E-Mail bestätigt und Freischaltstufe passend zur Stufe (ausser ein Test setzt sie selbst).
        // Besucher und unbestätigte Konten werden in den Tests dazu ausdrücklich angelegt.
        User::creating(function (User $u) {
            if ($u->oidc_sub && $u->level === null) {
                return;   // von SSO angelegte Konten: so, wie die App sie anlegt
            }
            if (! array_key_exists('email_verified_at', $u->getAttributes())) {
                $u->email_verified_at = now();
            }
            $u->nda_accepted_at ??= now();   // Datenschutzhinweis bestätigt (NdaTest setzt es ausdrücklich zurück)
            if (! $u->isDirty('level')) {
                $u->level = ['staff' => 'staff', 'admin' => 'leadership'][$u->tier] ?? 'member';
            }
        });
    }

    /** SSO als eingerichtet annehmen (die Anmeldeseite leitet sonst zur System-Anmeldung um). Tests dürfen nicht vom Stand der lokalen Datenbank abhängen. */
    protected function enableSso(): void
    {
        foreach (['sso_provider' => 'oidc', 'oidc_issuer' => 'https://sso.example.test', 'oidc_client_id' => 'test-client'] as $k => $v) {
            Settings::set('auth', $k, $v);
        }
        Settings::set('auth', 'oidc_client_secret', Crypt::encryptString('geheim'), sensitive: true);
        Settings::flush();
    }
}
