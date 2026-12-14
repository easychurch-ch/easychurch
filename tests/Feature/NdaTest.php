<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\People\Models\Person;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Personensuche erst nach Bestätigung des Hinweises zum Schutz von Personendaten. */
class NdaTest extends TestCase
{
    use DatabaseTransactions;

    private function account(string $tier, string $level): User
    {
        $u = User::create(['username' => 'nda-'.Str::random(7), 'name' => 'U', 'tier' => $tier]);
        $u->forceFill(['level' => $level, 'email_verified_at' => now()])->save();

        return $u;
    }

    public function test_mitglied_muss_bestaetigen_bevor_gesucht_werden_kann(): void
    {
        $p = Person::create(['first_name' => 'Nadja', 'last_name' => 'Ndatest', 'status' => 'member']);
        $user = $this->account('community', 'member');

        $this->actingAs($user)->get('/search/people?q=Ndatest')->assertOk()->assertSee('Hinweis zum Datenschutz lesen')->assertDontSee('Nadja Ndatest');
        $this->post('/search/people/nda')->assertRedirect(route('persons.search'));
        $this->assertNotNull($user->fresh()->nda_accepted_at);
        $this->assertTrue(DB::table('core_audit_log')->where(['entity_id' => (string) $user->id, 'action' => 'nda_accepted'])->exists());

        $this->get('/search/people?q=Ndatest')->assertSee('Nadja Ndatest')->assertSee('Daten streng vertraulich behandeln')->assertDontSee('Hinweis zum Datenschutz lesen');
        $this->get('/account')->assertOk()->assertSee('Datenschutzhinweis');

        // Anfragen ohne Bestätigung sind gesperrt
        $this->actingAs($this->account('staff', 'staff'))->post("/search/people/{$p->id}/request")->assertForbidden();
    }

    public function test_registrierte_sehen_nur_namen_ohne_bestaetigung(): void
    {
        Person::create(['first_name' => 'Nadja', 'last_name' => 'Ndatest', 'status' => 'member']);
        $this->actingAs($this->account('community', 'visitor'))->get('/search/people?q=Ndatest')->assertSee('Nadja Ndatest')->assertDontSee('Personendaten');
    }

    public function test_nicht_im_namen_eines_anderen_bestaetigen(): void
    {
        $admin = $this->account('admin', 'employee');
        $user = $this->account('community', 'member');
        $this->actingAs($admin)->post("/admin/users/{$user->id}/impersonate")->assertRedirect();
        $this->post('/search/people/nda')->assertForbidden();
        $this->assertNull($user->fresh()->nda_accepted_at);
    }
}
