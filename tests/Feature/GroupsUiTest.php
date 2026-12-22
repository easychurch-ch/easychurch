<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Gruppen: Baum mit Drill-down, Teams/Kleingruppen als Listen, Gruppenfilter in der Personenliste (inkl. Untergruppen). */
class GroupsUiTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Permissions::flush();
    }

    private function group(string $name, ?string $parent = null, array $flags = []): string
    {
        $id = (string) Str::uuid7();
        DB::table('people_groups')->insert(['id' => $id, 'name' => $name, 'parent_id' => $parent, 'created_at' => now(), 'updated_at' => now()] + $flags);

        return $id;
    }

    private function person(string $last): string
    {
        $id = (string) Str::uuid7();
        DB::table('people_persons')->insert(['id' => $id, 'first_name' => 'P', 'last_name' => $last, 'status' => 'member', 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function admin(): User
    {
        return User::create(['username' => 'gu-'.Str::random(8), 'name' => 'Admin', 'tier' => 'admin']);
    }

    public function test_tree_drill_down_and_breadcrumb(): void
    {
        $root = $this->group('ZWurzel'.Str::random(4));
        $mid = $this->group('ZMitte'.Str::random(4), $root);
        $leaf = $this->group('ZBlatt'.Str::random(4), $mid);
        $name = fn ($id) => DB::table('people_groups')->where('id', $id)->value('name');
        $this->actingAs($this->admin());
        $this->get('/people/groups')->assertOk()->assertSee($name($root));
        $r = $this->get('/people/groups?parent='.$mid)->assertOk();
        $r->assertSee($name($leaf))->assertSee($name($root))->assertSee($name($mid));
        $this->get('/people/groups?parent=nicht-vorhanden')->assertOk();   // unbekannt → oberste Ebene
    }

    public function test_teams_list_shows_only_teams(): void
    {
        $t = $this->group('ZTeam'.Str::random(4), null, ['is_team' => true]);
        $o = $this->group('ZNormal'.Str::random(4));
        $tn = DB::table('people_groups')->where('id', $t)->value('name');
        $on = DB::table('people_groups')->where('id', $o)->value('name');
        $this->actingAs($this->admin());
        $this->get('/people/groups/teams?q='.$tn)->assertOk()->assertSee($tn);
        $this->get('/people/groups/teams?q='.$on)->assertOk()->assertDontSee("/people/groups/$o\"", false);
        $this->get('/people/groups/teams/export?format=csv&q='.$tn)->assertOk();
    }

    public function test_small_groups_are_their_own_type_not_nested_and_not_in_the_group_tree(): void
    {
        $this->actingAs($this->admin());
        $name = 'ZKlein'.Str::random(4);
        $this->post('/people/groups/small', ['name' => $name, 'type' => 'Hauskreis', 'weekday' => 'tuesday', 'meeting_time' => '19.30', 'rhythm' => 'weekly', 'location' => 'Waldau',
            'gender' => 'mixed', 'age_range' => '20-30', 'free_places' => 2, 'url' => 'https://example.org'])->assertRedirect();
        $g = DB::table('people_small_groups')->where('name', $name)->first();
        $this->assertNotNull($g);
        $this->assertSame('tuesday', $g->weekday);
        $this->assertSame(0, DB::table('people_groups')->where('name', $name)->count());   // nicht im Gruppenbaum

        // Liste ohne Spalte «Übergeordnet», dafür mit Wochentag
        $html = $this->get('/people/groups/small?q='.$name)->assertOk()->assertSee($name)->assertSee('Dienstag')->getContent();
        $this->assertStringNotContainsString('Übergeordnet', $html);
        $this->get('/people/groups/small/export?format=csv&q='.$name)->assertOk();
        // Alle Gruppen zeigen sie nicht
        $this->get('/people/groups?q='.$name)->assertOk()->assertDontSee($name);
        $this->get('/people/groups/teams?q='.$name)->assertOk()->assertDontSee($g->id);

        // Detailseite: kein Feld «Übergeordnete Gruppe», Pflichtname, ungültige Werte
        $this->get('/people/groups/small/'.$g->id)->assertOk()->assertDontSee('Übergeordnete Gruppe')->assertSee('Wochentag');
        $this->put('/people/groups/small/'.$g->id, ['name' => ''])->assertSessionHasErrors('name');
        $this->put('/people/groups/small/'.$g->id, ['name' => $name, 'weekday' => 'someday'])->assertSessionHasErrors('weekday');
        $this->put('/people/groups/small/'.$g->id, ['name' => $name, 'url' => 'javascript:alert(1)'])->assertSessionHasErrors('url');
        $this->put('/people/groups/small/'.$g->id, ['name' => $name.'x', 'weekday' => 'friday'])->assertRedirect();
        $this->assertSame('friday', DB::table('people_small_groups')->where('id', $g->id)->value('weekday'));
    }

    public function test_small_group_members_roles_and_people_filter(): void
    {
        $this->actingAs($this->admin());
        $name = 'ZKM'.Str::random(4);
        $id = (string) Str::uuid7();
        DB::table('people_small_groups')->insert(['id' => $id, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        $p1 = (string) Str::uuid7();
        $p2 = (string) Str::uuid7();
        foreach ([$p1 => 'Kira', $p2 => 'Lars'] as $pid => $fn) {
            DB::table('people_persons')->insert(['id' => $pid, 'first_name' => $fn.Str::random(3), 'last_name' => 'Kleinmitglied', 'status' => 'member', 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->post("/people/groups/small/$id/members", ['person_id' => $p1, 'role' => 'leader'])->assertRedirect();
        $this->post("/people/groups/small/$id/members", ['person_id' => $p2])->assertRedirect();
        $this->put("/people/groups/small/$id/members/$p2", ['role' => 'deputy'])->assertRedirect();
        $this->assertSame('deputy', DB::table('people_small_group_members')->where(['small_group_id' => $id, 'person_id' => $p2])->value('role'));
        $this->get("/people/groups/small/$id")->assertOk()->assertSee('Leitung')->assertSee('Kleinmitglied');

        // Personenliste: Filter über die Kleingruppe (ID) und über den Namen
        $this->get('/people?f[groups]='.$id)->assertOk()->assertSee($p1.'', false)->assertSee('Kleinmitglied');
        $this->get('/people?f[groups]='.$name)->assertOk()->assertSee('Kleinmitglied');
        // Rechte Leiste der Personenliste kennt die Kleingruppe
        $this->get('/people')->assertOk()->assertSee($name);

        $this->delete("/people/groups/small/$id/members/$p1")->assertRedirect();
        $this->assertSame(1, DB::table('people_small_group_members')->where('small_group_id', $id)->count());
        $this->delete("/people/groups/small/$id")->assertRedirect(route('people.groups.small'));
        $this->assertSame(0, DB::table('people_small_group_members')->where('small_group_id', $id)->count());   // Mitglieder fallen mit der Gruppe weg, Personen bleiben
        $this->assertNotNull(DB::table('people_persons')->where('id', $p1)->first());
    }

    public function test_small_groups_need_the_groups_permission_to_change(): void
    {
        $name = 'ZKP'.Str::random(4);
        $u = User::create(['username' => 'sg-'.Str::random(6), 'name' => 'Nur Lesen', 'tier' => 'staff']);
        $role = (string) Str::uuid7();
        DB::table('core_roles')->insert(['id' => $role, 'name' => 'R '.Str::random(5), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('core_role_permissions')->insert(['role_id' => $role, 'permission_key' => 'people.read']);
        DB::table('core_user_roles')->insert(['user_id' => $u->id, 'role_id' => $role]);
        Permissions::flush();
        $this->actingAs($u)->get('/people/groups/small')->assertOk();
        $this->post('/people/groups/small', ['name' => $name])->assertForbidden();
        $this->assertSame(0, DB::table('people_small_groups')->where('name', $name)->count());
    }
    public function test_people_filter_by_group_includes_subgroups(): void
    {
        $top = $this->group('ZTop'.Str::random(4));
        $sub = $this->group('ZSub'.Str::random(4), $top);
        $other = $this->group('ZAnd'.Str::random(4));
        $inSub = 'Zimmer'.Str::random(5);
        $inOther = 'Zorn'.Str::random(5);
        DB::table('people_group_members')->insert([
            ['group_id' => $sub, 'person_id' => $this->person($inSub), 'role' => 'member', 'created_at' => now(), 'updated_at' => now()],
            ['group_id' => $other, 'person_id' => $this->person($inOther), 'role' => 'member', 'created_at' => now(), 'updated_at' => now()],
        ]);
        $this->actingAs($this->admin());
        $this->get("/people?f[groups]=$top")->assertOk()->assertSee($inSub)->assertDontSee($inOther);
        $this->get("/people?f[groups]=$other")->assertOk()->assertSee($inOther)->assertDontSee($inSub);
        // Gruppenleiste zeigt die drei Bereiche
        $this->get('/people')->assertOk()->assertSee('Kleingruppen')->assertSee('Teams');
        // Textfilter über den Gruppennamen
        $name = DB::table('people_groups')->where('id', $sub)->value('name');
        $this->get('/people?f[groups]='.urlencode($name))->assertOk()->assertSee($inSub);
    }

    public function test_member_roles_leader_deputy_member(): void
    {
        $g = $this->group('ZRollen'.Str::random(4));
        $p = $this->person('Rolle'.Str::random(4));
        $this->actingAs($this->admin());
        $this->post("/people/groups/$g/members", ['person_id' => $p, 'role' => 'deputy'])->assertRedirect();
        $this->assertSame('deputy', DB::table('people_group_members')->where(['group_id' => $g, 'person_id' => $p])->value('role'));
        $this->get("/people/groups/$g")->assertOk()->assertSee('Gruppenleitung')->assertSee('Zum Leiter machen');
        $this->put("/people/groups/$g/members/$p", ['role' => 'leader'])->assertRedirect();
        $this->get("/people/groups/$g")->assertSee('Zum Mitglied machen');
        $this->put("/people/groups/$g/members/$p", ['role' => 'boss'])->assertSessionHasErrors('role');
    }
}
