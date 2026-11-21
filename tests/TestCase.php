<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Test-Benutzer: E-Mail bestätigt und Freischaltstufe passend zur Stufe (ausser ein Test setzt sie selbst).
        // Besucher und unbestätigte Konten werden in den Tests dazu ausdrücklich angelegt.
        User::creating(function (User $u) {
            if ($u->oidc_sub && $u->level === null) {
                return;   // von SSO angelegte Konten: so, wie die App sie anlegt
            }
            if (! array_key_exists('email_verified_at', $u->getAttributes())) {
                $u->email_verified_at = now();
            }
            if (! $u->isDirty('level')) {
                $u->level = ['staff' => 'staff', 'admin' => 'leadership'][$u->tier] ?? 'member';
            }
        });
    }
}
