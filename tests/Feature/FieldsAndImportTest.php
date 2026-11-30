<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\People\Models\Person;
use App\Support\CustomFields\CustomFields;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Zusatzfelder und Import. Jeder Test wird zurückgerollt. */
class FieldsAndImportTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Permissions::flush();
        CustomFields::flush();
    }

    private function admin(): User
    {
        return User::create(['username' => 'adm-'.Str::random(6), 'name' => 'Admin', 'tier' => 'admin']);
    }

    private function staff(array $perms): User
    {
        $u = User::create(['username' => 'st-'.Str::random(6), 'name' => 'Staff', 'tier' => 'staff']);
        $role = (string) Str::uuid7();
        DB::table('core_roles')->insert(['id' => $role, 'name' => 'R '.Str::random(6), 'created_at' => now(), 'updated_at' => now()]);
        foreach ($perms as $p) {
            DB::table('core_role_permissions')->insert(['role_id' => $role, 'permission_key' => $p]);
        }
        DB::table('core_user_roles')->insert(['user_id' => $u->id, 'role_id' => $role]);
        Permissions::flush();

        return $u;
    }

    private function field(array $v): void
    {
        $this->post('/admin/fields', $v + ['entity' => 'people.person', 'sensitivity' => 'internal'])->assertSessionHasNoErrors();
        CustomFields::flush();
    }

    public function test_zusatzfeld_anlegen_und_an_person_speichern(): void
    {
        $this->actingAs($this->admin());
        $this->field(['label' => 'Taufe am', 'type' => 'date', 'in_list' => 1]);
        $this->field(['label' => 'Dienste', 'type' => 'multiselect', 'options' => "Technik\nMusik\nKaffee"]);
        $this->assertSame(['taufe_am', 'dienste'], CustomFields::fields('people.person')->pluck('key')->all());

        $p = Person::create(['first_name' => 'Cf', 'last_name' => 'Test-'.Str::random(4), 'status' => 'member']);
        $this->put("/people/{$p->id}", ['first_name' => 'Cf', 'last_name' => $p->last_name, 'status' => 'member',
            'cf' => ['__fields' => ['taufe_am', 'dienste'], 'taufe_am' => '14.03.2010', 'dienste' => ['Musik', 'Technik']]])->assertRedirect();
        $this->get("/people/{$p->id}")->assertSee('14.03.2010')->assertSee('Technik, Musik');
        $diff = json_decode(DB::table('core_audit_log')->where(['entity_id' => $p->id, 'action' => 'updated'])->value('diff'), true);
        $this->assertSame('2010-03-14', $diff['cf.taufe_am']['to']);

        // Ungültiger Wert: Fehler, nichts gespeichert
        $this->put("/people/{$p->id}", ['first_name' => 'Cf', 'last_name' => $p->last_name, 'status' => 'member',
            'cf' => ['__fields' => ['taufe_am'], 'taufe_am' => '31.02.2010']])->assertSessionHasErrors('cf.taufe_am');
        // Spalte in der Liste (in_list)
        $this->get('/people?q='.$p->last_name)->assertSee('Taufe am');
    }

    public function test_sensibles_zusatzfeld_nur_mit_recht(): void
    {
        $this->actingAs($this->admin());
        $this->field(['label' => 'Seelsorge', 'type' => 'text', 'sensitivity' => 'sensitive']);
        $p = Person::create(['first_name' => 'Sens', 'last_name' => 'Test-'.Str::random(4), 'status' => 'member']);
        $this->put("/people/{$p->id}", ['first_name' => 'Sens', 'last_name' => $p->last_name, 'status' => 'member', 'cf' => ['__fields' => ['seelsorge'], 'seelsorge' => 'Vertraulich XY']]);
        $diff = json_decode(DB::table('core_audit_log')->where(['entity_id' => $p->id, 'action' => 'updated'])->value('diff'), true);
        $this->assertEquals(['from' => '***', 'to' => '***'], $diff['cf.seelsorge']);

        $reader = $this->staff(['people.read', 'people.write']);
        $this->actingAs($reader)->get("/people/{$p->id}")->assertDontSee('Vertraulich XY')->assertDontSee('Seelsorge');
        // Ohne Recht wird das Feld auch nicht überschrieben
        $this->put("/people/{$p->id}", ['first_name' => 'Sens', 'last_name' => $p->last_name, 'status' => 'member', 'cf' => ['__fields' => ['seelsorge'], 'seelsorge' => '']]);
        CustomFields::flush();
        $this->assertSame('Vertraulich XY', array_values(CustomFields::raw($p->id))[0]);
    }

    public function test_feld_mit_werten_nur_archivieren(): void
    {
        $this->actingAs($this->admin());
        $this->field(['label' => 'Hobby', 'type' => 'text']);
        $f = DB::table('core_fields')->where(['entity' => 'people.person', 'key' => 'hobby'])->first();
        $p = Person::create(['first_name' => 'H', 'last_name' => 'Obby', 'status' => 'member']);
        DB::table('core_field_values')->insert(['field_id' => $f->id, 'record_id' => $p->id, 'value' => 'Lesen']);
        $this->delete("/admin/fields/{$f->id}")->assertSessionHasErrors('field');
        $this->put("/admin/fields/{$f->id}/archive", ['archive' => 1]);
        CustomFields::flush();
        $this->assertTrue(CustomFields::fields('people.person')->where('key', 'hobby')->isEmpty());
        // Typwechsel nur verträglich
        $this->post('/admin/fields', ['id' => $f->id, 'entity' => 'people.person', 'label' => 'Hobby', 'type' => 'number', 'sensitivity' => 'internal'])->assertSessionHasErrors('type');
    }

    private function profile(): string
    {
        $def = ['formatVersion' => 1, 'source' => 'test'.Str::lower(Str::random(5)), 'formats' => [
            ['key' => 'haushalte', 'target' => 'people.household', 'file' => '*haushalt*.csv', 'externalId' => 'id',
                'columns' => [['column' => 'name', 'field' => 'name'], ['column' => 'ort', 'field' => 'city']]],
            ['key' => 'personen', 'target' => 'people.person', 'file' => '*person*.csv', 'externalId' => 'id', 'dateFormat' => 'dmy',
                'columns' => [['column' => 'vorname', 'field' => 'firstName'], ['column' => 'nachname', 'field' => 'lastName'],
                    ['column' => 'geschlecht', 'field' => 'gender', 'map' => ['m' => 'male', 'w' => 'female']],
                    ['column' => 'geburt', 'field' => 'birthDate'], ['column' => 'haushalt', 'field' => 'household'], ['column' => 'mail', 'field' => 'email']]],
        ]];
        $this->post('/admin/import/profiles', ['name' => 'Testprofil', 'definition' => json_encode($def)])->assertSessionHasNoErrors();

        return DB::table('core_import_profiles')->where('name', 'Testprofil')->latest('created_at')->value('id');
    }

    public function test_import_pruefen_ausfuehren_rueckgaengig(): void
    {
        $this->actingAs($this->admin());
        $profile = $this->profile();
        $files = [
            UploadedFile::fake()->createWithContent('1-haushalte.csv', "id;name;ort\nH1;Familie Zett;Bern\n"),
            UploadedFile::fake()->createWithContent('2-personen.csv', "id;vorname;nachname;geschlecht;geburt;haushalt;mail\n".
                "P1;Ida;Zett;w;01.02.1990;H1;IDA@zett.ch\nP2;Max;Zett;m;30.02.1990;H1;\nP3;;Zett;m;;H9;\n"),
        ];
        $this->post('/admin/import/check', ['profile' => $profile, 'files' => $files])->assertRedirect();
        $run = DB::table('core_import_runs')->latest('id')->first();
        $this->assertSame('preview', $run->status);
        $stats = json_decode($run->stats, true);
        $this->assertSame(2, $stats['created']);   // Haushalt + Ida
        $this->assertSame(2, $stats['errors']);    // ungültiges Datum, fehlender Vorname/Verweis
        $this->assertSame(0, Person::where('last_name', 'Zett')->count(), 'Vorschau speichert nichts');
        $this->get("/admin/import/runs/{$run->id}")->assertSee('Zeile 3')->assertSee('kein gültiges Datum');

        $this->post("/admin/import/runs/{$run->id}/execute")->assertRedirect();
        $ida = Person::where(['first_name' => 'Ida', 'last_name' => 'Zett'])->firstOrFail();
        $this->assertSame('female', $ida->gender);
        $this->assertSame('1990-02-01', $ida->birth_date->format('Y-m-d'));
        $this->assertSame('Familie Zett', DB::table('people_households')->where('id', $ida->household_id)->value('name'));
        $this->assertSame('ida@zett.ch', DB::table('people_contacts')->where('person_id', $ida->id)->value('value'));

        $this->post("/admin/import/runs/{$run->id}/undo")->assertRedirect();
        $this->assertSame(0, Person::withTrashed()->where('last_name', 'Zett')->count());
        $this->assertSame(0, DB::table('people_households')->where('name', 'Familie Zett')->count());
        $this->assertSame('undone', DB::table('core_import_runs')->where('id', $run->id)->value('status'));
    }

    public function test_zweiter_import_aktualisiert_statt_doppelt(): void
    {
        $this->actingAs($this->admin());
        $profile = $this->profile();
        $go = function (string $personen) use ($profile) {
            $this->post('/admin/import/check', ['profile' => $profile, 'files' => [
                UploadedFile::fake()->createWithContent('haushalte.csv', "id;name;ort\nH1;Familie Ypsilon;Thun\n"),
                UploadedFile::fake()->createWithContent('personen.csv', $personen),
            ]]);
            $run = DB::table('core_import_runs')->latest('id')->first();
            $this->post("/admin/import/runs/{$run->id}/execute");

            return json_decode(DB::table('core_import_runs')->where('id', $run->id)->value('stats'), true);
        };
        $go("id;vorname;nachname;geschlecht;geburt;haushalt;mail\nP1;Eva;Ypsilon;w;;H1;\n");
        $s = $go("id;vorname;nachname;geschlecht;geburt;haushalt;mail\nP1;Eva-Maria;Ypsilon;w;;H1;\n");
        $this->assertSame(0, $s['created']);
        $this->assertSame(1, $s['updated']);
        $this->assertSame(1, Person::where('last_name', 'Ypsilon')->count());
        $this->assertSame('Eva-Maria', Person::where('last_name', 'Ypsilon')->value('first_name'));
    }

    public function test_import_braucht_rechte_und_gueltiges_profil(): void
    {
        // Ohne Import-Recht: Seite nur ansehen, Vorlagen und Änderungen gesperrt
        $emp = $this->staff(['people.read']);
        $emp->forceFill(['level' => 'employee'])->save();
        $this->actingAs($emp)->get('/admin/import')->assertOk()->assertSee('Nur ansehen');
        $this->post('/admin/import/profiles', ['name' => 'X', 'definition' => '{}'])->assertForbidden();
        $this->get('/admin/import/templates')->assertForbidden();
        $this->actingAs($this->admin());
        $this->post('/admin/import/profiles', ['name' => 'Kaputt', 'definition' => '{kein json'])->assertSessionHasErrors('definition');
        $this->post('/admin/import/profiles', ['name' => 'Falsch', 'definition' => json_encode(['formatVersion' => 1, 'source' => 'x',
            'formats' => [['key' => 'a', 'target' => 'gibt.es.nicht', 'file' => '*.csv', 'columns' => [['column' => 'a', 'field' => 'b']]]]])])->assertSessionHasErrors('definition');
    }

    public function test_assistent_ordnet_spalten_zu(): void
    {
        $this->actingAs($this->admin());
        $this->post('/admin/import/wizard', ['target' => 'people.person',
            'file' => UploadedFile::fake()->createWithContent('liste.csv', "Nr;Vorname;Nachname\n7;Ugo;Wizard\n")])->assertRedirect();
        $token = basename(parse_url(DB::getPdo() ? url()->previous() : '', PHP_URL_PATH) ?: '');
        $dirs = glob(storage_path('app/private/imports/*/wizard.json'));
        $token = basename(dirname(end($dirs)));
        $this->get("/admin/import/wizard/{$token}")->assertOk()->assertSee('Vorname')->assertSee('Ugo');
        $this->post("/admin/import/wizard/{$token}", ['name' => 'Wizard-Test', 'source' => 'excel', 'external_id' => 'Nr', 'encoding' => 'utf8',
            'delimiter' => 'auto', 'date_format' => 'dmy', 'mode' => 'upsert', 'map' => ['Vorname' => 'firstName', 'Nachname' => 'lastName', 'Nr' => '']])->assertRedirect();
        $run = DB::table('core_import_runs')->latest('id')->first();
        $this->assertSame(1, json_decode($run->stats, true)['created']);
        $this->post("/admin/import/runs/{$run->id}/discard");
        $this->assertNull(DB::table('core_import_runs')->where('id', $run->id)->first());
    }
}
