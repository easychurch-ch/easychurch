<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\People\Models\Person;
use App\Support\GroupAccess;
use App\Support\LevelRules;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Leitung einer Gruppe/Kleingruppe: Mitglieder sehen, verwalten, Aufnahmen vorschlagen (Sekretariat bestätigt), Kontakte, Kleingruppe bearbeiten. */
class GroupLeaderTest extends TestCase
{
    use DatabaseTransactions;

    private User $leader;

    private string $leaderPerson;

    private string $group;

    private string $child;

    private string $member;

    private string $outsider;

    protected function setUp(): void
    {
        parent::setUp();
        GroupAccess::flush();
        $this->leader = $this->user('staff');
        $this->leaderPerson = $this->person('Lea', $this->leader);
        $this->group = $this->group('Hauskreis '.Str::random(4));
        $this->child = $this->group('Unterkreis '.Str::random(4), $this->group);
        DB::table('people_group_members')->insert(['group_id' => $this->group, 'person_id' => $this->leaderPerson, 'role' => 'leader', 'created_at' => now(), 'updated_at' => now()]);
        $this->member = $this->person('Mia');
        $this->outsider = $this->person('Otto');
        DB::table('people_group_members')->insert(['group_id' => $this->child, 'person_id' => $this->member, 'role' => 'member', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function user(string $tier, array $extra = []): User
    {
        $u = new User;
        $u->forceFill(['username' => 'gl-'.Str::random(8), 'name' => 'Gl', 'tier' => $tier, 'level' => 'leader', 'email_verified_at' => now()] + $extra)->save();

        return $u;
    }

    private function person(string $first, ?User $user = null): string
    {
        return Person::create(['first_name' => $first, 'last_name' => 'Test'.Str::random(5), 'status' => 'member', 'user_id' => $user?->id])->id;
    }

    private function group(string $name, ?string $parent = null): string
    {
        $id = (string) Str::uuid7();
        DB::table('people_groups')->insert(['id' => $id, 'parent_id' => $parent, 'name' => $name, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    public function test_leiter_hat_keine_allgemeinen_personenrechte_aber_seine_gruppen(): void
    {
        $this->assertFalse(Gate::forUser($this->leader)->allows('people.read'));   // Voraussetzung dieses Tests
        $this->actingAs($this->leader)->get('/people/groups/mine')->assertOk()->assertSee(DB::table('people_groups')->where('id', $this->group)->value('name'));
        $this->get('/people/groups/'.$this->group)->assertOk();
        $this->get('/people/groups/'.$this->child)->assertOk();                    // Untergruppen gehören dazu
        $this->get('/people/groups/'.$this->group('Fremde Gruppe'))->assertForbidden();
        $this->get('/people')->assertRedirect(route('persons.search'));            // keine Gesamtliste, nur die Suche
        $this->get('/people/groups')->assertRedirect(route('people.groups.mine'));
        $menu = collect(\App\Support\Navigation::for($this->leader)['main'])->pluck('key')->all();
        $this->assertContains('groups', $menu);          // ein Menüpunkt «Gruppen» (zeigt nur die eigenen)
        $this->assertNotContains('mygroups', $menu);   // statt aller Gruppen: die eigenen
    }

    public function test_personendaten_nur_von_bestaetigten_mitgliedern_eigener_gruppen(): void
    {
        $this->actingAs($this->leader)->get('/people/'.$this->member)->assertOk();
        $this->get('/people/'.$this->outsider)->assertForbidden();
    }

    public function test_aufnahme_wird_vorgeschlagen_und_vom_sekretariat_bestaetigt(): void
    {
        $this->actingAs($this->leader)->post('/people/groups/'.$this->group.'/members', ['person_id' => $this->outsider])->assertRedirect();
        $this->assertFalse(DB::table('people_group_members')->where(['group_id' => $this->group, 'person_id' => $this->outsider])->exists());
        $req = DB::table('people_member_requests')->where(['person_id' => $this->outsider, 'status' => 'pending'])->first();
        $this->assertNotNull($req);
        $this->get('/people/'.$this->outsider)->assertForbidden();                 // noch kein Zugang
        $this->post('/people/groups/requests/'.$req->id.'/approve')->assertForbidden();   // Leiter darf nicht selbst bestätigen

        $secretary = $this->user('staff', ['level' => 'employee']);
        $secretary->forceFill(['tier' => 'admin'])->save();                        // Administrator darf alles
        $this->actingAs($secretary)->get('/people/groups/requests')->assertOk()->assertSee('Aufnahmen bestätigen');
        $this->post('/people/groups/requests/'.$req->id.'/approve')->assertRedirect();
        $this->assertTrue(DB::table('people_group_members')->where(['group_id' => $this->group, 'person_id' => $this->outsider])->exists());

        GroupAccess::flush();
        $this->actingAs($this->leader)->get('/people/'.$this->outsider)->assertOk();   // jetzt sichtbar
    }

    public function test_leiter_aendert_rollen_nur_zwischen_mitglied_und_stellvertreter(): void
    {
        $this->actingAs($this->leader);
        $base = '/people/groups/'.$this->child.'/members/'.$this->member;
        $this->put($base, ['role' => 'deputy'])->assertRedirect();
        $this->assertSame('deputy', DB::table('people_group_members')->where(['group_id' => $this->child, 'person_id' => $this->member])->value('role'));
        $this->put($base, ['role' => 'leader'])->assertForbidden();                // Leiter bestimmt das Sekretariat
        $this->put($base, ['role' => 'member'])->assertRedirect();
        $this->delete($base)->assertRedirect();
        $this->assertFalse(DB::table('people_group_members')->where(['group_id' => $this->child, 'person_id' => $this->member])->exists());
        // den Leiter selbst darf er nicht austragen
        $this->delete('/people/groups/'.$this->group.'/members/'.$this->leaderPerson)->assertForbidden();
    }

    public function test_kontakte_der_mitglieder_bearbeiten_aber_nicht_fremde(): void
    {
        $this->actingAs($this->leader);
        $this->post('/people/'.$this->member.'/contacts', ['type' => 'email', 'value' => 'mia@example.org', 'sensitivity' => 'internal'])->assertRedirect();
        $this->assertSame(1, DB::table('people_contacts')->where(['person_id' => $this->member, 'value' => 'mia@example.org'])->count());
        $this->post('/people/'.$this->outsider.'/contacts', ['type' => 'email', 'value' => 'otto@example.org', 'sensitivity' => 'internal'])->assertForbidden();
    }

    public function test_kleingruppenleiter_ist_mitarbeiter_und_bearbeitet_genau_seine_kleingruppe(): void
    {
        $mine = (string) Str::uuid7();
        $other = (string) Str::uuid7();
        foreach ([$mine => 'Meine Kleingruppe', $other => 'Andere Kleingruppe'] as $id => $name) {
            DB::table('people_small_groups')->insert(['id' => $id, 'name' => $name, 'is_active' => true, 'sort_order' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }
        $u = $this->user('community', ['level' => 'visitor']);
        $p = $this->person('Klara', $u);
        DB::table('people_small_group_members')->insert(['small_group_id' => $mine, 'person_id' => $p, 'role' => 'leader', 'created_at' => now(), 'updated_at' => now()]);
        LevelRules::sync($p);
        $this->assertSame('staff', $u->refresh()->level);                          // Kleingruppen-Leiter = Mitarbeiter
        $this->assertSame('staff', $u->tier);

        GroupAccess::flush();
        $this->actingAs($u);
        $this->get('/people/groups/small/'.$mine)->assertOk();
        $this->get('/people/groups/small/'.$other)->assertForbidden();
        $this->put('/people/groups/small/'.$mine, ['name' => 'Umbenannt', 'is_active' => 1])->assertRedirect();
        $this->assertSame('Umbenannt', DB::table('people_small_groups')->where('id', $mine)->value('name'));
        $this->put('/people/groups/small/'.$other, ['name' => 'Gehackt'])->assertForbidden();
        $this->delete('/people/groups/small/'.$mine)->assertForbidden();           // Löschen nur mit «Gruppen verwalten»
    }
}
