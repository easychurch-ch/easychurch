<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\People\Models\Person;
use App\Support\AccessLevel;
use App\Support\Impersonation;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Identität annehmen (Support): gleiche Rechte wie der Benutzer, Protokoll vermerkt den Administrator. */
class ImpersonationTest extends TestCase
{
    use DatabaseTransactions;

    private function account(string $tier, string $level, string $name): User
    {
        $u = User::create(['username' => 'im-'.Str::random(7), 'name' => $name, 'tier' => $tier]);
        $u->forceFill(['level' => $level, 'email_verified_at' => now(), 'nda_accepted_at' => now()])->save();

        return $u;
    }

    public function test_admin_nimmt_identitaet_an_hat_dessen_rechte_und_kehrt_zurueck(): void
    {
        $admin = $this->account('admin', 'employee', 'Adi Admin');
        $user = $this->account('staff', 'staff', 'Sam Staff');

        $this->actingAs($admin)->get("/admin/users/{$user->id}")->assertOk()->assertSee('Identität annehmen');
        $this->post("/admin/users/{$user->id}/impersonate")->assertRedirect(route('home'));
        $this->assertSame($user->id, auth()->id());
        $this->assertSame($admin->id, session(Impersonation::KEY));

        // genau die Rechte des Benutzers: keine Administration, Hinweisband sichtbar
        $this->get('/admin/users')->assertForbidden();
        $this->get('/search/people')->assertOk()->assertSee('Identität angenommen')->assertSee('Zurück zu meinem Konto');

        // Änderung im Namen: Protokoll mit Administrator
        Person::create(['first_name' => 'Sam', 'last_name' => 'Staff', 'status' => 'member', 'user_id' => $user->id]);
        $this->put('/account', ['name' => 'Sam Geändert', 'email' => null])->assertRedirect();
        $row = DB::table('core_audit_log')->where(['entity' => 'user', 'entity_id' => (string) $user->id, 'action' => 'profile_updated'])->first();
        $this->assertSame($user->id, (int) $row->user_id);
        $this->assertSame($admin->id, (int) $row->impersonator_id);

        $this->post('/impersonate/stop')->assertRedirect(route('admin.users'));
        $this->assertSame($admin->id, auth()->id());
        $this->assertFalse(session()->has(Impersonation::KEY));
        $this->assertNotNull(DB::table('core_audit_log')->where(['action' => 'impersonation_started', 'entity_id' => (string) $user->id])->first());
        $this->assertNotNull(DB::table('core_audit_log')->where(['action' => 'impersonation_stopped', 'entity_id' => (string) $user->id])->first());
    }

    public function test_nur_administratoren_und_nicht_fuer_admins_oder_gesperrte(): void
    {
        $admin = $this->account('admin', 'employee', 'Adi');
        $other = $this->account('admin', 'employee', 'Otto Admin');
        $staff = $this->account('staff', 'employee', 'Erika');
        $locked = $this->account('staff', 'staff', 'Gesperrt');
        $locked->forceFill(['locked_at' => now()])->save();

        $this->actingAs($staff)->post("/admin/users/{$locked->id}/impersonate")->assertForbidden();
        $this->actingAs($admin)->post("/admin/users/{$other->id}/impersonate")->assertForbidden();
        $this->actingAs($admin)->post("/admin/users/{$locked->id}/impersonate")->assertForbidden();
        $this->actingAs($admin)->post("/admin/users/{$admin->id}/impersonate")->assertForbidden();
        $this->actingAs($admin)->get("/admin/users/{$other->id}")->assertDontSee('Identität annehmen');
        $this->post('/impersonate/stop')->assertNotFound();
    }

    public function test_angestellte_und_administrator_sehen_die_anfragen_ans_sekretariat(): void
    {
        $this->actingAs($this->account('admin', 'employee', 'Adi'))->get('/people/contact-requests')->assertOk();
        $this->actingAs($this->account('staff', 'employee', 'Erika'))->get('/people/contact-requests')->assertOk();
        $this->actingAs($this->account('staff', 'leadership', 'Gina'))->get('/people/contact-requests')->assertForbidden();
    }

    public function test_administratorrolle_setzen_ohne_person_bleibt_beim_neuberechnen(): void
    {
        $admin = $this->account('admin', 'employee', 'Adi');
        $user = $this->account('community', 'visitor', 'Ohne Person');
        $staff = $this->account('staff', 'employee', 'Erika');

        $this->actingAs($staff)->put("/admin/users/{$user->id}/admin", ['admin' => 1])->assertForbidden();
        $this->actingAs($admin)->get("/admin/users/{$user->id}")->assertOk()->assertSee('Zum Administrator machen');
        $this->put("/admin/users/{$user->id}/admin", ['admin' => 1])->assertRedirect();
        $this->assertSame('admin', $user->fresh()->tier);

        // SSO-Login ohne Admin-Gruppe nimmt die Rolle nicht weg
        AccessLevel::apply($user->fresh(), false);
        $this->assertSame('admin', $user->fresh()->tier);

        $this->put("/admin/users/{$user->id}/admin", ['admin' => 0])->assertRedirect();
        $this->assertSame('community', $user->fresh()->tier);
        $this->assertFalse($user->fresh()->admin_manual);
        $this->put("/admin/users/{$admin->id}/admin", ['admin' => 0])->assertForbidden();

        $unused = $this->account('community', 'visitor', 'Nie benutzt');
        $unused->forceFill(['auto_created' => true, 'password' => null])->save();
        $this->put("/admin/users/{$unused->id}/admin", ['admin' => 1])->assertForbidden();
    }
}
