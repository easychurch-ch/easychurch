<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\People\Models\Person;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Eigene Daten in Mein Profil: Anzeige, Änderung als Antrag, Bestätigung durch Angestellte. */
class PersonChangeTest extends TestCase
{
    use DatabaseTransactions;

    private function user(string $level): User
    {
        $u = new User;
        $u->forceFill(['username' => 'pc-'.Str::random(8), 'name' => 'Pc', 'tier' => in_array($level, ['member', 'visitor'], true) ? 'community' : 'staff', 'level' => $level, 'email_verified_at' => now()])->save();

        return $u;
    }

    /** @return array{0: User, 1: Person} */
    private function member(string $level = 'member'): array
    {
        $u = $this->user($level);
        $p = Person::create(['first_name' => 'Mona', 'last_name' => 'Mein'.Str::random(4), 'status' => 'member', 'user_id' => $u->id]);
        DB::table('people_contacts')->insert(['id' => (string) Str::uuid7(), 'person_id' => $p->id, 'type' => 'email', 'value' => 'alt@example.org', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('people_addresses')->insert(['id' => (string) Str::uuid7(), 'person_id' => $p->id, 'street' => 'Altweg 1', 'postal_code' => '9000', 'city' => 'St.Gallen', 'country' => 'CH', 'valid_from' => '2020-01-01', 'created_at' => now(), 'updated_at' => now()]);

        return [$u, $p];
    }

    protected function setUp(): void
    {
        parent::setUp();
        Permissions::flush();
    }

    public function test_profil_zeigt_die_eigenen_daten_und_aenderung_wartet_auf_bestaetigung(): void
    {
        [$u, $p] = $this->member();
        $this->actingAs($u)->get('/account')->assertOk()->assertSee('alt@example.org')->assertSee('Altweg 1')->assertDontSee('Mein Personeneintrag');

        $this->put('/account/person', ['email' => 'neu@example.org', 'city' => 'Gossau'])->assertRedirect();
        $this->assertSame('alt@example.org', DB::table('people_contacts')->where('person_id', $p->id)->value('value'));   // noch nichts übernommen
        $this->assertSame('St.Gallen', DB::table('people_addresses')->where('person_id', $p->id)->value('city'));
        $this->get('/account')->assertSee('wartet auf die Bestätigung')->assertSee('neu@example.org');

        $clerk = $this->user('employee');
        $this->actingAs($clerk)->get('/people/changes')->assertOk()->assertSee('neu@example.org')->assertSee('Gossau');
        $id = DB::table('people_change_requests')->where(['person_id' => $p->id, 'status' => 'pending'])->value('id');
        $this->post('/people/changes/'.$id.'/approve')->assertRedirect();
        $this->assertSame('neu@example.org', DB::table('people_contacts')->where('person_id', $p->id)->value('value'));
        $this->assertSame('Gossau', DB::table('people_addresses')->where('person_id', $p->id)->value('city'));
        $this->assertSame('approved', DB::table('people_change_requests')->where('id', $id)->value('status'));
    }

    public function test_ablehnen_aendert_nichts_und_mitglieder_duerfen_nicht_bestaetigen(): void
    {
        [$u, $p] = $this->member();
        $this->actingAs($u)->put('/account/person', ['mobile' => '+41 79 111 22 33'])->assertRedirect();
        $id = DB::table('people_change_requests')->where('person_id', $p->id)->value('id');
        $this->get('/people/changes')->assertForbidden();
        $this->post('/people/changes/'.$id.'/approve')->assertForbidden();

        $this->actingAs($this->user('employee'))->post('/people/changes/'.$id.'/reject')->assertRedirect();
        $this->assertSame(0, DB::table('people_contacts')->where(['person_id' => $p->id, 'type' => 'mobile'])->count());
        $this->assertSame('rejected', DB::table('people_change_requests')->where('id', $id)->value('status'));
    }

    public function test_angestellte_uebernehmen_eigene_aenderung_sofort(): void
    {
        [$u, $p] = $this->member('employee');
        $this->actingAs($u)->put('/account/person', ['phone' => '071 222 33 44'])->assertRedirect();
        $this->assertSame('071 222 33 44', DB::table('people_contacts')->where(['person_id' => $p->id, 'type' => 'phone'])->value('value'));
    }

    public function test_ungueltige_eingaben_und_konto_ohne_person(): void
    {
        [$u] = $this->member();
        $this->actingAs($u)->put('/account/person', ['mobile' => 'abc'])->assertSessionHasErrors('mobile');
        $this->actingAs($this->user('member'))->put('/account/person', ['city' => 'X'])->assertNotFound();
    }
}
