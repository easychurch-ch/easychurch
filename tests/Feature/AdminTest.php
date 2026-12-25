<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Permissions;
use App\Support\Settings;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Administration: Benutzer, Rollen, Protokoll, Einstellungen, Design, Wartungsmodus. Jeder Test wird zurückgerollt. */
class AdminTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Permissions::flush();
        Settings::flush();
    }

    protected function tearDown(): void
    {
        Settings::flush();
        parent::tearDown();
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

    public function test_systemadministration_mit_hauptpunkten_und_tabs(): void
    {
        $admin = $this->user('admin');
        // Hauptpunkt «Inhalte»: Unterseiten als Tabs, jede mit eigener URL
        $this->actingAs($admin)->get('/admin/event-groups')->assertOk()
            ->assertSee('class="tabs section-tabs"', false)
            ->assertSeeInOrder(['Felder', 'Termingruppen', 'Austausch-Kanäle'], false);
        $nav = \App\Support\Navigation::for($admin);
        $this->assertSame(['System', 'Rollen & Rechte', 'Inhalte', 'Darstellung', 'Plugins'], array_column($nav['system'], 'label'));
        $this->assertSame('content', collect($nav['system'])->firstWhere('active', true)['key']);
        $this->assertSame(route('admin.event-groups'), collect($nav['tabs'])->firstWhere('active', true)['url']);
        $this->assertNotContains(route('admin.resources'), array_column($nav['tabs'], 'url'), '«Räume» steht unter Infrastruktur');
        // Rollen & Rechte hat nur eine Seite, also keine Tabs
        $this->actingAs($admin)->get('/admin/roles')->assertOk()->assertDontSee('section-tabs');
        $this->actingAs($admin)->get('/admin/plugins')->assertOk()->assertSee('Plugins');
    }

    public function test_danger_zone_fasst_vier_seiten_als_untertabs_zusammen(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->get('/admin/system')->assertOk()->assertSee('tab-danger')->assertDontSee('section-subtabs');
        $tabs = \App\Support\Navigation::for($admin)['tabs'];
        $this->assertSame(['Übersicht', 'Einstellungen', 'Geplante Aufgaben', 'Sicherheitsprüfung', 'Danger Zone'], array_column($tabs, 'label'));
        $this->assertSame(['Anmeldung & SSO', 'Import & Export', 'Migration', 'Werkreset'], array_column($tabs[4]['children'], 'label'));
        $this->assertSame(route('admin.auth'), $tabs[4]['url'], 'führt auf die erste Seite');

        foreach (['auth', 'import', 'migration', 'reset'] as $i => $page) {
            $this->get('/admin/'.$page)->assertOk()->assertSee('tab active tab-danger')->assertSee('section-subtabs');
            $tab = \App\Support\Navigation::for($admin)['tabs'][4];
            $this->assertSame([$i], array_keys(array_filter(array_column($tab['children'], 'active'))));
        }

        // Ohne Stufe Admin fehlen Migration und Werkreset auch als Untertabs
        $staff = $this->user('staff');
        $staff->forceFill(['level' => 'employee'])->save();
        $this->actingAs($staff)->get('/admin/auth')->assertOk();
        $this->assertSame(['Anmeldung & SSO', 'Import & Export'], array_column(collect(\App\Support\Navigation::for($staff)['tabs'])->firstWhere('danger', true)['children'], 'label'));
    }

    public function test_seiten_nur_mit_recht(): void
    {
        $staff = $this->user('staff');
        $staff->forceFill(['level' => 'employee'])->save();
        // Verwaltung und Protokoll brauchen das Recht; die Systemadministration dürfen Mitarbeiter nur ansehen
        foreach (['/admin/migration'] as $url) {
            $this->actingAs($staff)->get($url)->assertForbidden();
        }
        foreach (['/admin/roles', '/admin/system', '/admin/settings', '/admin/design'] as $url) {
            $this->actingAs($staff)->get($url)->assertOk()->assertSee('Nur ansehen');
        }
        $this->put('/admin/settings', ['congregation_name' => 'X'])->assertForbidden();
        $this->post('/admin/roles/matrix', [])->assertForbidden();
        // Mitarbeiter (Stufe «Mitarbeiter») sehen die Systemadministration nicht
        $low = $this->user('staff');
        $low->forceFill(['level' => 'staff'])->save();
        foreach (['/admin/roles', '/admin/system', '/admin/settings'] as $url) {
            $this->actingAs($low)->get($url)->assertForbidden();
        }
        // mit Recht: kein Nur-Lesen-Hinweis
        $this->actingAs($this->user('staff', ['admin.design']))->get('/admin/design')->assertOk()->assertDontSee('Nur ansehen');
        $admin = $this->user('admin');
        foreach (['/admin/users', '/admin/roles', '/admin/audit', '/admin/system', '/admin/settings', '/admin/design'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
        // Recht über Rolle genügt (ausser Migration, die bleibt Admins vorbehalten)
        $this->actingAs($this->user('staff', ['admin.audit']))->get('/admin/audit')->assertOk();
    }

    public function test_rolle_anlegen_und_recht_wirkt(): void
    {
        $this->actingAs($this->user('admin'));
        $this->post('/admin/roles', ['name' => 'Sekretariat', 'permissions' => ['people.read', 'people.write'], 'platform_groups' => 'gt-sekretariat, gt-buero'])->assertRedirect();
        $role = DB::table('core_roles')->where('name', 'Sekretariat')->first();
        $this->assertEqualsCanonicalizing(['people.read', 'people.write'], DB::table('core_role_permissions')->where('role_id', $role->id)->pluck('permission_key')->all());
        $this->assertEqualsCanonicalizing(['gt-sekretariat', 'gt-buero'], DB::table('core_group_roles')->where('role_id', $role->id)->pluck('platform_group')->all());

        // Über Plattform-Gruppe
        $viaGroup = User::create(['username' => 'grp-'.Str::random(5), 'name' => 'G', 'tier' => 'staff', 'platform_groups' => ['gt-buero']]);
        Permissions::flush();
        $this->assertTrue(Permissions::can($viaGroup, 'people.write'));
        $this->assertFalse(Permissions::can($viaGroup, 'admin.users'));
    }

    public function test_spezialrollen_als_karten_mit_neue_rolle_im_fenster(): void
    {
        $this->actingAs($this->user('admin'));
        $this->post('/admin/roles', ['_role' => 'new', 'name' => 'Kartenrolle', 'permissions' => ['people.read']])
            ->assertRedirect(route('admin.roles', ['tab' => 'roles']).'#role-'.DB::table('core_roles')->where('name', 'Kartenrolle')->value('id'));
        $html = $this->get('/admin/roles?tab=roles')->assertOk()->assertSee('id="role-dlg"', false)->assertDontSee('data-open>', false)->getContent();
        $this->assertStringNotContainsString('<details class="rx" data-rights open', $html, 'Rechte sind am Anfang eingeklappt');
        $this->assertMatchesRegularExpression('/class="rx-row rx-on"[^>]*>\s*<input type="checkbox" name="permissions\[\]" value="people\.read"\s+checked/', $html);

        // Eingabefehler: Das Fenster kommt mit den Angaben wieder
        $this->from('/admin/roles?tab=roles')->post('/admin/roles', ['_role' => 'new', 'name' => 'Kartenrolle', 'description' => 'Doppelter Name'])->assertRedirect('/admin/roles?tab=roles');
        $this->get('/admin/roles?tab=roles')->assertSee('data-open>', false)->assertSee('Doppelter Name')->assertSee('Eine Spezialrolle mit diesem Namen gibt es schon.');
    }

    public function test_sensible_rechte_nur_von_admins(): void
    {
        $this->actingAs($this->user('staff', ['admin.roles', 'people.read']));
        $this->post('/admin/roles', ['name' => 'Heikel', 'permissions' => ['people.fields.sensitive']])->assertForbidden();
        $this->post('/admin/roles', ['name' => 'Harmlos', 'permissions' => ['people.read']])->assertRedirect();
    }

    public function test_rollen_zuweisen_und_entziehen(): void
    {
        $this->actingAs($this->user('admin'));
        $target = $this->user('staff');
        $role = (string) Str::uuid7();
        DB::table('core_roles')->insert(['id' => $role, 'name' => 'Leser '.Str::random(4), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('core_role_permissions')->insert(['role_id' => $role, 'permission_key' => 'people.read']);

        $this->put("/admin/users/{$target->id}/roles", ['roles' => [$role]])->assertRedirect();
        $this->assertTrue(Permissions::can($target->fresh(), 'people.read'));
        $this->put("/admin/users/{$target->id}/roles", ['roles' => []]);
        Permissions::flush();
        $this->assertFalse(Permissions::can($target->fresh(), 'people.read'));
        $this->assertSame(2, DB::table('core_audit_log')->where('entity_id', (string) $target->id)->whereIn('action', ['role_assigned', 'role_removed'])->count());
    }

    public function test_freischalten_und_sperren(): void
    {
        $admin = $this->user('admin');
        $u = $this->user('community');
        $this->actingAs($admin)->put("/admin/users/{$u->id}/tier", ['tier' => 'staff'])->assertNotFound();   // Stufe kommt aus der Person, nicht per Umschalter

        $this->put("/admin/users/{$u->id}/lock", ['locked' => 1]);
        $this->assertNotNull($u->fresh()->locked_at);
        $this->actingAs($u->fresh())->get('/')->assertRedirect('/login');
        $this->actingAs($admin)->put("/admin/users/{$admin->id}/lock", ['locked' => 1])->assertStatus(422); // nicht sich selbst
    }

    public function test_name_der_gemeinde_und_design_speichern(): void
    {
        $this->actingAs($this->user('admin'));
        $this->put('/admin/settings', ['congregation_name' => 'Testgemeinde Waldau'])->assertRedirect();
        Settings::flush();
        $this->assertSame('Testgemeinde Waldau', site_name());
        $this->get('/')->assertSee('Testgemeinde Waldau');

        $this->put('/admin/design', ['preset' => 'violet']);
        $this->put('/admin/design', ['dark' => '#112233', 'mid' => '#445566', 'light' => '#778899', 'font' => 'system']);
        Settings::flush();
        $this->get('/')->assertSee('--navy:#112233', false);
        $this->put('/admin/design', ['dark' => 'rot', 'mid' => '#445566', 'light' => '#778899', 'font' => 'system'])->assertSessionHasErrors('dark');
    }

    public function test_wartungsmodus_sperrt_nur_nicht_admins(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->put('/admin/system/maintenance', ['active' => 1, 'text' => 'Kurz weg']);
        Settings::flush();
        $this->actingAs($this->user('staff', ['people.read']))->get('/people')->assertStatus(503)->assertSee('Kurz weg')
            ->assertSee('Wir sind gleich wieder da')->assertSee('Abmelden')->assertHeader('Retry-After', '60');
        $this->assertStringContainsString('Wir sind gleich wieder da', view('errors.503')->render());   // auch bei php artisan down
        $this->actingAs($admin)->get('/people')->assertOk();
    }

    public function test_protokoll_aufbewahrung(): void
    {
        $this->actingAs($this->user('admin'));
        $this->put('/admin/audit/retention', ['days' => 10])->assertSessionHasErrors('days');
        $this->put('/admin/audit/retention', ['days' => 365])->assertRedirect();
        Settings::flush();
        $this->assertSame(365, Settings::auditRetentionDays());
    }
}
