<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Lists\ListQuery;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Gespeicherte Ansichten: privat, für alle nach Bewilligung, Namensregeln, Spalten und Filter in der Ansicht. */
class ViewsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Permissions::flush();
    }

    private function user(string $tier, array $permissions = []): User
    {
        $u = User::create(['username' => 'test-'.Str::random(8), 'name' => 'Test '.Str::random(4), 'tier' => $tier]);
        if ($permissions) {
            $role = (string) Str::uuid7();
            DB::table('core_roles')->insert(['id' => $role, 'name' => 'Test '.Str::random(6), 'created_at' => now(), 'updated_at' => now()]);
            foreach ($permissions as $p) {
                DB::table('core_role_permissions')->insert(['role_id' => $role, 'permission_key' => $p]);
            }
            DB::table('core_user_roles')->insert(['user_id' => $u->id, 'role_id' => $role]);
        }
        Permissions::flush();

        return $u;
    }

    private function save($user, string $name, array $state = ['q' => 'x', 'cols' => 'last_name,first_name', 'f' => ['last_name' => 'a']])
    {
        return $this->actingAs($user)->post('/views', ['list' => 'people.people', 'name' => $name, 'state' => json_encode($state), 'back' => '/people']);
    }

    public function test_every_list_is_registered(): void
    {
        $ids = [];
        foreach ([app_path('Modules/People/PeopleLists.php'), app_path('Support/AdminLists.php'), app_path('Modules/Events/EventsLists.php'), app_path('Modules/Reservations/ReservationsLists.php'), app_path('Modules/Rota/RotaLists.php'), app_path('Modules/Access/AccessLists.php'), app_path('Modules/Keys/KeysLists.php'), app_path('Modules/Portal/PortalLists.php'), app_path('Support/Plugins/PluginLists.php')] as $f) {
            preg_match_all("/new ListDefinition\(\s*id: '([^']+)'/", file_get_contents($f), $m);
            $ids = [...$ids, ...$m[1]];
        }
        foreach ($ids as $id) {
            $this->assertArrayHasKey($id, config('lists'), "Liste $id fehlt in config/lists.php");
        }
    }

    public function test_save_private_view_with_columns_and_filters(): void
    {
        $u = $this->user('staff', ['people.read']);
        $this->save($u, 'Personen – Mitglieder')->assertRedirect();
        $v = DB::table('core_views')->where('owner_id', $u->id)->first();
        $this->assertSame('none', $v->share_status);
        $state = json_decode($v->state, true);
        $this->assertSame('last_name,first_name', $state['cols']);
        $this->assertEquals(['last_name' => 'a'], $state['f']);
        $this->actingAs($u)->get('/people?view='.$v->id)->assertOk()->assertSee('Personen – Mitglieder');
    }

    public function test_name_rules(): void
    {
        $u = $this->user('staff', ['people.read']);
        $this->save($u, 'x')->assertSessionHasErrors();
        $this->save($u, 'Personen – Mitglieder');
        $this->save($u, 'Personen – Mitglieder');
        $this->assertSame(1, DB::table('core_views')->where('owner_id', $u->id)->count());
    }

    public function test_no_access_to_list_is_forbidden(): void
    {
        $u = $this->user('community');
        $this->save($u, 'Personen – Test')->assertForbidden();
    }

    public function test_sharing_needs_approval_by_admin(): void
    {
        $owner = $this->user('staff', ['people.read']);
        $other = $this->user('staff', ['people.read']);
        $admin = $this->user('admin');
        $this->save($owner, 'Personen – Für alle');
        $id = DB::table('core_views')->where('owner_id', $owner->id)->value('id');

        $this->flushSession(); $this->actingAs($other)->get('/people')->assertDontSee('Personen – Für alle');
        $this->actingAs($owner)->post("/views/$id/share", ['list' => 'people.people', 'back' => '/people'])->assertRedirect();
        $this->assertSame('pending', DB::table('core_views')->where('id', $id)->value('share_status'));
        $this->flushSession(); $this->actingAs($other)->get('/people')->assertDontSee('Personen – Für alle');

        $this->actingAs($other)->post("/admin/views/$id/approve")->assertForbidden();
        $this->actingAs($owner)->post("/admin/views/$id/approve")->assertForbidden();

        $this->actingAs($admin)->post("/admin/views/$id/approve")->assertRedirect();
        $this->assertSame('approved', DB::table('core_views')->where('id', $id)->value('share_status'));
        $this->flushSession(); $this->actingAs($other)->get('/people')->assertSee('Personen – Für alle');
    }

    public function test_reject_keeps_view_private(): void
    {
        $owner = $this->user('staff', ['people.read']);
        $admin = $this->user('admin');
        $this->save($owner, 'Personen – Abgelehnt');
        $id = DB::table('core_views')->where('owner_id', $owner->id)->value('id');
        $this->actingAs($owner)->post("/views/$id/share", ['list' => 'people.people', 'back' => '/people']);
        $this->actingAs($admin)->post("/admin/views/$id/reject", ['reason' => 'zu unklar'])->assertRedirect();
        $v = DB::table('core_views')->where('id', $id)->first();
        $this->assertSame('rejected', $v->share_status);
        $this->assertSame('zu unklar', $v->reject_reason);
    }

    public function test_editing_approved_view_needs_new_approval(): void
    {
        $owner = $this->user('staff', ['people.read']);
        $admin = $this->user('admin');
        $this->save($owner, 'Personen – Genehmigt', ['cols' => 'last_name']);
        $id = DB::table('core_views')->where('owner_id', $owner->id)->value('id');
        $this->actingAs($owner)->post("/views/$id/share", ['list' => 'people.people', 'back' => '/people']);
        $this->actingAs($admin)->post("/admin/views/$id/approve");

        $this->actingAs($owner)->put("/views/$id", ['list' => 'people.people', 'state' => json_encode(['cols' => 'first_name']), 'back' => '/people']);
        $v = DB::table('core_views')->where('id', $id)->first();
        $this->assertNotNull($v->proposed_state);
        $this->assertStringContainsString('last_name', $v->state);

        $this->actingAs($owner)->delete("/views/$id", ['list' => 'people.people'])->assertStatus(422);
        $this->actingAs($admin)->post("/admin/views/$id/approve");
        $v = DB::table('core_views')->where('id', $id)->first();
        $this->assertNull($v->proposed_state);
        $this->assertStringContainsString('first_name', $v->state);
    }

    public function test_dirty_detection(): void
    {
        $this->assertSame(ListQuery::signature(['f' => ['b' => '1', 'a' => '2'], 'sort' => 'x']), ListQuery::signature(['f' => ['a' => '2', 'b' => '1'], 'sort' => 'x', 'per' => 50]));
        $this->assertNotSame(ListQuery::signature(['cols' => 'a']), ListQuery::signature(['cols' => 'a,b']));
    }

    public function test_admin_page_only_for_view_admins(): void
    {
        $this->actingAs($this->user('staff', ['people.read']))->get('/admin/views')->assertForbidden();   // Mitarbeiter: erst ab «Angestellte»
        $emp = $this->user('staff', ['people.read']);
        $emp->forceFill(['level' => 'employee'])->save();
        $this->actingAs($emp)->get('/admin/views')->assertOk()->assertSee('Nur ansehen');
        $this->post('/admin/views/x/approve')->assertForbidden();
        $this->actingAs($this->user('admin'))->get('/admin/views')->assertOk();
    }
}
