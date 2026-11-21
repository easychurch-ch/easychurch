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

    public function test_teams_and_small_groups_lists_by_flag(): void
    {
        $t = $this->group('ZTeam'.Str::random(4), null, ['is_team' => true]);
        $s = $this->group('ZKlein'.Str::random(4), null, ['is_small_group' => true]);
        $tn = DB::table('people_groups')->where('id', $t)->value('name');
        $sn = DB::table('people_groups')->where('id', $s)->value('name');
        $this->actingAs($this->admin());
        $this->get('/people/groups/teams?q='.$tn)->assertOk()->assertSee($tn);
        $this->get('/people/groups/teams?q='.$sn)->assertOk()->assertDontSee("/people/groups/$s\"", false);
        $this->get('/people/groups/small?q='.$sn)->assertOk()->assertSee($sn);
        $this->get('/people/groups/small/export?format=csv&q='.$sn)->assertOk();
        $this->post('/people/groups', ['name' => 'ZNeu'.Str::random(4), 'is_small_group' => 1])->assertRedirect();
        $this->assertSame(1, DB::table('people_groups')->where('name', 'like', 'ZNeu%')->where('is_small_group', true)->count());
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
        $this->get("/people/groups/$g")->assertOk()->assertSee('Leitung')->assertSee('Zum Leiter machen');
        $this->put("/people/groups/$g/members/$p", ['role' => 'leader'])->assertRedirect();
        $this->get("/people/groups/$g")->assertSee('Zum Mitglied machen');
        $this->put("/people/groups/$g/members/$p", ['role' => 'boss'])->assertSessionHasErrors('role');
    }
}
