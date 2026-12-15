<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\People\Models\Person;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Personenmodul: Rechte, Erfassen, Bearbeiten, sensible Felder, Kontakte, Adressen, Beziehungen, Papierkorb. Jeder Test wird zurückgerollt. */
class PeopleTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Permissions::flush();
    }

    private function user(string $tier, array $permissions = []): User
    {
        $u = User::create(['username' => 'test-'.Str::random(8), 'name' => 'Test', 'tier' => $tier]);
        if ($permissions) {
            $role = (string) Str::uuid7();
            DB::table('core_roles')->insert(['id' => $role, 'name' => 'Test '.Str::random(6), 'created_at' => now(), 'updated_at' => now()]);
            foreach ($permissions as $p) {
                DB::table('core_role_permissions')->insert(['role_id' => $role, 'permission_key' => $p]);
            }
            DB::table('core_user_roles')->insert(['user_id' => $u->id, 'role_id' => $role]);
        }
        Permissions::flush();

        return $u;
    }

    private function person(array $values = []): Person
    {
        return Person::create($values + ['first_name' => 'Test', 'last_name' => 'Person-'.Str::random(5), 'status' => 'member']);
    }

    public function test_ohne_leserecht_kein_zugang(): void
    {
        $this->actingAs($this->user('staff'))->get('/people')->assertRedirect(route('persons.search'));   // ohne Leserecht nur die Suche
        $this->actingAs($this->user('community', ['people.read']))->get('/people')->assertRedirect(route('persons.search')); // Stufe zu tief
        $this->actingAs($this->user('staff'))->get('/people/new')->assertForbidden();
        $this->actingAs($this->user('staff', ['people.read']))->get('/people')->assertOk();
    }

    public function test_lesen_ohne_schreibrecht_kann_nichts_aendern(): void
    {
        $p = $this->person();
        $this->actingAs($this->user('staff', ['people.read']));
        $this->post('/people', ['first_name' => 'A', 'last_name' => 'B', 'status' => 'member'])->assertForbidden();
        $this->delete("/people/{$p->id}")->assertForbidden();
        $this->assertNotNull(Person::find($p->id));
    }

    public function test_person_erfassen_mit_neuem_haushalt_und_protokoll(): void
    {
        $this->actingAs($this->user('staff', ['people.read', 'people.write']));
        $r = $this->post('/people', ['first_name' => 'Anna', 'last_name' => 'Muster', 'status' => 'friend', 'household' => 'new']);
        $p = Person::where(['first_name' => 'Anna', 'last_name' => 'Muster'])->latest('created_at')->firstOrFail();
        $r->assertRedirect("/people/{$p->id}");
        $this->assertSame('Familie Muster', DB::table('people_households')->where('id', $p->household_id)->value('name'));
        $this->assertTrue(DB::table('core_audit_log')->where(['entity' => 'people_person', 'entity_id' => $p->id, 'action' => 'created'])->exists());
    }

    public function test_sensible_felder_ohne_recht_unveraendert_und_verborgen(): void
    {
        $p = $this->person(['birth_date' => '1980-05-17', 'notes' => 'Geheim']);
        $this->actingAs($this->user('staff', ['people.read', 'people.write']));
        $this->put("/people/{$p->id}", ['first_name' => 'Neu', 'last_name' => $p->last_name, 'status' => 'member', 'birth_date' => '2000-01-01', 'notes' => 'überschrieben']);
        $p->refresh();
        $this->assertSame('Neu', $p->first_name);
        $this->assertSame('1980-05-17', $p->birth_date->format('Y-m-d'));
        $this->assertSame('Geheim', $p->notes);
        $this->get("/people/{$p->id}")->assertOk()->assertDontSee('Geheim')->assertDontSee('17.05.1980');
    }

    public function test_aenderung_sensibler_felder_im_protokoll_nur_maskiert(): void
    {
        $p = $this->person(['notes' => 'alt']);
        $this->actingAs($this->user('admin'));
        $this->put("/people/{$p->id}", ['first_name' => $p->first_name, 'last_name' => $p->last_name, 'status' => 'member', 'notes' => 'neu und vertraulich']);
        $diff = json_decode(DB::table('core_audit_log')->where(['entity_id' => $p->id, 'action' => 'updated'])->value('diff'), true);
        $this->assertEquals(['from' => '***', 'to' => '***'], $diff['notes']); // MySQL ordnet JSON-Schlüssel um
    }

    public function test_sensibler_kontakt_nur_mit_recht(): void
    {
        $p = $this->person();
        $this->actingAs($this->user('staff', ['people.read', 'people.write']));
        $this->post("/people/{$p->id}/contacts", ['type' => 'mobile', 'value' => '+41 79 000 00 00', 'sensitivity' => 'sensitive'])->assertForbidden();
        $this->post("/people/{$p->id}/contacts", ['type' => 'email', 'value' => 'Anna@Example.CH', 'sensitivity' => 'internal'])->assertRedirect();
        $this->assertSame('anna@example.ch', DB::table('people_contacts')->where('person_id', $p->id)->value('value'));
        $this->post("/people/{$p->id}/contacts", ['type' => 'email', 'value' => 'kein-mail', 'sensitivity' => 'internal'])->assertSessionHasErrors('value');
    }

    public function test_umzug_behaelt_alte_adresse_im_verlauf(): void
    {
        $p = $this->person();
        $this->actingAs($this->user('admin'));
        $this->post("/people/{$p->id}/addresses", ['target' => 'person', 'street' => 'Altweg 1', 'city' => 'Bern']);
        $this->post("/people/{$p->id}/addresses", ['target' => 'person', 'street' => 'Neuweg 2', 'city' => 'Thun', 'move' => '1', 'valid_from' => '2026-01-01']);
        $rows = DB::table('people_addresses')->where('person_id', $p->id)->orderBy('created_at')->get();
        $this->assertCount(2, $rows);
        $this->assertSame('2026-01-01', $rows[0]->valid_to);
        $this->assertNull($rows[1]->valid_to);
        // Ohne Umzug: Korrektur der aktuellen Adresse
        $this->post("/people/{$p->id}/addresses", ['target' => 'person', 'street' => 'Neuweg 2a', 'city' => 'Thun']);
        $this->assertSame(2, DB::table('people_addresses')->where('person_id', $p->id)->count());
        $this->assertSame('Neuweg 2a', DB::table('people_addresses')->where('person_id', $p->id)->whereNull('valid_to')->value('street'));
    }

    public function test_beziehung_kind_wird_als_elternteil_gespeichert(): void
    {
        $mutter = $this->person(['first_name' => 'Mutter']);
        $kind = $this->person(['first_name' => 'Kind']);
        $this->actingAs($this->user('admin'));
        $this->post("/people/{$mutter->id}/relationships", ['related_id' => $kind->id, 'type' => 'child']);
        $this->post("/people/{$kind->id}/relationships", ['related_id' => $mutter->id, 'type' => 'parent']); // dieselbe Beziehung – keine Doppelte
        $rows = DB::table('people_relationships')->where('related_id', $kind->id)->get();
        $this->assertCount(1, $rows);
        $this->assertSame($mutter->id, $rows[0]->person_id);
        $this->assertSame('parent', $rows[0]->type);
        $this->get("/people/{$kind->id}")->assertSee('Elternteil');
    }

    public function test_loeschen_und_wiederherstellen(): void
    {
        $p = $this->person();
        $this->actingAs($this->user('staff', ['people.read', 'people.write']));
        $this->delete("/people/{$p->id}")->assertRedirect('/people');
        $this->assertNull(Person::find($p->id));
        $this->get("/people/{$p->id}")->assertNotFound();
        $this->post("/people/trash/{$p->id}/restore")->assertForbidden(); // braucht people.restore

        $this->actingAs($this->user('staff', ['people.read', 'people.restore']));
        $this->post("/people/trash/{$p->id}/restore")->assertRedirect("/people/{$p->id}");
        $this->assertNotNull(Person::find($p->id));
    }

    public function test_liste_sucht_und_filtert(): void
    {
        $p = $this->person(['first_name' => 'Zebulon', 'last_name' => 'Quastenflosser', 'status' => 'former']);
        $this->actingAs($this->user('admin'));
        $this->get('/people?q=Quastenfl')->assertOk()->assertSee('Quastenflosser Zebulon');
        $this->get('/people?q=Quastenfl&f[status][]=member')->assertOk()->assertDontSee('Quastenflosser Zebulon');
        $this->get('/people?reset=1')->assertOk();
        $this->get('/people/export?q=Quastenfl&format=csv')->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }
}
