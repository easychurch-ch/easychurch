<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\People\Models\Person;
use App\Support\AccessLevel;
use App\Support\FieldAccess;
use App\Support\LevelMatrix;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Master-Matrix: Rechte, Menüpunkte und Felder je Freischaltstufe; Rollen aus Gruppen, kumulativ. */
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

    private function grant(string $level, string ...$keys): void
    {
        foreach ($keys as $k) {
            DB::table('core_level_grants')->insertOrIgnore(['level' => $level, 'key' => $k]);
        }
        Permissions::flush();
    }

    public function test_recht_der_stufe_gilt_und_fehlt_ohne_eintrag(): void
    {
        $u = $this->user('staff', 'leader');
        $this->assertFalse(Permissions::can($u, 'events.write'));
        $this->grant('leader', 'events.write');
        $this->assertTrue(Permissions::can($u, 'events.write'));
        $this->assertFalse(Permissions::can($this->user('staff', 'staff'), 'events.write'));
    }

    public function test_administrator_darf_alles_und_matrix_speichern_nur_er(): void
    {
        $admin = $this->user('admin', 'leadership');
        $this->assertTrue(Permissions::can($admin, 'menu.admin.users'));

        $this->actingAs($admin)->post('/admin/roles/matrix', ['grant' => ['leader' => ['events.write', 'field.people.person.company.write']]])->assertRedirect();
        $rows = DB::table('core_level_grants')->where('level', 'leader')->pluck('key')->all();
        $this->assertContains('events.write', $rows);
        $this->assertContains('field.people.person.company.read', $rows, 'Ändern schliesst Sehen ein');
        $this->assertNotContains('menu.people', $rows, 'nicht angehakt = entfernt');
        $this->assertNotNull(DB::table('core_audit_log')->where(['entity' => 'core_level_matrix', 'entity_id' => 'leader'])->first());

        $other = $this->user('staff', 'staff');
        $role = (string) Str::uuid7();
        DB::table('core_roles')->insert(['id' => $role, 'name' => 'R'.Str::random(5), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('core_role_permissions')->insert(['role_id' => $role, 'permission_key' => 'admin.roles']);
        DB::table('core_user_roles')->insert(['user_id' => $other->id, 'role_id' => $role]);
        Permissions::flush();
        $this->actingAs($other)->get('/admin/roles')->assertOk()->assertSee('Master-Matrix')->assertDontSee('Matrix speichern');
        $this->actingAs($other)->post('/admin/roles/matrix', ['grant' => ['staff' => ['events.write']]])->assertForbidden();
    }

    public function test_menuepunkt_wird_nach_matrix_ausgeblendet(): void
    {
        $u = $this->user('staff', 'staff');
        $this->grant('staff', 'people.read');
        $labelVisible = fn () => collect(\App\Support\Navigation::for($u)['main'])->pluck('key')->all();
        $this->assertContains('people', $labelVisible());
        DB::table('core_level_grants')->where(['level' => 'staff', 'key' => 'menu.people'])->delete();
        Permissions::flush();
        $this->assertNotContains('people', $labelVisible());
    }

    public function test_feld_aendern_wird_nach_matrix_erzwungen(): void
    {
        $u = $this->user('staff', 'staff');
        $this->assertTrue(FieldAccess::write('people.person', 'company', $u));    // Ausgangsstand
        $this->assertFalse(FieldAccess::read('people.person', 'birth_date', $u));  // sensibel: nicht ohne Freigabe
        DB::table('core_level_grants')->where(['level' => 'staff', 'key' => FieldAccess::key('people.person', 'company', 'write')])->delete();
        Permissions::flush();
        $this->assertTrue(FieldAccess::read('people.person', 'company', $u));
        $this->assertFalse(FieldAccess::write('people.person', 'company', $u));
        $this->grant('staff', FieldAccess::key('people.person', 'birth_date', 'read'));
        $this->assertTrue(FieldAccess::read('people.person', 'birth_date', $u));
        $this->assertFalse(FieldAccess::write('people.person', 'birth_date', $u));
    }

    public function test_rolle_aus_gruppe_wirkt_kumulativ(): void
    {
        $u = $this->user('community', 'member');
        $p = Person::create(['first_name' => 'Gina', 'last_name' => 'Gruppe', 'status' => 'member', 'user_id' => $u->id]);
        foreach (['staff' => 'events.write', 'leader' => 'rota.write'] as $level => $right) {
            $gid = (string) Str::uuid7();
            DB::table('people_groups')->insert(['id' => $gid, 'name' => 'G'.Str::random(5), 'grants_level' => $level, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('people_group_members')->insert(['group_id' => $gid, 'person_id' => $p->id, 'role' => 'member', 'created_at' => now(), 'updated_at' => now()]);
            $this->grant($level, $right);
        }
        $this->assertEqualsCanonicalizing(['visitor', 'staff', 'leader'], AccessLevel::held($u->id));
        $this->assertTrue(Permissions::can($u, 'events.write'));
        $this->assertTrue(Permissions::can($u, 'rota.write'));   // beide Rollen addieren sich
        AccessLevel::apply($u->refresh());
        $this->assertSame('leader', $u->refresh()->level);
        $this->assertSame('staff', $u->tier);
    }

    public function test_gruppe_erteilt_rolle_nur_durch_administrator_und_verteilt_sofort(): void
    {
        $u = $this->user('community', 'member');
        $p = Person::create(['first_name' => 'Hans', 'last_name' => 'Team', 'status' => 'member', 'user_id' => $u->id]);
        $gid = (string) Str::uuid7();
        DB::table('people_groups')->insert(['id' => $gid, 'name' => 'Leitung'.Str::random(4), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('people_group_members')->insert(['group_id' => $gid, 'person_id' => $p->id, 'role' => 'member', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($this->user('admin', 'leadership'))->put("/people/groups/{$gid}", ['name' => 'Leitung', 'grants_level' => 'employee', 'is_active' => 1])->assertRedirect();
        $this->assertSame('employee', DB::table('people_groups')->where('id', $gid)->value('grants_level'));
        $this->assertSame('employee', $u->refresh()->level);
        $this->assertSame('staff', $u->tier);

        // Nicht-Administrator: Wert bleibt unverändert
        $staff = $this->user('staff', 'staff');
        $this->grant('staff', 'people.groups');
        $this->actingAs($staff)->put("/people/groups/{$gid}", ['name' => 'Leitung', 'grants_level' => 'leadership', 'is_active' => 1]);
        $this->assertSame('employee', DB::table('people_groups')->where('id', $gid)->value('grants_level'));
    }

    public function test_ausgangsstand_enthaelt_menue_und_personenfelder(): void
    {
        $g = LevelMatrix::grants();
        $this->assertArrayHasKey('menu.events', $g['visitor']);
        $this->assertArrayNotHasKey('menu.people', $g['visitor']);
        $this->assertArrayHasKey('menu.people', $g['staff']);
        $this->assertArrayHasKey('field.people.person.company.write', $g['leadership']);
        $this->assertArrayNotHasKey('field.people.person.birth_date.read', $g['leadership']);
    }
}
