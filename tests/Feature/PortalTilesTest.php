<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\People\Models\Person;
use App\Support\CustomMenu;
use App\Support\Permissions;
use App\Support\RotaAccess;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Portal-Kacheln und Menü folgen derselben Sichtbarkeit; Dienstplan nur für Beteiligte. */
class PortalTilesTest extends TestCase
{
    use DatabaseTransactions;

    private const PEOPLE = 'Adressen, Haushalte, Kurse';

    private const GROUPS = 'Gruppenhierarchie, Teams';

    private const ROTA = 'Predigt, Technik';

    protected function setUp(): void
    {
        parent::setUp();
        Permissions::flush();
        RotaAccess::flush();
    }

    private function user(string $level): User
    {
        $u = new User;
        $u->forceFill(['username' => 'pt-'.Str::random(8), 'name' => 'Pt', 'tier' => in_array($level, ['member', 'visitor'], true) ? 'community' : 'staff', 'level' => $level, 'email_verified_at' => now()])->save();

        return $u;
    }

    public function test_mitglied_sieht_keine_kacheln_fuer_personen_gruppen_und_dienstplan(): void
    {
        $u = $this->user('member');
        Person::create(['first_name' => 'Mia', 'last_name' => 'Kachel'.Str::random(4), 'status' => 'member', 'user_id' => $u->id]);
        $html = $this->actingAs($u)->get('/')->assertOk()->getContent();
        $this->assertStringNotContainsString(self::PEOPLE, $html);
        $this->assertStringNotContainsString(self::GROUPS, $html);
        $this->assertStringNotContainsString(self::ROTA, $html);
        $this->assertStringNotContainsString('>Dienstplan<', $html);   // auch im Menü nicht
        $this->assertStringContainsString('Kalender, Terminliste', $html);   // Termine bleiben
    }

    public function test_dienstplan_erscheint_in_der_dienstgruppe(): void
    {
        $u = $this->user('member');
        $p = Person::create(['first_name' => 'Dina', 'last_name' => 'Dienst'.Str::random(4), 'status' => 'member', 'user_id' => $u->id]);
        $this->assertFalse(RotaAccess::involved($u));

        $group = (string) Str::uuid7();
        DB::table('people_groups')->insert(['id' => $group, 'name' => 'Technik '.Str::random(4), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $duty = (string) Str::uuid7();
        DB::table('rota_duties')->insert(['id' => $duty, 'name' => 'Ton', 'sort_order' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('rota_duty_groups')->insert(['duty_id' => $duty, 'group_id' => $group]);
        DB::table('people_group_members')->insert(['group_id' => $group, 'person_id' => $p->id, 'role' => 'member', 'created_at' => now(), 'updated_at' => now()]);
        RotaAccess::flush();

        $this->assertTrue(RotaAccess::involved($u));
        $this->actingAs($u)->get('/')->assertOk()->assertSee(self::ROTA);
    }

    public function test_eine_kachel_pro_menue_abschnitt(): void
    {
        $item = fn (string $id, string $section, string $level = 'staff') => ['id' => $id, 'label' => ucfirst($id), 'level' => $level, 'section' => $section, 'tabs' => [['label' => 'Seite', 'url' => '/'.$id]]];
        CustomMenu::save([$item('ptbeamer', 'pt-infra'), $item('ptaudio', 'pt-infra'), $item('ptkarten', 'pt-evang'), $item('ptlose', ''), $item('ptleitung', 'pt-leitung', 'leadership')],
            [['id' => 'pt-infra', 'label' => 'PtInfrastruktur'], ['id' => 'pt-evang', 'label' => 'PtEvangelisation'], ['id' => 'pt-leitung', 'label' => 'PtLeitung']]);

        $res = $this->actingAs($this->user('staff'))->get('/')->assertOk();
        $cards = collect($res->viewData('cards'))->keyBy(1);
        $this->assertSame(['Ptbeamer', 'Ptaudio'], array_column($cards['PtInfrastruktur'][7], 2));
        $this->assertNull($cards['PtInfrastruktur'][3]);   // mehrere Einträge: nur die Links führen weiter
        $this->assertSame(route('links.show', 'ptkarten'), $cards['PtEvangelisation'][3]);
        $this->assertContains('Ptlose', array_column($cards['Weitere Apps'][7], 2));
        $this->assertFalse($cards->has('Ptbeamer'));
        $this->assertFalse($cards->has('PtLeitung'));   // nichts darin sichtbar: keine Kachel
        $res->assertDontSee('aria-label="PtInfrastruktur öffnen"', false)->assertSee('aria-label="PtEvangelisation öffnen"', false);

        $member = collect($this->actingAs($this->user('member'))->get('/')->assertOk()->viewData('cards'))->keyBy(1);
        $this->assertFalse($member->has('PtInfrastruktur'));
    }

    public function test_angestellte_sehen_personen_gruppen_und_dienstplan(): void
    {
        $u = $this->user('employee');
        $this->actingAs($u)->get('/')->assertOk()->assertSee(self::PEOPLE)->assertSee(self::GROUPS)->assertSee(self::ROTA);
    }
}
