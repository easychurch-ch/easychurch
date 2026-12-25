<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Permissions;
use App\Support\Security\SecurityCheck;
use App\Support\Todos;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Ampel für offene Aufgaben: Zahl im Menüpunkt, Summe am Zahnrad, Hinweis auf der Seite. */
class TodosTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Permissions::flush();
        Todos::flush();
    }

    private function mismatch(): User
    {
        $u = User::create(['username' => 'td-'.Str::random(6), 'name' => 'Abweichung', 'email' => 'alt@example.org', 'tier' => 'community']);
        $u->forceFill(['sso_email' => 'neu@example.org'])->save();

        return $u;
    }

    private function admin(): User
    {
        return User::create(['username' => 'ta-'.Str::random(6), 'name' => 'Admin', 'tier' => 'admin']);
    }

    public function test_orange_dot_in_menu_gear_and_page_banner(): void
    {
        DB::table('core_schedule_triggers')->updateOrInsert(['source' => 'cli'], ['last_at' => now(), 'previous_at' => null]);   // geplante Aufgaben laufen, sonst rot
        $this->mismatch();
        $admin = $this->admin();
        $own = Todos::for($admin)['admin.users'];
        $n = $own['count'];
        $this->assertSame('orange', $own['level']);

        // Auf einer normalen Seite: Zahl am Zahnrad (nur Aufgaben der Administration, z. B. nicht die Kontaktanfragen unter Personen)
        $html = $this->actingAs($admin)->get('/')->assertOk()->getContent();
        $adminCount = array_sum(array_column(array_filter(Todos::for($admin), fn ($t) => str_starts_with($t['route'], 'admin.')), 'count'));
        $this->assertMatchesRegularExpression('#id="settings-btn".*?<span class="badge badge-orange"[^>]*>'.$adminCount.'</span>#s', $html);
        // In der Administration: Zahl beim Menüpunkt «Benutzer», Hinweis oben, nicht mehr am Zahnrad
        $html = $this->get('/admin/users')->assertOk()->assertSee('todo-banner todo-orange', false)->getContent();
        $this->assertMatchesRegularExpression('#class="nav-link[^"]*" href="[^"]*admin/users"[^>]*>.*?<span class="badge badge-orange"[^>]*>'.$n.'</span>#s', $html);
        $this->assertDoesNotMatchRegularExpression('#id="settings-btn"[^>]*>(?:(?!</button>).)*badge#s', $html);
    }

    public function test_only_people_with_the_right_see_the_task(): void
    {
        $this->mismatch();
        \Illuminate\Support\Facades\DB::table('core_plugin_todos')->delete();   // Aufgaben lokal installierter Plugins
        $u = User::create(['username' => 'tn-'.Str::random(6), 'name' => 'Ohne Recht', 'tier' => 'staff']);
        $this->assertArrayNotHasKey('admin.users', Todos::for($u));
        $this->assertNull(Todos::summary($u));
        $this->actingAs($u)->get('/')->assertOk()->assertDontSee('badge-orange', false);
    }

    public function test_no_dot_when_nothing_is_open(): void
    {
        \Illuminate\Support\Facades\DB::table('users')->update(['sso_email' => null]);
        \Illuminate\Support\Facades\DB::table('core_registrations')->where('status', 'pending')->update(['status' => 'rejected']);
        \Illuminate\Support\Facades\DB::table('core_views')->update(['share_status' => 'private', 'proposed_state' => null]);
        \Illuminate\Support\Facades\DB::table('core_plugin_todos')->delete();
        \Illuminate\Support\Facades\DB::table('core_plugins')->update(['latest_version' => null]);
        \Illuminate\Support\Facades\DB::table('reservations_resources')->update(['is_active' => false]);   // Material ohne Verantwortliche
        \Illuminate\Support\Facades\DB::table('reservations_rooms')->delete();
        \Illuminate\Support\Facades\DB::table('keys_assignments')->delete();
        // Sicherheitsprüfung ohne Befunde, alle Punkte erledigt
        SecurityCheck::store('security_check', ['at' => now()->toDateTimeString(), 'areas' => []]);
        SecurityCheck::store('security_external', []);
        SecurityCheck::store('security_confirmed', collect(SecurityCheck::checklist())->flatten(1)->mapWithKeys(fn ($i) => [$i['key'] => ['state' => 'na', 'at' => now()->toDateTimeString(), 'by' => 'Test']])->all());
        $this->actingAs($this->admin())->get('/')->assertOk()->assertDontSee('badge-orange', false);
    }
}
