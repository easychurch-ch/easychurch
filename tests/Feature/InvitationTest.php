<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\People\Models\Person;
use App\Support\Settings;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Personensuche: Symbol «Zum Benutzer» bzw. Einladung per E-Mail. */
class InvitationTest extends TestCase
{
    use DatabaseTransactions;

    private function account(string $tier, string $level): User
    {
        $u = User::create(['username' => 'in-'.Str::random(7), 'name' => 'U', 'tier' => $tier]);
        $u->forceFill(['level' => $level, 'email_verified_at' => now(), 'nda_accepted_at' => now()])->save();

        return $u;
    }

    private function person(string $first, ?string $email, ?int $userId = null): Person
    {
        $p = Person::create(['first_name' => $first, 'last_name' => 'Einladungstest', 'status' => 'member', 'user_id' => $userId]);
        if ($email) {
            DB::table('people_contacts')->insert(['id' => (string) Str::uuid7(), 'person_id' => $p->id, 'type' => 'email', 'value' => $email, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $p;
    }

    private function sso(string $provider): void
    {
        Settings::set('auth', 'oidc_client_secret', Crypt::encryptString('geheim'), sensitive: true);
        foreach (['sso_provider' => $provider, 'oidc_issuer' => 'https://sso.example.test', 'oidc_client_id' => 'x'] as $k => $v) {
            Settings::set('auth', $k, $v);
        }
    }

    public function test_symbole_und_einladung_ohne_sso_legt_konto_mit_passwortlink_an(): void
    {
        Mail::fake();
        $this->sso('none');
        $admin = $this->account('admin', 'employee');
        $mit = $this->account('community', 'member');
        $mit->forceFill(['password' => 'Geheim-12345'])->save();
        $this->person('Mitlogin', null, $mit->id);
        $neu = $this->person('Neuling', 'neuling-'.Str::random(6).'@example.test');

        $this->actingAs($admin)->get('/search/people?q=Einladungstest')->assertOk()
            ->assertSee("/admin/users/{$mit->id}")->assertSee('Zum Benutzer')->assertSee("/search/people/{$neu->id}/invite");
        $this->post("/search/people/{$neu->id}/invite")->assertRedirect()->assertSessionHas('status');

        $user = User::findOrFail($neu->fresh()->user_id);
        $this->assertTrue($user->isUnused());
        $this->assertTrue(DB::table('core_registrations')->where(['user_id' => $user->id, 'status' => 'linked'])->exists());
        // noch nie benutzt: weiterhin kein Login, erneut einladen möglich
        $this->get('/search/people?q=Neuling+Einladungstest')->assertDontSee("/admin/users/{$user->id}\"", false)->assertSee("/search/people/{$neu->id}/invite");

        $this->actingAs($this->account('staff', 'staff'))->post("/search/people/{$neu->id}/invite")->assertForbidden();
        $this->get('/search/people?q=Einladungstest')->assertDontSee('/invite')->assertDontSee('/admin/users/');
    }

    public function test_einladung_mit_sso_legt_kein_konto_an(): void
    {
        Mail::fake();
        $this->sso('oidc');
        $neu = $this->person('Ssoneu', 'ssoneu-'.Str::random(6).'@example.test');

        $this->actingAs($this->account('admin', 'employee'))->post("/search/people/{$neu->id}/invite")->assertSessionHas('status');
        $this->assertNull($neu->fresh()->user_id);
        $this->assertTrue(DB::table('core_audit_log')->where(['entity_id' => $neu->id, 'action' => 'invited'])->exists());
    }
}
