<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\AccessFile;
use App\Modules\Access\AccessGroups;
use App\Support\LevelMatrix;
use App\Support\Permissions;
use App\Support\SmallGroupLeaderGroup;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Schliessgruppen: Berechtigung von Gruppen und Teams, Zuordnungsdatei. Mit der Migration zusammen: KoolMigrationKeepTest. */
class AccessGroupsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        LevelMatrix::normalize();
        Permissions::flush();
        DB::table('access_groups')->delete();
    }

    private function user(string $tier, string $level): User
    {
        return User::create(['username' => 'acc-'.Str::random(8), 'name' => 'Acc '.Str::random(4), 'tier' => $tier, 'level' => $level]);
    }

    private function group(string $name, array $values = []): string
    {
        $id = (string) Str::uuid7();
        DB::table('people_groups')->insert($values + ['id' => $id, 'name' => $name, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function member(string $group, string $first, array $values = []): string
    {
        $id = (string) Str::uuid7();
        DB::table('people_persons')->insert($values + ['id' => $id, 'first_name' => $first, 'last_name' => 'Test', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('people_group_members')->insert(['group_id' => $group, 'person_id' => $id]);

        return $id;
    }

    /** @return list<string> */
    private function names(string $access): array
    {
        return AccessGroups::people($access)->pluck('first_name')->sort()->values()->all();
    }

    public function test_reads_csv_and_powershell_in_common_encodings(): void
    {
        $want = [['Türen-Team', '10_Türen'], ["Chor's", '20_Chor']];
        $csv = "Team;Schliessgruppe\r\nTüren-Team;10_Türen\r\n\r\n# Kommentar\r\nChor's;\"20_Chor\"\r\nTüren-Team;10_Türen\r\n";
        $ps = "# Mapping\n\$teams = @{}\n\$secret = \"geheim\"\n\$teams[\"Türen-Team\"] = \"10_Türen\"\n  \$teams[\"Chor's\"] = \"20_Chor\" # Rest\n";
        foreach ([$csv, "\xEF\xBB\xBF".$csv, mb_convert_encoding($csv, 'Windows-1252', 'UTF-8'), str_replace(';', ',', $csv), $ps, "\xFF\xFE".mb_convert_encoding($ps, 'UTF-16LE', 'UTF-8')] as $i => $text) {
            $this->assertSame(['rows' => $want, 'bad' => []], AccessFile::parse($text), "Form {$i}");
        }
        $this->assertSame([2], AccessFile::parse("A;1\nnur ein Wert\n")['bad']);
        $this->assertCount(5, AccessFile::parse((string) file_get_contents(resource_path('examples/schliessgruppen.csv')))['rows']);
    }

    public function test_file_creates_groups_links_teams_and_keeps_changes_by_hand(): void
    {
        $x = Str::random(6);
        $team = $this->group("Tür Team {$x}", ['is_team' => true]);
        $this->group("Doppelt {$x}");
        $this->group("Doppelt {$x}");
        $this->group("Beides {$x}");
        $both = $this->group("Beides {$x}", ['is_team' => true]);
        $csv = "Tür-Team {$x};A_{$x}\nTür-Team {$x};B_{$x}\nBeides {$x};A_{$x}\nDoppelt {$x};B_{$x}\nSpäter {$x};B_{$x}\n";
        $upload = fn (string $c) => $this->post('/admin/access-groups/file', ['file' => UploadedFile::fake()->createWithContent('zuordnung.csv', $c)]);
        $this->actingAs($this->user('admin', 'leadership'));

        $upload($csv)->assertSessionHasNoErrors()->assertSessionHas('accessFile', ['created' => 2, 'linked' => 3, 'known' => 0, 'open' => 2]);
        $id = fn (string $n) => DB::table('access_groups')->where('name', "{$n}_{$x}")->value('id');
        $this->assertEqualsCanonicalizing([$team, $both], AccessGroups::grants(['access_group_id' => $id('A')])->pluck('group_id')->all());
        $this->assertSame(2, AccessGroups::openCount());
        $this->get('/admin/access-groups')->assertOk()->assertSee("A_{$x}")->assertSee('zuordnung.csv')->assertSee('2 Berechtigungen im Schliesssystem ohne passende Gruppe');

        // Von Hand entfernt: kommt beim nächsten Abgleich nicht zurück; die später angelegte Gruppe wird gefunden
        $this->delete('/admin/access-groups/grants/'.DB::table('access_group_grants')->where(['access_group_id' => $id('A'), 'group_id' => $team])->value('id'))->assertRedirect();
        $later = $this->group("Später {$x}");
        $this->assertSame(['linked' => 1, 'open' => 1], AccessGroups::resolve());
        $this->assertSame([$both], AccessGroups::grants(['access_group_id' => $id('A')])->pluck('group_id')->all());
        $this->assertEqualsCanonicalizing([$team, $later, null], AccessGroups::grants(['access_group_id' => $id('B')])->pluck('group_id')->all());

        // Mehrdeutig: von Hand zuweisen
        $open = DB::table('access_group_grants')->whereNull('group_id')->value('id');
        $this->post("/admin/access-groups/grants/{$open}", ['group_id' => $both])->assertSessionHasNoErrors();
        $this->assertSame(0, AccessGroups::openCount());

        // Neue Datei ersetzt Wartendes, Bestehendes bleibt; unlesbare Dateien ändern nichts
        $upload("Fehlt {$x};A_{$x}\n")->assertSessionHasNoErrors();
        $upload("Fehlt auch {$x};A_{$x}\n")->assertSessionHasNoErrors();
        $this->assertSame(["Fehlt auch {$x}"], DB::table('access_group_grants')->whereNull('group_id')->pluck('group_name')->all());
        $before = DB::table('access_group_grants')->count();
        $upload("Fehlt;A\nkaputt\n")->assertSessionHasErrors('file');
        $upload('')->assertSessionHasErrors('file');
        $this->assertSame($before, DB::table('access_group_grants')->count());
    }

    public function test_kool_name_of_small_group_leaders(): void
    {
        DB::table('people_groups')->where('purpose', SmallGroupLeaderGroup::PURPOSE)->update(['purpose' => null]);
        $g = $this->group(SmallGroupLeaderGroup::NAME, ['purpose' => SmallGroupLeaderGroup::PURPOSE]);
        AccessGroups::importFile([['HK-Leiter', 'KG_Test']], 'x.csv');
        $this->assertSame($g, AccessGroups::grants(['access_group_id' => DB::table('access_groups')->where('name', 'KG_Test')->value('id')])->first()->group_id);
    }

    public function test_people_follow_membership_subgroups_and_status(): void
    {
        $top = $this->group('Acc Oben');
        $sub = $this->group('Acc Unten', ['parent_id' => $top]);
        $off = $this->group('Acc Inaktiv', ['parent_id' => $top, 'is_active' => false]);
        $anna = $this->member($top, 'Anna');
        $this->member($sub, 'Beat');
        $this->member($off, 'Carla');
        $this->member($top, 'Dora', ['deleted_at' => now()]);
        $this->member($top, 'Emil', ['status' => 'former']);
        DB::table('people_group_members')->insert(['group_id' => $sub, 'person_id' => $anna]);
        $access = AccessGroups::create('Acc Tür');
        $this->actingAs($this->user('admin', 'leadership'));

        $this->post('/admin/access-groups/grants', ['access_group_id' => $access, 'group_id' => $top])->assertSessionHasNoErrors();
        $this->assertSame(['Anna'], $this->names($access));
        $this->post('/admin/access-groups/grants', ['access_group_id' => $access, 'group_id' => $top, 'include_subgroups' => 1]);
        $this->assertSame(['Anna', 'Beat'], $this->names($access));
        $this->assertSame(1, DB::table('access_group_grants')->where('access_group_id', $access)->count());
        $this->get("/admin/access-groups/{$access}")->assertOk()->assertSee('Anna Test')->assertSee('2 Personen berechtigt');
        $this->get("/people/groups/{$top}")->assertOk()->assertSee('Acc Tür')->assertSee('mit Untergruppen');

        // Austritt aus dem Team wirkt sofort, die gelöschte Gruppe nimmt ihre Berechtigung mit
        DB::table('people_group_members')->where('person_id', $anna)->delete();
        $this->assertSame(['Beat'], $this->names($access));
        $this->delete("/people/groups/{$top}")->assertRedirect();
        $this->assertSame(0, DB::table('access_group_grants')->where('access_group_id', $access)->count());

        $this->post('/admin/access-groups', ['name' => 'Acc Tür'])->assertSessionHasErrors('name');
        $this->put("/admin/access-groups/{$access}", ['name' => 'Acc Tor', 'description' => 'Hof'])->assertSessionHasNoErrors();
        $this->delete("/admin/access-groups/{$access}")->assertRedirect('/admin/access-groups');
        $this->assertDatabaseMissing('access_groups', ['id' => $access]);
    }

    public function test_only_with_the_right(): void
    {
        $access = AccessGroups::create('Acc Tresor');
        $group = $this->group('Acc Team');
        AccessGroups::grant($access, (object) ['id' => $group, 'name' => 'Acc Team']);
        $this->member($group, 'Geheim');
        $grant = DB::table('access_group_grants')->where('access_group_id', $access)->value('id');
        foreach ([$this->user('community', 'member'), $this->user('staff', 'staff')] as $u) {
            $this->actingAs($u);
            $this->get('/admin/access-groups')->assertForbidden();
            $this->get("/admin/access-groups/{$access}")->assertForbidden();
            $this->get('/admin/access-groups/export')->assertForbidden();
            $this->post('/admin/access-groups/grants', ['access_group_id' => $access, 'group_id' => $group])->assertForbidden();
            $this->delete("/admin/access-groups/grants/{$grant}")->assertForbidden();
            $this->post('/admin/access-groups/file')->assertForbidden();
        }
        // Gemeindeleitung: nur ansehen
        DB::table('core_level_grants')->whereIn('key', ['menu.admin.access-groups', 'people.read'])->delete();
        DB::table('core_level_grants')->insert(['key' => 'menu.admin.access-groups', 'level' => 'leadership']);
        Permissions::flush();
        $this->actingAs($this->user('staff', 'leadership'));
        $this->get("/admin/access-groups/{$access}")->assertOk()->assertSee('Nur ansehen')->assertDontSee('Geheim Test');
        $this->delete("/admin/access-groups/grants/{$grant}")->assertForbidden();
        $this->put("/admin/access-groups/{$access}", ['name' => 'Nein'])->assertForbidden();
    }
}
