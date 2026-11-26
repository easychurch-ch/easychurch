<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\People\Models\Person;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Mein Profil: Termin-Links ab Mitarbeiter, «Mitglied werden» für Registrierte (Anfrage ans Sekretariat). */
class ProfileSidebarTest extends TestCase
{
    use DatabaseTransactions;

    private function user(string $level): User
    {
        $u = new User;
        $u->forceFill(['username' => 'ps-'.Str::random(8), 'name' => 'Ps', 'tier' => in_array($level, ['member', 'visitor'], true) ? 'community' : 'staff', 'level' => $level, 'email_verified_at' => now()])->save();

        return $u;
    }

    private function withPerson(User $u): Person
    {
        return Person::create(['first_name' => 'Sina', 'last_name' => 'Seite'.Str::random(4), 'status' => 'prospect', 'user_id' => $u->id]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Permissions::flush();
    }

    public function test_dienste_verfuegbarkeit_abwesenheiten_erst_ab_mitarbeiter(): void
    {
        $member = $this->user('member');
        $this->withPerson($member);
        $this->actingAs($member)->get('/account')->assertOk()->assertDontSee('Meine Dienste')->assertDontSee('Meine Verfügbarkeit')->assertDontSee('Meine Abwesenheiten');

        $staff = $this->user('staff');
        $this->withPerson($staff);
        $this->actingAs($staff)->get('/account')->assertOk()->assertSee('Meine Dienste')->assertSee('Meine Verfügbarkeit')->assertSee('Meine Abwesenheiten');
    }

    public function test_mitglied_werden_nur_fuer_registrierte_und_geht_ans_sekretariat(): void
    {
        $gid = (string) Str::uuid7();
        DB::table('people_groups')->insert(['id' => $gid, 'name' => 'Mitglieder', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $first = DB::table('people_groups')->whereRaw("lower(name) = 'mitglieder'")->orderBy('created_at')->value('id');   // die Gruppe, die verwendet wird

        $member = $this->user('member');
        $this->withPerson($member);
        $this->actingAs($member)->get('/account')->assertDontSee('Mitglied werden');
        $this->post('/account/membership')->assertForbidden();

        $u = $this->user('visitor');
        $p = $this->withPerson($u);
        $this->actingAs($u)->get('/account')->assertOk()->assertSee('Mitglied werden')->assertSee('Du bist noch nicht Mitglied');
        $this->post('/account/membership')->assertRedirect();
        $this->assertTrue(DB::table('people_member_requests')->where(['kind' => 'group', 'target_id' => $first, 'person_id' => $p->id, 'status' => 'pending'])->exists());
        $this->get('/account')->assertSee('wartet auf die Bestätigung');

        // Sekretariat bestätigt → Person ist Mitglied → Regel gibt die Stufe «Mitglied»
        $req = DB::table('people_member_requests')->where('person_id', $p->id)->value('id');
        $this->actingAs($this->user('employee'))->post('/people/groups/requests/'.$req.'/approve')->assertRedirect();
        $this->assertSame('member', $u->refresh()->level);
    }
}
