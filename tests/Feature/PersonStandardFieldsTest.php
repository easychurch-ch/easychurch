<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Kool\KoolPeopleMigration;
use App\Modules\People\Models\Person;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Standardfelder der Person aus kOOL: Eintritt/Austritt/Taufe/Todestag, Firma, Abteilung, Versand, Schlüssel. */
class PersonStandardFieldsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Permissions::flush();
    }

    private function admin(): User
    {
        return User::create(['username' => 'test-'.Str::random(8), 'name' => 'Test', 'tier' => 'admin']);
    }

    public function test_felder_werden_gespeichert_und_angezeigt(): void
    {
        $this->actingAs($this->admin());
        $this->post('/people', [
            'first_name' => 'Erika', 'last_name' => 'Standard'.Str::random(4), 'status' => 'member',
            'joined_on' => '1985-04-18', 'baptized_on' => '1990-06-01', 'company' => 'Muster AG', 'department' => 'Einkauf',
            'monthly_mailing' => '1', 'mailing_items' => 'Dienstplan', 'export_address' => 'yes', 'key_codes' => 'AB12CD34',
        ])->assertRedirect();
        $p = Person::where('company', 'Muster AG')->firstOrFail();
        $this->assertSame('1985-04-18', $p->joined_on->format('Y-m-d'));
        $this->assertTrue($p->monthly_mailing);
        $this->assertSame('yes', $p->export_address);
        $this->get("/people/{$p->id}")->assertOk()->assertSee('18.04.1985')->assertSee('Muster AG')->assertSee('AB12CD34');
        $this->get("/people/{$p->id}/edit")->assertOk()->assertSee('name="baptized_on"', false);
    }

    public function test_schluessel_ohne_sensibel_recht_verborgen_und_unveraendert(): void
    {
        $p = Person::create(['first_name' => 'A', 'last_name' => 'B', 'status' => 'member', 'key_codes' => 'GEHEIM99']);
        $u = User::create(['username' => 'test-'.Str::random(8), 'name' => 'T', 'tier' => 'staff']);
        $role = (string) Str::uuid7();
        DB::table('core_roles')->insert(['id' => $role, 'name' => 'R'.Str::random(6), 'created_at' => now(), 'updated_at' => now()]);
        foreach (['people.read', 'people.write'] as $k) {
            DB::table('core_role_permissions')->insert(['role_id' => $role, 'permission_key' => $k]);
        }
        DB::table('core_user_roles')->insert(['user_id' => $u->id, 'role_id' => $role]);
        Permissions::flush();
        $this->actingAs($u)->put("/people/{$p->id}", ['first_name' => 'A2', 'last_name' => 'B', 'status' => 'member', 'key_codes' => 'ueberschrieben']);
        $this->assertSame('GEHEIM99', $p->refresh()->key_codes);
        $this->get("/people/{$p->id}")->assertOk()->assertDontSee('GEHEIM99');
    }

    public function test_kool_datum_formate_und_log_bei_freitext(): void
    {
        $log = storage_path(KoolPeopleMigration::LOG_FILE);
        @unlink($log);
        $m = new KoolPeopleMigration(DB::connection());
        $date = new \ReflectionMethod($m, 'date');
        $this->assertSame('2025-05-18', $date->invoke($m, '1', 'Taufe', '18.05.2025'));
        $this->assertSame('1999-03-04', $date->invoke($m, '1', 'Taufe', '4.3.99'));
        $this->assertSame('2008-08-20', $date->invoke($m, '1', 'Taufe', '2008-08-20'));
        $this->assertNull($date->invoke($m, '1', 'Taufe', '-'));
        $this->assertNull($date->invoke($m, '77', 'Taufe (ZusatzFeld13)', 'im Kindesalter'));
        $this->assertNull($date->invoke($m, '78', 'Taufe', '31.02.2020'));
        $text = file_get_contents($log);
        $this->assertStringContainsString('kOOL-Person 77', $text);
        $this->assertStringContainsString('im Kindesalter', $text);
        $this->assertStringContainsString('kOOL-Person 78', $text);
        @unlink($log);
    }
}
