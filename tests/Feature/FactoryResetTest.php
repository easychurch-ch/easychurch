<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\FactoryReset;
use Tests\TestCase;

/** Werkreset: nur Admin, nur mit Bestätigungswort. Die eigentliche Löschung wird hier nicht ausgeführt (würde die Testdatenbank leeren). */
class FactoryResetTest extends TestCase
{
    private function user(string $tier): User
    {
        $u = new User(['username' => "test-{$tier}", 'name' => 'Test', 'tier' => $tier]);
        $u->id = 999999;
        $u->forceFill(['email_verified_at' => now(), 'level' => $tier === 'admin' ? 'leadership' : 'staff']);

        return $u;
    }

    public function test_gaeste_und_nicht_admins_kommen_nicht_hin(): void
    {
        $this->get('/admin/reset')->assertRedirect('/login');
        $this->actingAs($this->user('staff'))->get('/admin/reset')->assertForbidden();
        $this->actingAs($this->user('staff'))->post('/admin/reset', ['confirm' => FactoryReset::CONFIRM_WORD])->assertForbidden();
    }

    public function test_admin_sieht_die_seite(): void
    {
        $this->actingAs($this->user('admin'))->get('/admin/reset')->assertOk()->assertSee('Werkreset')->assertSee('easychurch:factory-reset --drop');
    }

    public function test_ohne_oder_mit_falschem_wort_passiert_nichts(): void
    {
        $before = \DB::table('people_persons')->count();
        $this->actingAs($this->user('admin'))->post('/admin/reset', [])->assertSessionHasErrors('confirm');
        $this->actingAs($this->user('admin'))->post('/admin/reset', ['confirm' => 'ja'])->assertSessionHasErrors('confirm');
        $this->assertSame($before, \DB::table('people_persons')->count());
    }

    public function test_migrations_tabelle_wird_nie_geleert(): void
    {
        $this->assertNotContains('migrations', FactoryReset::clearableTables(false));
        $this->assertContains('users', FactoryReset::clearableTables(true));
        $this->assertNotContains('core_settings', FactoryReset::clearableTables(true));
        $this->assertContains('core_settings', FactoryReset::clearableTables(false));
    }
}
