<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\People\Models\Person;
use App\Support\SmallGroupLeaderGroup;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Gruppe «Kleingruppen-Leiter»: Empfehlungen aufnehmen (+) und entfernen (−). */
class SmallGroupLeaderGroupTest extends TestCase
{
    use DatabaseTransactions;

    public function test_group_page_suggests_add_and_remove(): void
    {
        $u = new User;
        $u->forceFill(['username' => 'kg-'.Str::random(8), 'name' => 'Admin', 'tier' => 'admin', 'level' => 'leadership', 'email_verified_at' => now()])->save();
        $person = fn (string $first) => Person::create(['first_name' => $first, 'last_name' => 'Kg'.Str::random(5), 'status' => 'member'])->id;
        [$leads, $deputy, $idle, $boss, $already] = [$person('Lina'), $person('Dora'), $person('Ida'), $person('Bo'), $person('Alma')];

        $group = (string) Str::uuid7();
        DB::table('people_groups')->insert(['id' => $group, 'name' => 'Umbenannt', 'purpose' => SmallGroupLeaderGroup::PURPOSE, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([[$idle, 'member'], [$boss, 'leader'], [$already, 'member']] as [$p, $role]) {
            DB::table('people_group_members')->insert(['group_id' => $group, 'person_id' => $p, 'role' => $role, 'created_at' => now(), 'updated_at' => now()]);
        }
        $small = (string) Str::uuid7();
        DB::table('people_small_groups')->insert(['id' => $small, 'name' => 'HK '.Str::random(4), 'created_at' => now(), 'updated_at' => now()]);
        foreach ([[$leads, 'leader'], [$deputy, 'deputy'], [$already, 'leader']] as [$p, $role]) {
            DB::table('people_small_group_members')->insert(['small_group_id' => $small, 'person_id' => $p, 'role' => $role, 'created_at' => now(), 'updated_at' => now()]);
        }

        $s = SmallGroupLeaderGroup::suggestions($group);
        $this->assertContains($leads, $s['add']->pluck('id')->all());
        $this->assertContains($deputy, $s['add']->pluck('id')->all());
        $this->assertNotContains($already, $s['add']->pluck('id')->all());
        $this->assertSame([$idle], $s['remove'], 'die Leitung der Gruppe wird nie zum Entfernen empfohlen');

        $html = $this->actingAs($u)->get("/people/groups/$group")->assertOk()->getContent();
        $this->assertStringContainsString('chip-suggest', $html);
        $this->assertStringContainsString('sollte hier aufgenommen werden', $html);
        $this->assertStringContainsString('chip-minus', $html);

        $this->actingAs($u)->post("/people/groups/$group/members", ['person_id' => $leads, 'role' => 'member'])->assertRedirect();
        $this->assertDatabaseHas('people_group_members', ['group_id' => $group, 'person_id' => $leads, 'role' => 'member']);
        $this->assertNotContains($leads, SmallGroupLeaderGroup::suggestions($group)['add']->pluck('id')->all());
    }

    public function test_other_groups_have_no_suggestions(): void
    {
        $u = new User;
        $u->forceFill(['username' => 'kg-'.Str::random(8), 'name' => 'Admin', 'tier' => 'admin', 'level' => 'leadership', 'email_verified_at' => now()])->save();
        $group = (string) Str::uuid7();
        DB::table('people_groups')->insert(['id' => $group, 'name' => 'Andere', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($u)->get("/people/groups/$group")->assertOk()->assertDontSee('chip-suggest', false);
    }
}
