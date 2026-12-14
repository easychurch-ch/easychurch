<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\People\Models\Person;
use App\Support\ContactRequests;
use App\Support\Permissions;
use App\Support\Settings;
use App\Support\Todos;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Mitarbeiter sehen Adresse und Telefon; E-Mail und Handy nur, wenn die Person sie auf Anfrage freigibt. Gemeindeleitung: alles sehen, wenig ändern. */
class ContactRequestTest extends TestCase
{
    use DatabaseTransactions;

    private function account(string $level, string $first, string $last): array
    {
        $u = User::create(['username' => 'cr-'.Str::random(7), 'name' => "$first $last", 'tier' => in_array($level, ['visitor', 'member'], true) ? 'community' : 'staff']);
        $u->forceFill(['level' => $level, 'email_verified_at' => now(), 'nda_accepted_at' => now()])->save();
        $p = Person::create(['first_name' => $first, 'last_name' => $last, 'status' => 'member', 'user_id' => $u->id]);

        return [$u, $p];
    }

    private function contacts(Person $p): void
    {
        foreach ([['email', 'zora@example.test', 'internal'], ['mobile', '079 111 22 33', 'internal'], ['phone', '031 444 55 66', 'internal'], ['phone', '031 999 99 99', 'sensitive']] as [$type, $value, $sens]) {
            DB::table('people_contacts')->insert(['id' => (string) Str::uuid7(), 'person_id' => $p->id, 'type' => $type, 'value' => $value, 'sensitivity' => $sens, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('people_addresses')->insert(['id' => (string) Str::uuid7(), 'person_id' => $p->id, 'street' => 'Zielweg 7', 'postal_code' => '3000', 'city' => 'Bern', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_mitarbeiter_sieht_adresse_und_telefon_aber_nicht_email_und_handy(): void
    {
        [$staff] = $this->account('staff', 'Sam', 'Staff');
        [, $target] = $this->account('member', 'Zora', 'Zielperson');
        $this->contacts($target);

        $r = $this->actingAs($staff)->get('/search/people?q=Zora')->assertOk();
        $r->assertSee('Zielweg 7')->assertSee('031 444 55 66')->assertDontSee('031 999 99 99')
            ->assertDontSee('zora@example.test')->assertDontSee('079 111 22 33')->assertSee('bei der Person anfragen')->assertSee('Konto-Login');
        $this->actingAs($staff)->get("/people/{$target->id}")->assertForbidden();   // keine volle Personenseite
    }

    public function test_registrierte_sehen_nur_namen(): void
    {
        [$visitor] = $this->account('visitor', 'Vera', 'Visitor');
        [, $target] = $this->account('member', 'Zora', 'Zielperson');
        $this->contacts($target);
        $this->actingAs($visitor)->get('/search/people?q=Zora')->assertOk()->assertSee('Zora Zielperson')
            ->assertDontSee('Zielweg 7')->assertDontSee('031 444 55 66')->assertDontSee('anfragen');
        $this->post("/search/people/{$target->id}/request")->assertForbidden();
    }

    public function test_anfrage_freigeben_ablehnen_zurueckziehen(): void
    {
        [$staff] = $this->account('staff', 'Sam', 'Staff');
        [$targetUser, $target] = $this->account('member', 'Zora', 'Zielperson');
        $this->contacts($target);

        $this->actingAs($staff)->post("/search/people/{$target->id}/request")->assertRedirect();
        $this->assertSame('pending', ContactRequests::state($staff, $target->id));
        $this->actingAs($staff)->post("/search/people/{$target->id}/request");   // kein Duplikat
        $this->assertSame(1, DB::table('people_contact_requests')->where('person_id', $target->id)->count());

        // die Person sieht die Anfrage als Aufgabe und im Profil
        Todos::flush();
        $this->assertSame(1, Todos::for($targetUser)['account']['count']);
        $this->actingAs($targetUser)->get('/account')->assertOk()->assertSee('Sam Staff')->assertSee('Freigeben');
        $id = DB::table('people_contact_requests')->where('person_id', $target->id)->value('id');

        // nur die Person selbst entscheidet
        $this->actingAs($staff)->post("/account/contact-requests/{$id}/approve")->assertNotFound();
        $this->actingAs($targetUser)->post("/account/contact-requests/{$id}/approve")->assertRedirect();
        $this->actingAs($staff)->get('/search/people?q=Zora')->assertSee('zora@example.test')->assertSee('079 111 22 33')->assertDontSee('031 999 99 99');

        $this->actingAs($targetUser)->post("/account/contact-requests/{$id}/revoke")->assertRedirect();
        $this->actingAs($staff)->get('/search/people?q=Zora')->assertDontSee('zora@example.test');

        // neue Anfrage, abgelehnt: vorerst keine weitere
        $this->actingAs($staff)->post("/search/people/{$target->id}/request");
        $id2 = DB::table('people_contact_requests')->where(['person_id' => $target->id, 'status' => 'pending'])->value('id');
        $this->actingAs($targetUser)->post("/account/contact-requests/{$id2}/reject")->assertRedirect();
        $this->assertSame('rejected', ContactRequests::state($staff, $target->id));
        $this->assertNotNull(DB::table('core_audit_log')->where(['entity' => 'people_person', 'entity_id' => $target->id, 'action' => 'contact_request_approved'])->first());
    }

    public function test_ohne_konto_oder_zu_tiefe_stufe_geht_die_anfrage_ans_sekretariat(): void
    {
        [$staff] = $this->account('staff', 'Sam', 'Staff');
        $ohneKonto = Person::create(['first_name' => 'Otto', 'last_name' => 'Ohnekonto', 'status' => 'member']);
        [, $registriert] = $this->account('visitor', 'Rita', 'Registriert');
        [, $mitglied] = $this->account('member', 'Mia', 'Mitglied');
        [, $mitarbeiter] = $this->account('staff', 'Max', 'Mitarbeiter');

        $this->assertSame('office', ContactRequests::state($staff, $ohneKonto->id));
        $this->actingAs($staff)->get('/search/people?q=Ohnekonto')->assertSee('beim Sekretariat anfragen')->assertSee('Deine Anfrage geht deshalb an das Sekretariat');
        $this->assertSame('office', ContactRequests::state($staff, $registriert->id));
        $this->assertSame('open', ContactRequests::state($staff, $mitglied->id));
        Settings::set(Settings::CORE, 'contact_request_min_level', 'staff');
        Settings::flush();
        $this->assertSame('office', ContactRequests::state($staff, $mitglied->id));
        $this->assertSame('open', ContactRequests::state($staff, $mitarbeiter->id));
    }

    public function test_sekretariat_gibt_frei_fuer_person_ohne_konto(): void
    {
        [$staff] = $this->account('staff', 'Sam', 'Staff');
        [$office] = $this->account('employee', 'Selma', 'Sekretariat');
        $otto = Person::create(['first_name' => 'Otto', 'last_name' => 'Ohnekonto', 'status' => 'member']);
        DB::table('people_contacts')->insert(['id' => (string) Str::uuid7(), 'person_id' => $otto->id, 'type' => 'email', 'value' => 'otto@example.test', 'sensitivity' => 'internal', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($staff)->post("/search/people/{$otto->id}/request")->assertSessionHas('status');
        $this->assertSame('pending_office', ContactRequests::state($staff, $otto->id));
        $id = DB::table('people_contact_requests')->where('person_id', $otto->id)->value('id');

        // Mitarbeiter dürfen nicht selbst freigeben; das Sekretariat sieht die Anfrage als Aufgabe und auf der Seite
        $this->actingAs($staff)->get('/people/contact-requests')->assertForbidden();
        $this->actingAs($staff)->post("/people/contact-requests/{$id}/approve")->assertForbidden();
        Todos::flush();
        $this->assertGreaterThanOrEqual(1, Todos::for($office)['people.contact-requests']['count']);
        $this->actingAs($office)->get('/people/contact-requests')->assertOk()->assertSee('Otto Ohnekonto')->assertSee('Sam Staff')->assertSee('otto@example.test');
        $this->actingAs($office)->post("/people/contact-requests/{$id}/approve")->assertRedirect();

        $this->assertSame('approved', ContactRequests::state($staff, $otto->id));
        $this->actingAs($staff)->get('/search/people?q=Ohnekonto')->assertSee('otto@example.test');
        $this->assertSame($office->id, (int) DB::table('people_contact_requests')->where('id', $id)->value('decided_by'));
    }

    public function test_gemeindeleitung_sieht_alles_aendert_wie_mitarbeiter(): void
    {
        [$gl] = $this->account('leadership', 'Gina', 'Leitung');
        [$emp] = $this->account('employee', 'Erich', 'Angestellt');
        Permissions::flush();
        foreach (['people.read', 'people.fields.sensitive', 'admin.audit', 'menu.admin.system'] as $k) {
            $this->assertTrue(Permissions::can($gl, $k), $k);
        }
        foreach (['people.write', 'events.write', 'rota.write', 'people.groups', 'admin.users', 'reservations.manage'] as $k) {
            $this->assertFalse(Permissions::can($gl, $k), $k);
            $this->assertTrue(Permissions::can($emp, $k), $k);
        }
        [, $target] = $this->account('member', 'Zora', 'Zielperson');
        $this->actingAs($gl)->get("/people/{$target->id}")->assertOk();
        $this->actingAs($gl)->get("/people/{$target->id}/edit")->assertForbidden();
        $this->actingAs($gl)->get('/admin/system')->assertOk()->assertSee('Nur ansehen');
    }
}
