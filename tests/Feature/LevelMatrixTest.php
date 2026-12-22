<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\People\Models\Person;
use App\Support\AccessLevel;
use App\Support\FieldAccess;
use App\Support\LevelMatrix;
use App\Support\Navigation;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Standardrollen-Matrix (vererbt nach rechts), Menüpunkte, Felder und Spezialrechte von Gruppen. */
class LevelMatrixTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Permissions::flush();
    }

    private function user(string $tier, string $level): User
    {
        $u = new User;
        $u->forceFill(['username' => 'mx-'.Str::random(8), 'name' => 'Mx', 'tier' => $tier, 'level' => $level, 'email_verified_at' => now()])->save();

        return $u;
    }

    /** Recht bei einer Stufe setzen (gilt dort und rechts davon). */
    private function grant(string $level, string ...$keys): void
    {
        foreach ($keys as $k) {
            DB::table('core_level_grants')->where('key', $k)->delete();
            DB::table('core_level_grants')->insert(['level' => $level, 'key' => $k]);
        }
        Permissions::flush();
    }

    private function roleGroup(?string $base, array $extra = []): array
    {
        $gid = (string) Str::uuid7();
        DB::table('people_groups')->insert(['id' => $gid, 'name' => 'Rolle '.Str::random(5), 'is_role' => true, 'grants_level' => $base, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($extra as $k) {
            DB::table('people_group_grants')->insert(['group_id' => $gid, 'key' => $k]);
        }

        return [$gid];
    }

    private function member(string $gid, User $u): Person
    {
        $p = Person::firstWhere('user_id', $u->id) ?? Person::create(['first_name' => 'Mia', 'last_name' => 'Rolle'.Str::random(4), 'status' => 'member', 'user_id' => $u->id]);
        DB::table('people_group_members')->insert(['group_id' => $gid, 'person_id' => $p->id, 'role' => 'member', 'created_at' => now(), 'updated_at' => now()]);
        Permissions::flush();

        return $p;
    }

    public function test_recht_wird_nach_rechts_vererbt(): void
    {
        $this->grant('leader', 'events.write');
        $this->assertFalse(Permissions::can($this->user('staff', 'member'), 'events.write'));
        $this->assertFalse(Permissions::can($this->user('staff', 'staff'), 'events.write'));
        $this->assertTrue(Permissions::can($this->user('staff', 'leader'), 'events.write'));
        $this->assertTrue(Permissions::can($this->user('staff', 'employee'), 'events.write'));
        $this->assertTrue(Permissions::can($this->user('staff', 'leadership'), 'events.write'));
    }

    public function test_administrator_speichert_matrix_nur_er_und_vererbung_wird_normalisiert(): void
    {
        $admin = $this->user('admin', 'leadership');
        $this->assertTrue(Permissions::can($admin, 'menu.admin.users'));

        // Mitglied und (redundant) Leiter angehakt: gespeichert wird nur Mitglied
        $this->actingAs($admin)->post('/admin/roles/matrix', ['grant' => ['member' => ['events.write'], 'leader' => ['events.write', 'field.people.person.company.write']]])->assertRedirect();
        $this->assertSame(['member'], DB::table('core_level_grants')->where('key', 'events.write')->pluck('level')->all());
        $this->assertSame('leader', LevelMatrix::lowest()['field.people.person.company.write']);
        $this->assertSame('leader', LevelMatrix::lowest()['field.people.person.company.read'], 'Ändern schliesst Sehen ein');
        $this->assertArrayNotHasKey('menu.people', LevelMatrix::lowest(), 'nicht angehakt = entfernt');
        $this->assertNotNull(DB::table('core_audit_log')->where(['entity' => 'core_level_matrix', 'entity_id' => 'employee'])->first(), 'Änderung auch bei vererbten Stufen protokolliert');
        $this->assertTrue(Permissions::can($this->user('staff', 'leadership'), 'events.write'));

        $other = $this->user('staff', 'staff');
        $role = (string) Str::uuid7();
        DB::table('core_roles')->insert(['id' => $role, 'name' => 'R'.Str::random(5), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('core_role_permissions')->insert(['role_id' => $role, 'permission_key' => 'admin.roles']);
        DB::table('core_user_roles')->insert(['user_id' => $other->id, 'role_id' => $role]);
        Permissions::flush();
        $this->actingAs($other)->get('/admin/roles')->assertOk()->assertSee('Standardrollen')->assertSee('Spezialrechte')->assertDontSee('Matrix speichern');
        $this->actingAs($other)->post('/admin/roles/matrix', ['grant' => ['staff' => ['events.write']]])->assertForbidden();
    }

    public function test_matrix_ist_nach_themen_gegliedert_schwach_oben_sensibel_unten(): void
    {
        $t = LevelMatrix::catalog();
        $this->assertSame(array_keys(LevelMatrix::THEMES), array_keys($t));
        $people = array_column($t['people']['rows'], 'sensitive', 'key');
        $keys = array_keys($people);
        $this->assertLessThan(array_search('people.fields.sensitive', $keys, true), array_search('people.read', $keys, true));
        $this->assertLessThan(array_search('people.import', $keys, true), array_search('people.write', $keys, true));
        $firstSensitive = array_search(true, array_values($people), true);
        $this->assertSame([], array_filter(array_slice(array_values($people), $firstSensitive), fn ($s) => ! $s), 'unterhalb des ersten sensiblen Rechts nur noch sensible');
        $this->assertContains('admin.system', array_column($t['system']['rows'], 'key'));
        $this->assertContains('admin.users', array_column($t['management']['rows'], 'key'));
        $this->assertContains('menu.people', array_column($t['people']['rows'], 'key'));
        $this->assertContains('menu.admin.users', array_column($t['management']['rows'], 'key'));
        $this->assertContains('menu.admin.settings', array_column($t['system']['rows'], 'key'));
        $this->assertSame(['menu.keys', 'menu.admin.resources', 'menu.admin.units', 'menu.admin.material', 'menu.admin.access-groups', 'menu.admin.keys', 'reservations.resources', 'keys.view', 'keys.assign'], array_column($t['infrastructure']['rows'], 'key'));
        $this->assertSame('leadership', LevelMatrix::menuDefaultLevel('menu.admin.resources'), 'ansehen wie die Systemadministration');
    }

    public function test_menuepunkt_wird_nach_matrix_ausgeblendet(): void
    {
        $u = $this->user('staff', 'staff');
        $this->grant('staff', 'people.read');
        $visible = fn () => collect(Navigation::for($u)['main'])->pluck('key')->all();
        $this->assertContains('people', $visible());
        DB::table('core_level_grants')->where('key', 'menu.people')->delete();
        Permissions::flush();
        $this->assertNotContains('people', $visible());
    }

    public function test_feld_aendern_wird_nach_matrix_erzwungen(): void
    {
        $u = $this->user('staff', 'staff');
        $this->assertTrue(FieldAccess::write('people.person', 'company', $u));    // Ausgangsstand
        $this->assertFalse(FieldAccess::read('people.person', 'birth_date', $u));  // sensibel: nicht ohne Freigabe
        DB::table('core_level_grants')->where('key', FieldAccess::key('people.person', 'company', 'write'))->delete();
        Permissions::flush();
        $this->assertTrue(FieldAccess::read('people.person', 'company', $u));
        $this->assertFalse(FieldAccess::write('people.person', 'company', $u));
        $this->grant('staff', FieldAccess::key('people.person', 'birth_date', 'read'));
        $this->assertTrue(FieldAccess::read('people.person', 'birth_date', $u));
        $this->assertFalse(FieldAccess::write('people.person', 'birth_date', $u));
    }

    public function test_spezialrechte_basisrolle_vererbt_zusatzrechte_kommen_dazu(): void
    {
        $this->grant('member', 'people.read');
        $u = $this->user('community', 'visitor');
        $other = $this->user('community', 'visitor');
        [$a] = $this->roleGroup('member', ['rota.write']);
        [$b] = $this->roleGroup(null, ['events.write']);
        $this->member($a, $u);
        $this->member($b, $u);
        $this->assertTrue(Permissions::can($u, 'people.read'), 'von der Basisrolle geerbt');
        $this->assertTrue(Permissions::can($u, 'rota.write'), 'Zusatzrecht der ersten Gruppe');
        $this->assertTrue(Permissions::can($u, 'events.write'), 'Zusatzrecht der zweiten Gruppe – addiert');
        $this->assertFalse(Permissions::can($other, 'rota.write'));
        $this->assertFalse(Permissions::can($other, 'people.read'));
        AccessLevel::apply($u->refresh());
        $this->assertSame('member', $u->refresh()->level);
        // Inaktive Gruppe: nichts mehr
        DB::table('people_groups')->where('id', $a)->update(['is_active' => false]);
        Permissions::flush();
        $this->assertFalse(Permissions::can($u, 'rota.write'));
    }

    public function test_spezialrechte_speichern_nur_administrator_und_ohne_doppelte_geerbte(): void
    {
        $this->grant('member', 'people.read');
        [$g] = $this->roleGroup(null);
        $admin = $this->user('admin', 'leadership');
        $this->actingAs($admin)->put("/admin/roles/special/{$g}", ['base' => 'staff', 'keys' => ['people.read', 'rota.write', 'bogus.key']])->assertRedirect();
        $this->assertSame('staff', DB::table('people_groups')->where('id', $g)->value('grants_level'));
        $this->assertSame(['rota.write'], DB::table('people_group_grants')->where('group_id', $g)->pluck('key')->all(), 'Geerbtes und Ungültiges werden nicht gespeichert');
        $this->assertNotNull(DB::table('core_audit_log')->where(['entity' => 'people_group', 'entity_id' => $g, 'action' => 'rights_updated'])->first());

        $this->actingAs($admin)->get('/admin/roles?tab=special')->assertOk()->assertSee('geerbt')->assertSee('zusätzlich');
        $staff = $this->user('staff', 'staff');
        $this->grant('staff', 'admin.roles');
        $this->actingAs($staff)->put("/admin/roles/special/{$g}", ['base' => 'leader', 'keys' => []])->assertForbidden();

        // als Rolle markieren und wieder entfernen
        $plain = (string) Str::uuid7();
        DB::table('people_groups')->insert(['id' => $plain, 'name' => 'Plain'.Str::random(4), 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($admin)->post('/admin/roles/special', ['group_id' => $plain])->assertRedirect();
        $this->assertSame(1, (int) DB::table('people_groups')->where('id', $plain)->value('is_role'));
        $this->actingAs($admin)->delete("/admin/roles/special/{$plain}")->assertRedirect();
        $this->assertSame(0, (int) DB::table('people_groups')->where('id', $plain)->value('is_role'));
    }

    public function test_gruppenformular_markiert_rolle_nur_durch_administrator(): void
    {
        $u = $this->user('community', 'member');
        $p = Person::create(['first_name' => 'Hans', 'last_name' => 'Team', 'status' => 'member', 'user_id' => $u->id]);
        $gid = (string) Str::uuid7();
        DB::table('people_groups')->insert(['id' => $gid, 'name' => 'Leitung'.Str::random(4), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('people_group_members')->insert(['group_id' => $gid, 'person_id' => $p->id, 'role' => 'member', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($this->user('admin', 'leadership'))->put("/people/groups/{$gid}/advanced", ['is_role' => 1, 'grants_level' => 'employee'])->assertRedirect();
        $this->assertSame(1, (int) DB::table('people_groups')->where('id', $gid)->value('is_role'));
        $this->assertSame('employee', $u->refresh()->level);
        $this->assertSame('staff', $u->tier);

        $staff = $this->user('staff', 'staff');
        $this->grant('staff', 'people.groups');
        $this->grant('staff', 'people.read');
        // Angestellte ändern nichts selbst, sie wünschen nur; die Systemadministration gibt frei oder lehnt ab
        $this->actingAs($staff)->put("/people/groups/{$gid}/advanced", ['is_role' => 0, 'is_team' => 1, 'grants_level' => 'leadership'])->assertRedirect();
        $this->assertSame('employee', DB::table('people_groups')->where('id', $gid)->value('grants_level'));
        $this->assertSame(1, (int) DB::table('people_groups')->where('id', $gid)->value('is_role'));
        $this->assertSame(0, (int) DB::table('people_groups')->where('id', $gid)->value('is_team'));
        $req = DB::table('people_group_change_requests')->where(['group_id' => $gid, 'status' => 'pending'])->first();
        $this->assertNotNull($req);
        $this->post("/people/groups/changes/{$req->id}/approve")->assertForbidden();   // freigeben darf nur die Systemadministration

        $admin = $this->user('admin', 'leadership');
        $this->actingAs($admin)->get('/people/groups/changes')->assertOk()->assertSee('Leitung');
        $this->post("/people/groups/changes/{$req->id}/approve")->assertRedirect();
        $this->assertSame(0, (int) DB::table('people_groups')->where('id', $gid)->value('is_role'));
        $this->assertSame(1, (int) DB::table('people_groups')->where('id', $gid)->value('is_team'));
        $this->assertSame('approved', DB::table('people_group_change_requests')->where('id', $req->id)->value('status'));

        // Ablehnen lässt alles, wie es ist
        $this->actingAs($staff)->put("/people/groups/{$gid}/advanced", ['is_role' => 1, 'grants_level' => 'leader']);
        $req2 = DB::table('people_group_change_requests')->where(['group_id' => $gid, 'status' => 'pending'])->first();
        $this->actingAs($admin)->post("/people/groups/changes/{$req2->id}/reject")->assertRedirect();
        $this->assertSame(0, (int) DB::table('people_groups')->where('id', $gid)->value('is_role'));
        $this->actingAs($staff)->get("/people/groups/{$gid}")->assertOk()->assertSee('Erweitert')->assertSee('Änderung wünschen');
    }

    public function test_ausgangsstand(): void
    {
        $l = LevelMatrix::lowest();
        $this->assertSame('visitor', $l['menu.events']);
        $this->assertSame('member', $l['menu.people']);
        $this->assertSame('staff', $l['field.people.person.company.write']);
        $this->assertArrayNotHasKey('field.people.person.birth_date.read', $l);
        $this->assertSame(count($l), DB::table('core_level_grants')->count(), 'je Schlüssel nur eine Zeile');
    }
    public function test_schreibrechte_ab_angestellte_leserechte_ab_gemeindeleitung(): void
    {
        $d = collect(LevelMatrix::defaults())->pluck('level', 'key');
        foreach (['people.write', 'people.groups', 'events.write', 'rota.write', 'people.groups.approve', 'people.import', 'admin.users', 'reservations.manage'] as $k) {
            $this->assertSame('employee', $d[$k], $k);
        }
        foreach (['people.read', 'people.fields.sensitive', 'admin.audit', 'menu.admin.system', 'menu.admin.roles'] as $k) {
            $this->assertSame('leadership', $d[$k], $k);
        }
        foreach (['people.directory.address', 'people.directory.phone', 'people.contact.request', 'rota.names'] as $k) {
            $this->assertSame('staff', $d[$k], $k);
        }
        $this->assertSame(['visitor', 'member', 'staff', 'leader', 'leadership', 'employee'], LevelMatrix::levels());
    }
}
