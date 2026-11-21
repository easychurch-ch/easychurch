<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

/** Administration → Migration: nur für Admins, Leeren nur mit Bestätigungswort. Schreibt keine Daten. */
class MigrationPageTest extends TestCase
{
    private function user(string $tier): User
    {
        $u = new User(['username' => "test-{$tier}", 'name' => 'Test', 'tier' => $tier]);
        $u->id = 999999;
        $u->forceFill(['email_verified_at' => now(), 'level' => $tier === 'admin' ? 'leadership' : 'staff']);

        return $u;
    }

    public function test_gaeste_werden_zur_anmeldung_geleitet(): void
    {
        $this->get('/admin/migration')->assertRedirect('/login');
        $this->post('/admin/migration', ['mode' => 'run'])->assertRedirect('/login');
    }

    public function test_ohne_admin_stufe_kein_zugang(): void
    {
        $this->actingAs($this->user('staff'))->get('/admin/migration')->assertForbidden();
        $this->actingAs($this->user('staff'))->post('/admin/migration', ['mode' => 'run'])->assertForbidden();
    }

    public function test_leeren_nur_mit_bestaetigungswort(): void
    {
        $this->actingAs($this->user('admin'))
            ->from('/admin/migration')
            ->post('/admin/migration', ['mode' => 'run', 'reset' => '1', 'confirm' => 'ja'])
            ->assertRedirect('/admin/migration')
            ->assertSessionHasErrors('confirm');
    }

    public function test_unbekannter_modus_wird_abgelehnt(): void
    {
        $this->actingAs($this->user('admin'))->post('/admin/migration', ['mode' => 'alles'])->assertSessionHasErrors('mode');
    }
}
