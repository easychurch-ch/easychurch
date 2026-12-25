<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Help;
use App\Support\LevelMatrix;
use App\Support\Navigation;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Administration → Infrastruktur: eigener Abschnitt mit eigenem Recht, einem Team über Spezialrechte zuteilbar. */
class InfrastructureTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        LevelMatrix::normalize();
        Permissions::flush();
    }

    private function user(string $tier, string $level): User
    {
        return User::create(['username' => 'infra-'.Str::random(8), 'name' => 'Infra '.Str::random(4), 'tier' => $tier, 'level' => $level]);
    }

    /** Mitglied (Stufe «Mitglied») in einem Team, das nur das Recht für die Infrastruktur hat. */
    private function teamMember(): User
    {
        $u = $this->user('community', 'member');
        $person = (string) Str::uuid7();
        $group = (string) Str::uuid7();
        DB::table('people_persons')->insert(['id' => $person, 'first_name' => 'Infra', 'last_name' => 'Team', 'user_id' => $u->id, 'level' => 'member', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('people_groups')->insert(['id' => $group, 'name' => 'Team Infrastruktur '.Str::random(4), 'is_team' => true, 'is_role' => true, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('people_group_members')->insert(['group_id' => $group, 'person_id' => $person]);
        LevelMatrix::saveGroup($group, null, ['reservations.resources']);

        return $u->fresh();
    }

    private function owner(): string
    {
        $id = (string) Str::uuid7();
        DB::table('people_persons')->insert(['id' => $id, 'first_name' => 'Haus', 'last_name' => 'Wart', 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    public function test_section_sits_between_management_and_system(): void
    {
        $admin = $this->user('admin', 'leadership');
        $this->actingAs($admin)->get('/admin/resources')->assertOk()->assertDontSee('section-tabs')
            ->assertSeeInOrder(['<div class="panel-group">Verwaltung</div>', '<div class="panel-group">Infrastruktur</div>', '<span>Räume</span>', '<span>Material</span>', '<div class="panel-group">Systemadministration</div>'], false);
        $nav = Navigation::for($admin);
        $this->assertSame([route('admin.resources'), route('admin.units'), route('admin.material'), route('admin.keys'), route('admin.access-groups')], array_column($nav['infrastructure'], 'url'));
        $this->assertSame([false, false, false, false, true], array_column($nav['infrastructure'], 'indent'));
        $this->assertTrue($nav['infrastructure'][0]['active']);
    }

    public function test_team_with_the_right_sees_and_manages_only_infrastructure(): void
    {
        $u = $this->teamMember();
        $this->assertSame('community', $u->tier);
        $this->actingAs($u)->get('/admin/resources')->assertOk()->assertDontSee('Nur ansehen')
            ->assertSee('<div class="panel-group">Infrastruktur</div>', false)->assertDontSee('<div class="panel-group">Systemadministration</div>', false);
        $nav = Navigation::for($u);
        $this->assertSame([5, [], []], [count($nav['infrastructure']), $nav['management'], $nav['system']]);
        $this->assertContains('Infrastruktur', array_column(Navigation::mobile($nav)['groups'], 'label'));

        $name = 'Infra-Raum '.Str::random(5);
        $this->post('/admin/resources', ['name' => $name, 'color' => '#00aa00', 'owner_type' => 'person', 'person_id' => $this->owner()])->assertSessionHasNoErrors();
        $id = DB::table('reservations_rooms')->where('name', $name)->value('id');
        $this->assertNotNull($id);
        $this->get('/admin/units')->assertOk()->assertSee('Neue Buchungseinheit');
        $this->delete("/admin/resources/{$id}")->assertRedirect();
        $this->assertDatabaseMissing('reservations_rooms', ['id' => $id]);

        foreach (['/admin/event-groups', '/admin/users', '/admin/roles', '/admin/system', '/admin/fields'] as $url) {
            $this->get($url)->assertForbidden();
        }
        // Hilfe: nur das Thema der Infrastruktur, nicht die ganze Administration
        $this->assertTrue(Help::visible(Help::topics()['admin-resources'], $u));
        $this->assertFalse(Help::visible(Help::topics()['admin-roles'], $u));
    }

    public function test_rooms_and_material_have_their_own_page(): void
    {
        $this->actingAs($this->user('admin', 'leadership'));
        [$room, $thing] = ['Infra-Saal '.Str::random(5), 'Infra-Leiter '.Str::random(5)];
        $new = fn (string $name) => ['name' => $name, 'color' => '#00aa00', 'owner_type' => 'person', 'person_id' => $this->owner()];
        $this->post('/admin/resources', $new($room))->assertSessionHasNoErrors();
        $this->post('/admin/material', $new($thing))->assertSessionHasNoErrors();
        $this->get('/admin/material');   // zeigt die Meldung «angelegt» mit dem Namen
        $this->get('/admin/resources')->assertOk()->assertSee($room)->assertDontSee($thing);
        $this->get('/admin/material')->assertOk()->assertSee($thing)->assertDontSee($room);
        // Art ändern: der Eintrag wechselt die Seite
        $id = DB::table('reservations_resources')->where('name', $thing)->value('id');
        $this->put("/admin/material/{$id}", ['name' => $thing, 'kind' => 'room', 'color' => '#00aa00', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->get('/admin/resources')->assertSee($thing);
        $this->get('/admin/units')->assertSee($thing);
        // und zurück
        $this->post("/admin/units/{$id}/material")->assertRedirect(route('rooms.show', $id));
        $this->get('/admin/material')->assertSee($thing);
        $this->get('/admin/material');
        $this->get('/admin/resources')->assertDontSee($thing);
        $this->assertTrue(DB::table('reservations_resource_owners')->where('resource_id', $id)->exists());
    }

    public function test_kind_is_guessed_for_existing_entries(): void
    {
        foreach ([['O12 Gebet', null, null, null, 'room'], ['Saal', 'Diverses', null, null, 'room'], ['Arche', 'Räume', null, null, 'room'], ['Arche', null, 'Erdgeschoss', null, 'room'], ['Arche', null, null, 20, 'room'],
            ['Beamer Saal', 'Räume', null, null, 'material'], ['Bus', 'Fahrzeuge', null, null, 'material'], ['Festbänke', null, null, null, 'material']] as [$name, $group, $floor, $cap, $kind]) {
            $this->assertSame($kind, \App\Modules\Reservations\ReservationsRepo::guessKind($name, $group, $floor, $cap), $name);
        }
    }

    public function test_without_the_right_no_access_or_read_only(): void
    {
        foreach ([$this->user('community', 'member'), $this->user('staff', 'staff')] as $u) {
            $this->actingAs($u)->get('/admin/material')->assertForbidden();
            $this->actingAs($u)->get('/admin/resources')->assertForbidden();
            $this->actingAs($u)->get('/admin/units')->assertForbidden();
            $this->post('/admin/units', ['name' => 'Nein', 'color' => '#00aa00'])->assertForbidden();
            $this->assertSame([], Navigation::for($u)['infrastructure']);
            $this->post('/admin/resources', ['name' => 'Nein', 'color' => '#00aa00'])->assertForbidden();
            $this->post('/admin/resource-groups', ['name' => 'Nein'])->assertForbidden();
        }
        // Gemeindeleitung: ansehen wie bisher, nicht ändern
        DB::table('core_level_grants')->where('key', 'menu.admin.resources')->delete();
        DB::table('core_level_grants')->insert(['key' => 'menu.admin.resources', 'level' => 'leadership']);
        Permissions::flush();
        $lead = $this->user('staff', 'leadership');
        $this->actingAs($lead)->get('/admin/resources')->assertOk()->assertSee('Nur ansehen');
        $this->post('/admin/resources', ['name' => 'Nein', 'color' => '#00aa00'])->assertForbidden();
    }
}
