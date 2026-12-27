<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Keys\KeyName;
use App\Modules\Keys\Keys;
use App\Modules\People\Import\PersonTarget;
use App\Support\Import\Context;
use App\Support\LevelMatrix;
use App\Support\Navigation;
use App\Support\Permissions;
use App\Support\Settings;
use App\Support\Todos;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Schlüsselverwaltung: Schlüssel erfassen, ausgeben, zurücknehmen, zusammenlegen; Rechte und Menü. Migration aus kOOL: KoolMigrationKeepTest. */
class KeysTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('core_level_grants')->delete();   // Ausgangsstand; nicht seedDefaults(), dessen TRUNCATE die Test-Transaktion beendet
        DB::table('core_level_grants')->insert(LevelMatrix::defaults());
        Permissions::flush();
        Todos::flush();
    }

    private function user(string $tier, string $level, array $rights = []): User
    {
        $u = User::create(['username' => 'keys-'.Str::random(8), 'name' => 'Keys', 'tier' => $tier, 'level' => $level]);
        if ($rights) {
            $role = (string) Str::uuid7();
            DB::table('core_roles')->insert(['id' => $role, 'name' => 'K'.Str::random(6), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('core_role_permissions')->insert(array_map(fn ($k) => ['role_id' => $role, 'permission_key' => $k], $rights));
            DB::table('core_user_roles')->insert(['user_id' => $u->id, 'role_id' => $role]);
            Permissions::flush();
        }

        return $u;
    }

    private function person(string $first, array $values = []): string
    {
        $id = (string) Str::uuid7();
        DB::table('people_persons')->insert($values + ['id' => $id, 'first_name' => $first, 'last_name' => 'Schlüsseltest', 'status' => 'member', 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    public function test_freitext_wird_in_einzelne_schluessel_zerlegt(): void
    {
        foreach ([
            'AB12CD34' => ['AB12CD34'], 'A12, B3' => ['A12', 'B3'], "A12; B3\nC4|D5" => ['A12', 'B3', 'C4', 'D5'], 'A1 / A2' => ['A1', 'A2'], 'A1/A2' => ['A1/A2'],
            'Büro 3,  büro3 , BÜRO 3' => ['Büro 3'], '1 2, 12' => ['1 2', '12'], '-' => [], '0' => [], '' => [], ' , ' => [], 'Haupteingang Nr. 7' => ['Haupteingang Nr. 7'],
        ] as $text => $want) {
            $this->assertSame($want, Keys::parse((string) $text), (string) $text);
        }
        $this->assertSame([], Keys::parse(null));
    }

    public function test_erfassen_ausgeben_und_zuruecknehmen(): void
    {
        $this->actingAs($this->user('admin', 'leadership'));
        [$anna, $beat] = [$this->person('Anna'), $this->person('Beat')];
        $this->get('/admin/keys/new')->assertOk();
        $this->post('/admin/keys', ['name' => 'KT-1', 'description' => 'Saal', 'quantity' => 1])->assertSessionHasNoErrors();
        $id = Keys::findByName('kt-1')->id;
        $this->post('/admin/keys', ['name' => 'kt-1'])->assertSessionHasErrors('name');

        $this->get('/keys/issue?person='.$anna)->assertOk()->assertSee('Anna Schlüsseltest')->assertSee('KT-1');
        $this->post('/keys/issue', ['key_id' => $id, 'person_id' => $anna, 'issued_on' => '2026-01-05', 'note' => 'Depot', 'from' => 'person'])->assertRedirect("/people/{$anna}");
        $this->post('/keys/issue', ['key_id' => $id, 'person_id' => $anna])->assertSessionHasErrors('key_id');
        $this->post('/keys/issue', ['key_id' => $id, 'person_id' => $beat])->assertSessionHasErrors('key_id');   // nur ein Exemplar
        $this->get("/keys/{$id}")->assertOk()->assertSee('Anna Schlüsseltest')->assertSee('1 von 1 ausgegeben')->assertSee('05.01.2026');
        $this->get("/people/{$anna}")->assertOk()->assertSee('KT-1')->assertSee('Depot');
        $this->get("/people/{$anna}/edit")->assertOk()->assertDontSee('key_codes');
        $this->get('/people?cols=name,keyCodes&f[keyCodes]=KT-1')->assertOk()->assertSee('Schlüsseltest Anna')->assertDontSee('Schlüsseltest Beat');
        $this->get('/admin/keys?q=KT-1')->assertOk()->assertSee('Anna Schlüsseltest');
        $this->get('/admin/keys/export?format=csv')->assertOk();

        $a = DB::table('keys_assignments')->where('key_id', $id)->value('id');
        $this->get('/keys/issued?q=KT-1')->assertOk()->assertSee("/keys/{$a}")->assertSee('Zurücknehmen');
        $this->get("/keys/{$a}")->assertRedirect("/keys/{$id}");
        $this->post('/keys/return', ['ids' => [$a]])->assertSessionHasNoErrors();
        $this->assertSame(today()->toDateString(), DB::table('keys_assignments')->where('id', $a)->value('returned_on'));
        $this->get('/keys/issued?q=KT-1')->assertDontSee("/keys/{$a}");
        $this->get('/keys/issued?q=KT-1&f[state]=returned')->assertSee("/keys/{$a}");
        $this->post('/keys/issue', ['key_id' => $id, 'person_id' => $beat])->assertSessionHasNoErrors();
        $this->get("/people/{$anna}")->assertSee('Hat keinen Schlüssel.');

        $this->put("/admin/keys/{$id}", ['name' => 'KT-1 neu', 'quantity' => ''])->assertSessionHasNoErrors();
        $this->post('/keys/issue', ['key_id' => $id, 'person_id' => $anna])->assertSessionHasErrors('key_id');   // wird nicht mehr ausgegeben
        $this->delete("/admin/keys/{$id}")->assertRedirect('/admin/keys');
        $this->assertSame(0, DB::table('keys_assignments')->where('key_id', $id)->count());
        // nach dem Löschen lässt sich die Bezeichnung von Hand wieder verwenden
        $this->post('/admin/keys', ['name' => 'KT-1'])->assertSessionHasNoErrors();
        $this->assertNotNull(Keys::findByName('KT-1'));
    }

    public function test_schablone_fuer_den_namen_im_schliesssystem(): void
    {
        Settings::set('keys', 'name_template', KeyName::DEFAULT);
        $this->actingAs($this->user('admin', 'leadership'));
        $this->get('/admin/keys')->assertOk()->assertSee('Namenschablone');
        $this->get('/admin/keys/name')->assertOk()->assertSee('Muster, Anna');
        foreach (['', '{Nachname}', '{Nachname}, {Vorname} {Ort}', '{Nachname} {Vorname} }'] as $wrong) {
            $this->put('/admin/keys/name', ['name_template' => $wrong])->assertSessionHasErrors('name_template');
        }
        $this->put('/admin/keys/name', ['name_template' => ' {nachname},  { Vorname } (Kirche)'])->assertSessionHasNoErrors();
        $this->assertSame('{Nachname}, {Vorname} (Kirche)', KeyName::template());
        $this->get('/admin/keys/name')->assertSee('Muster, Anna (Kirche)');
        $this->assertSame(['Muster (Kirche)', 'Anna (Kirche)', null], [KeyName::for('', 'Muster'), KeyName::for('Anna', null), KeyName::for(null, ' ')]);

        $this->actingAs($this->user('staff', 'staff'))->put('/admin/keys/name', ['name_template' => KeyName::DEFAULT])->assertForbidden();
    }

    public function test_liste_zeigt_personen_mit_dem_namen_im_schliesssystem(): void
    {
        Settings::set('keys', 'name_template', "{Nachname}, {Vorname} (Kirche? 'ü')");
        $key = Keys::create('KT-N');
        foreach ([$this->person('Anna'), $this->person(''), $this->person('Nur', ['last_name' => ''])] as $p) {
            $this->assertNull(Keys::issue($key, $p, null, null));
        }
        $rows = DB::table('keys_assignments as a')->join('people_persons as p', 'p.id', '=', 'a.person_id')->where('a.key_id', $key)->get(['p.first_name', 'p.last_name', 'a.key_name as n']);
        $this->assertCount(3, $rows);
        foreach ($rows as $r) {
            $this->assertSame(KeyName::for($r->first_name, $r->last_name), $r->n);
        }

        $this->actingAs($this->user('admin', 'leadership'));
        $this->get('/keys/issued?q=KT-N&f[keyName]=Schlüsseltest, Anna (Kirche&f[person]=Anna Schlüsseltest&sort=person')->assertOk()->assertSee("Schlüsseltest, Anna (Kirche? 'ü')");
        $this->get('/keys/export?format=csv&q=KT-N')->assertOk();
        DB::table('people_persons')->where('first_name', 'Nur')->where('last_name', '')->delete();
        $this->get('/keys/issued?q=KT-N')->assertOk()->assertSee('Nur (Kirche');   // Person gibt es nicht mehr: der letzte Name bleibt

        // Person oder Schablone ändern: neu gerechnet, auch wenn sich nur Gross- und Kleinschreibung unterscheiden
        $names = fn () => DB::table('keys_assignments')->where('key_id', $key)->orderBy('key_name')->pluck('key_name')->all();
        DB::table('people_persons')->where('first_name', 'Anna')->where('last_name', 'Schlüsseltest')->update(['first_name' => 'ANNA']);
        $this->get('/keys/issued?q=KT-N')->assertSee('Schlüsseltest, ANNA (Kirche');
        $this->assertSame(0, Keys::refreshNames());
        $this->put('/admin/keys/name', ['name_template' => '{Vorname} {Nachname}'])->assertSessionHasNoErrors();
        $this->assertContains('ANNA Schlüsseltest', $names());
    }

    public function test_zusammenlegen(): void
    {
        $this->actingAs($this->user('admin', 'leadership'));
        [$anna, $beat] = [$this->person('Anna'), $this->person('Beat')];
        [$a, $b] = [Keys::create('KT-A'), Keys::create('KT-B')];
        Keys::issue($a, $anna, null, null);
        Keys::issue($b, $anna, null, null);
        Keys::issue($b, $beat, null, null);
        $this->get("/admin/keys/{$b}")->assertOk()->assertSee('Zusammenlegen');
        $this->post("/admin/keys/{$b}/merge", ['into' => $a])->assertRedirect("/keys/{$a}");
        $this->assertSame(['Anna Schlüsseltest', 'Beat Schlüsseltest'], Keys::assignments(['key_id' => $a])->pluck('person')->all());
        $this->assertSame($a, Keys::findByName('KT-B')->id);
    }

    public function test_personen_mit_primaer_und_zweitschluesseln(): void
    {
        $this->actingAs($this->user('admin', 'leadership'));
        $anna = $this->person('Anna');
        Settings::set('keys', 'name_template', '{Nachname}, {Vorname} (Kirche)');
        [$a, $b, $c] = [Keys::create('KT-P1'), Keys::create('KT-P2'), Keys::create('KT-P3', ['quantity' => 0])];
        // mehrere miteinander: alle oder keiner
        $this->post('/keys/issue', ['key_ids' => [$a, $c], 'person_id' => $anna])->assertSessionHasErrors('key_id');
        $this->assertCount(0, Keys::ofPeople([$anna]));
        $this->post('/keys/issue', ['key_ids' => [], 'person_id' => $anna])->assertSessionHasErrors('key_ids');
        $this->post('/keys/issue', ['key_ids' => [$a, $b], 'person_id' => $anna, 'from' => 'list'])->assertRedirect('/keys');
        $keys = fn () => Keys::ofPeople([$anna])[$anna]->map(fn ($k) => [$k->name, $k->primary])->all();
        $this->assertSame([['KT-P1', true], ['KT-P2', false]], $keys());

        // eine Zeile je Person, der Zweitschlüssel findet sie; umschalten auf Karten und zurück
        foreach (['/keys', '/admin/keys/people'] as $url) {
            $html = $this->get($url.'?q=KT-P2&layout=list')->assertOk()->assertSee('Primärschlüssel')->getContent();
            $this->assertSame(1, substr_count($html, 'class="lv-expandable"'));
            $this->assertStringNotContainsString('key-card', $html);
            $html = $this->get($url.'?q=KT-P2&layout=cards')->assertOk()->assertSee('KT-P1')->assertSee('Schlüsseltest, Anna (Kirche)')->getContent();
            $this->assertSame(1, substr_count($html, 'card pad key-card'));
            $this->assertStringNotContainsString('lv-table', $html);
        }
        $this->get('/keys')->assertSee('key-card');   // gemerkt
        $this->get('/keys?f[secondary]=KT-P2&layout=list')->assertSee('lv-expandable')->assertDontSee('key-card');
        $this->get('/keys?f[number]=KT-P2')->assertDontSee('lv-expandable');
        $this->assertStringContainsString('"Anna Schlüsseltest";"Schlüsseltest, Anna (Kirche)";KT-P1;KT-P2;2', $this->get('/keys/people-export?format=csv&q=KT-P2')->assertOk()->streamedContent());

        // anderen zum Primärschlüssel machen; nach der Rückgabe rückt der nächste nach
        $second = Keys::ofPeople([$anna])[$anna][1]->id;
        $this->post("/keys/{$second}/primary")->assertSessionHasNoErrors();
        $this->assertSame([['KT-P2', true], ['KT-P1', false]], $keys());
        $this->get('/keys?f[number]=KT-P2')->assertSee('lv-expandable');
        Keys::merge($b, $a);   // hat beide: der Primärschlüssel bleibt es unter dem neuen Namen
        $this->assertSame([['KT-P1', true]], $keys());
        Keys::issue(Keys::create('KT-P4'), $anna, null, null);
        $this->post('/keys/return', ['ids' => [Keys::ofPeople([$anna])[$anna][0]->id]]);
        $this->assertSame([['KT-P4', true]], $keys());
        $this->post("/keys/{$second}/primary")->assertNotFound();
        $this->actingAs($this->user('community', 'member', ['keys.view']))->get('/keys')->assertOk()->assertDontSee('Zurücknehmen');
        $this->post('/keys/'.Keys::ofPeople([$anna])[$anna][0]->id.'/primary')->assertForbidden();
    }

    public function test_kartenansicht_gehoert_zur_gespeicherten_ansicht(): void
    {
        $u = $this->user('admin', 'leadership');
        $this->actingAs($u)->post('/views', ['list' => 'keys.people', 'name' => 'Schlüssel – Karten', 'state' => json_encode(['layout' => 'cards', 'cols' => 'person,primary']), 'back' => '/keys'])->assertRedirect();
        $v = DB::table('core_views')->where('owner_id', $u->id)->first();
        $this->assertSame('cards', json_decode($v->state, true)['layout']);
    }

    public function test_rechte(): void
    {
        $id = Keys::create('KT-R');
        $anna = $this->person('Anna');
        $new = ['key_id' => $id, 'person_id' => $anna];
        // Mitarbeiter: nichts
        $this->actingAs($this->user('staff', 'staff'));
        foreach (['/keys', '/keys/issued', "/keys/{$id}", '/keys/export', '/keys/people-export', '/admin/keys/people', '/keys/issue', '/keys/people?q=anna', '/admin/keys', "/admin/keys/{$id}"] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post('/keys/issue', $new)->assertForbidden();
        // nur ansehen
        $this->actingAs($this->user('community', 'member', ['keys.view']));
        $this->get('/keys')->assertOk()->assertDontSee('Schlüssel ausgeben');
        $this->get("/keys/{$id}")->assertOk();
        $this->post('/keys/issue', $new)->assertForbidden();
        $this->post('/keys/return', ['ids' => ['x']])->assertForbidden();
        // ausgeben, aber keine Schlüssel erfassen
        $this->actingAs($this->user('community', 'member', ['keys.assign']));
        $this->getJson('/keys/people?q=Anna Schl')->assertOk()->assertJsonFragment(['id' => $anna]);
        $this->post('/keys/issue', $new)->assertSessionHasNoErrors();
        $this->post('/admin/keys', ['name' => 'KT-X'])->assertForbidden();
        // Infrastruktur verwalten genügt für alles
        $u = $this->user('community', 'member', ['reservations.resources']);
        $this->actingAs($u)->get('/keys')->assertOk()->assertSee('Schlüssel ausgeben');
        $this->post('/admin/keys', ['name' => 'KT-X'])->assertSessionHasNoErrors();
        $this->assertContains(route('admin.keys'), array_column(Navigation::for($u)['infrastructure'], 'url'));
    }

    public function test_menue_steht_im_abschnitt_infrastruktur(): void
    {
        $admin = $this->user('admin', 'leadership');
        $sections = fn () => array_map(fn ($s) => [$s['label'], array_column($s['items'], 'key')], Navigation::for($admin)['sections']);
        Settings::set('menu', 'sections', null);
        Settings::set('menu', 'custom', null);
        $this->assertSame(['Infrastruktur', ['keys']], $sections()[0]);
        // selber angelegter Abschnitt gleichen Namens: kein zweiter
        Settings::set('menu', 'sections', [['id' => 'technik', 'label' => 'Technik'], ['id' => 'infrastruktur', 'label' => 'Infrastruktur']]);
        Settings::set('menu', 'custom', [['id' => 'beamer', 'label' => 'Beamer', 'level' => 'staff', 'section' => 'infrastruktur', 'tabs' => [['label' => 'Beamer', 'url' => '/beamer']]]]);
        $this->assertContains(['Infrastruktur', ['keys', 'custom-beamer']], $sections());
        $this->assertCount(1, array_filter($sections(), fn ($s) => $s[0] === 'Infrastruktur'));
        $this->actingAs($admin)->get('/keys')->assertOk();
        $this->assertSame([], Navigation::for($this->user('community', 'member'))['sections']);
    }

    public function test_aufgabe_bei_ehemaliger_person(): void
    {
        $admin = $this->user('admin', 'leadership');
        $before = Todos::for($admin)['keys.index']['count'] ?? 0;
        $this->assertNull(Keys::issue(Keys::create('KT-E'), $this->person('Ex', ['status' => 'former']), null, null));
        Todos::flush();
        $this->assertSame($before + 1, Todos::for($admin)['keys.index']['count']);
    }

    public function test_import_weist_schluessel_zu_und_laesst_sich_rueckgaengig_machen(): void
    {
        $t = app(PersonTarget::class);
        $ctx = (new \ReflectionClass(Context::class))->newInstanceWithoutConstructor();
        $id = $t->create(['firstName' => 'Imp', 'lastName' => 'Schlüsseltest', 'keyCodes' => 'KT-I1, KT-I2'], $ctx);
        $names = fn () => Keys::assignments(['person_id' => $id])->pluck('key_name')->all();
        $this->assertSame(['KT-I1', 'KT-I2'], $names());
        $previous = $t->update($id, ['keyCodes' => 'KT-I2, KT-I3'], $ctx);
        $this->assertSame(['KT-I1', 'KT-I2', 'KT-I3'], $names());
        $this->assertSame([], $t->update($id, ['keyCodes' => 'KT-I3'], $ctx));
        $t->restore($id, $previous);
        $this->assertSame(['KT-I1', 'KT-I2'], $names());
        $t->remove($id);
        $this->assertSame([], $names());
    }
}
