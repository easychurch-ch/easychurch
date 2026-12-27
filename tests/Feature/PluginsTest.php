<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\AccessGroups;
use App\Modules\Keys\Keys;
use App\Support\Permissions;
use App\Support\Plugins\Manifest;
use App\Support\Plugins\PluginException;
use App\Support\Plugins\PluginPackage;
use App\Support\Plugins\Plugins;
use App\Support\Plugins\Ticket;
use App\Support\ScheduledTasks;
use App\Support\Settings;
use App\Support\Todos;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

/** Plugin-System: Manifest, Installation aus ZIP und GitHub, Hooks, Rechte, Start-Ticket, Plugin-API mit Scopes, Ampel, Entfernen. */
class PluginsTest extends TestCase
{
    use DatabaseTransactions;

    private string $dir;

    /** @var list<HttpRequest> */
    private array $hooks = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/ec-plugins-'.Str::random(8);
        config(['easychurch.plugin_dir' => $this->dir, 'easychurch.plugin_url' => 'http://plugins.test']);
        Plugins::flush();
        Plugins::registerPermissions();
        Permissions::flush();
        $this->fakeHooks();
    }

    protected function tearDown(): void
    {
        PluginPackage::rrmdir($this->dir);
        foreach (array_merge(glob(storage_path('app/plugin-backup/{demo,ghdemo}-*'), GLOB_ONLYDIR | GLOB_BRACE) ?: [], glob(PluginPackage::stagingRoot().'/*', GLOB_ONLYDIR) ?: []) as $d) {
            $meta = is_file($d.'/meta.json') ? json_decode((string) file_get_contents($d.'/meta.json'), true) : null;
            if (str_contains($d, 'plugin-backup') || in_array($meta['manifest']['id'] ?? null, ['demo', 'ghdemo', 'anderes'], true)) {
                PluginPackage::rrmdir($d);
            }
        }
        Plugins::flush();
        parent::tearDown();
    }

    private int $hookStatus = 200;

    /** @var array<string, mixed> Antworten für GitHub-Adressen */
    private array $github = [];

    /** Ein einziger Fake für alle Aufrufe (spätere Http::fake-Aufrufe würden sonst von früheren überdeckt). */
    private function fakeHooks(int $status = 200): void
    {
        $this->hooks = [];
        $this->hookStatus = $status;
        if ($this->fakeInstalled ?? false) {
            return;
        }
        $this->fakeInstalled = true;
        Http::fake(function (HttpRequest $r) {
            if (str_starts_with($r->url(), 'http://plugins.test/')) {
                $this->hooks[] = $r;

                return Http::response($this->hookStatus === 200 ? ['ok' => true] : ['error' => 'Tabelle fehlt'], $this->hookStatus);
            }
            foreach ($this->github as $url => $response) {
                if ($r->url() === $url) {
                    return is_string($response) ? Http::response($response, 200, ['Content-Type' => 'application/octet-stream']) : Http::response($response);
                }
            }

            return Http::response(['message' => 'Not Found'], 404);
        });
    }

    private bool $fakeInstalled = false;

    private function user(string $tier, array $permissions = []): User
    {
        $u = User::create(['username' => 'test-'.Str::random(8), 'name' => 'Test '.Str::random(4), 'email' => Str::random(6).'@example.test', 'tier' => $tier]);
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

    private function manifest(array $over = []): array
    {
        return array_merge([
            'id' => 'demo', 'name' => 'Demo', 'version' => '1.0.0', 'description' => 'Ein Beispiel', 'entry' => 'index.php',
            'scopes' => ['user:self', 'users:read', 'mail:send'],
            'permissions' => ['view' => 'Demo nutzen', 'admin' => 'Demo einrichten'],
            'menu' => ['label' => 'Demo', 'icon' => 'card'],
            'config' => [['key' => 'public_url', 'label' => 'Öffentliche Adresse', 'type' => 'url'], ['key' => 'smtp_pass', 'label' => 'Passwort', 'type' => 'secret']],
            'hooks' => ['install' => 'hooks.php?event=install', 'update' => 'hooks.php?event=update', 'uninstall' => 'hooks.php?event=uninstall'],
            'preserve' => ['data'],
        ], $over);
    }

    /** ZIP mit plugin.json (optional in einem Unterordner wie bei GitHub). */
    private function zip(array $manifest, ?string $subdir = null, array $extra = []): string
    {
        $file = tempnam(sys_get_temp_dir(), 'ecz').'.zip';
        $z = new ZipArchive;
        $z->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $pre = $subdir ? $subdir.'/' : '';
        $z->addFromString($pre.'plugin.json', json_encode($manifest));
        $z->addFromString($pre.'index.php', '<?php echo "Hallo";');
        foreach ($extra as $name => $content) {
            $z->addFromString($name, $content);
        }
        $z->close();

        return $file;
    }

    private function installDemo(array $scopes = ['user:self', 'users:read', 'mail:send'], array $manifest = []): object
    {
        $admin = $this->user('admin');
        $file = $this->zip($this->manifest($manifest));
        $this->actingAs($admin)->post('/admin/plugins/stage', ['source' => 'zip', 'file' => new UploadedFile($file, 'demo.zip', 'application/zip', null, true)])->assertRedirect();
        $token = basename(dirname(glob(PluginPackage::stagingRoot().'/*/meta.json')[0] ?? ''));
        $staged = collect(glob(PluginPackage::stagingRoot().'/*/meta.json'))->map(fn ($f) => json_decode(file_get_contents($f), true))->firstWhere('manifest.id', $manifest['id'] ?? 'demo');
        $this->actingAs($admin)->post('/admin/plugins/staged/'.$staged['token'], ['scopes' => $scopes])->assertRedirect('/admin/plugins/'.($manifest['id'] ?? 'demo'));
        Plugins::flush();

        return Plugins::find($manifest['id'] ?? 'demo');
    }

    private function key(object $p): array
    {
        return require Plugins::dir($p->id).'/'.Plugins::KEY_FILE;
    }

    private function api(object $p, string $method, string $uri, array $data = [])
    {
        return $this->withToken($this->key($p)['api_key'])->json($method, '/api/plugin/v1'.$uri, $data);
    }

    public function test_adresse_in_den_zugangsdaten_folgt_dem_ordner(): void
    {
        config(['app.url' => 'http://localhost/alt']);
        $p = $this->installDemo();
        $before = $this->key($p);
        $this->assertSame('http://localhost', $before['portal_url']);

        // In einen Ordner verschoben, .env noch nicht angepasst: gleicher Server, neuer Pfad; Schlüssel und Geheimnis bleiben
        URL::forceRootUrl('http://localhost/portal');
        Plugins::refreshAddress($p);
        $this->assertEquals(['portal_url' => 'http://localhost/portal', 'api_url' => 'http://localhost/portal/api/plugin/v1', 'app_url' => 'http://localhost/portal/apps/demo'] + $before, $this->key($p));

        // Direkt auf der Hauptadresse eines anderen Servernamens: Es gilt nur die Adresse aus der .env, nie der Name aus der Anfrage
        URL::forceRootUrl('http://fremd.example');
        Plugins::refreshAddress($p);
        $this->assertSame('http://localhost/portal', $this->key($p)['portal_url']);
        config(['app.url' => 'https://portal.example.ch']);
        Plugins::refreshAddress($p);
        $this->assertSame('https://portal.example.ch/api/plugin/v1', $this->key($p)['api_url']);

        // Gleicher Pfad, anderer Servername: nichts ändern
        config(['app.url' => 'https://anders.example.ch']);
        Plugins::refreshAddress($p);
        $this->assertSame('https://portal.example.ch', $this->key($p)['portal_url']);
        URL::forceRootUrl(null);
    }

    public function test_manifest_is_checked_strictly(): void
    {
        [$m, $e] = Manifest::parse(json_encode($this->manifest()));
        $this->assertSame([], $e);
        $this->assertSame('demo', $m['id']);
        $this->assertSame(['view' => 'Demo nutzen', 'admin' => 'Demo einrichten'], $m['permissions']);

        [$m, $e] = Manifest::parse(json_encode($this->manifest(['id' => 'Admin!', 'scopes' => ['people:all'], 'permissions' => ['admin' => 'x'], 'hooks' => ['install' => '../x.php'], 'api' => '9'])));
        $this->assertNull($m);
        $text = implode(' ', $e);
        foreach (['ID', 'people:all', '«view» fehlt', 'Hook «install»', 'Plugin-API 9'] as $needle) {
            $this->assertStringContainsString($needle, $text);
        }
        $this->assertNull(Manifest::parse('[1,2]')[0]);
    }

    public function test_zip_with_path_traversal_is_rejected(): void
    {
        $file = $this->zip($this->manifest(), null, ['../evil.php' => '<?php']);
        $this->expectException(PluginException::class);
        PluginPackage::fromZip($file, 'evil.zip');
    }

    public function test_install_from_zip_with_confirmed_scopes(): void
    {
        $p = $this->installDemo(['user:self', 'users:read']);
        $this->assertNotNull($p);
        $this->assertSame(['user:self', 'users:read'], $p->scopes);
        $this->assertFileExists($this->dir.'/demo/index.php');
        $key = $this->key($p);
        $this->assertSame(hash('sha256', $key['api_key']), $p->api_key_hash);
        $this->assertStringNotContainsString($key['secret'], (string) DB::table('core_plugins')->where('id', 'demo')->value('secret'));

        // Hook «install» signiert aufgerufen
        $this->assertCount(1, $this->hooks);
        $h = $this->hooks[0];
        $this->assertSame('http://plugins.test/demo/hooks.php?event=install', $h->url());
        $this->assertSame('sha256='.hash_hmac('sha256', $h->header('X-Easychurch-Timestamp')[0].'.'.$h->body(), $key['secret']), $h->header('X-Easychurch-Signature')[0]);
        $this->assertSame('install', $h['event']);

        // Rechte erscheinen in der Matrix, niemand hat sie
        $this->assertArrayHasKey('plugin.demo.view', config('permissions'));
        $this->assertSame('plugins', config('permissions')['plugin.demo.view']['module']);
        $this->actingAs($this->user('admin'))->get('/admin/roles')->assertOk()->assertSee('Demo: Demo nutzen');
        $this->assertTrue(DB::table('core_audit_log')->where(['entity' => 'plugin', 'entity_id' => 'demo', 'action' => 'installed'])->exists());
    }

    public function test_install_from_github_release_asset(): void
    {
        $zip = file_get_contents($this->zip($this->manifest(['id' => 'ghdemo', 'name' => 'GH Demo'])));
        $this->github = [
            'https://api.github.com/repos/zimmerlis/ghdemo/releases/latest' => ['tag_name' => 'v1.0.0', 'assets' => [['name' => 'ghdemo-1.0.0.zip', 'url' => 'https://api.github.com/repos/zimmerlis/ghdemo/releases/assets/1']]],
            'https://api.github.com/repos/zimmerlis/ghdemo/releases/assets/1' => $zip,
        ];
        $admin = $this->user('admin');
        $res = $this->actingAs($admin)->post('/admin/plugins/stage', ['source' => 'git', 'repo' => 'https://github.com/zimmerlis/ghdemo']);
        $token = basename(parse_url($res->headers->get('Location'), PHP_URL_PATH));
        $this->actingAs($admin)->get('/admin/plugins/staged/'.$token)->assertOk()->assertSee('GH Demo')->assertSee('users:read')->assertSee('zimmerlis/ghdemo @ v1.0.0');
        $this->actingAs($admin)->post('/admin/plugins/staged/'.$token, ['scopes' => ['user:self']])->assertRedirect('/admin/plugins/ghdemo');
        Plugins::flush();
        $p = Plugins::find('ghdemo');
        $this->assertSame(['git', 'zimmerlis/ghdemo', 'v1.0.0'], [$p->source_type, $p->source_repo, $p->source_ref]);

        // Update-Prüfung meldet eine neue Version über die Ampel
        $this->github['https://api.github.com/repos/zimmerlis/ghdemo/releases/latest'] = ['tag_name' => 'v1.1.0', 'assets' => []];
        $this->actingAs($admin)->post('/admin/plugins/ghdemo/check')->assertRedirect();
        Todos::flush();
        $this->assertSame(1, Todos::forRoute($admin, 'admin.plugins')['count'] ?? null);
    }

    public function test_failing_install_hook_rolls_back(): void
    {
        $this->fakeHooks(500);
        $admin = $this->user('admin');
        $staged = PluginPackage::fromZip($this->zip($this->manifest()), 'demo.zip');
        $this->actingAs($admin)->post('/admin/plugins/staged/'.$staged['token'], ['scopes' => []])->assertSessionHas('error', fn ($m) => str_contains($m, 'Tabelle fehlt'));
        $this->assertFalse(DB::table('core_plugins')->where('id', 'demo')->exists());
        $this->assertDirectoryDoesNotExist($this->dir.'/demo');
    }

    public function test_only_plugin_admins_can_install(): void
    {
        $staff = $this->user('staff');
        $this->actingAs($staff)->get('/admin/plugins')->assertForbidden();
        $this->actingAs($staff)->post('/admin/plugins/stage', ['source' => 'git', 'repo' => 'a/b'])->assertForbidden();
        $this->actingAs($this->user('staff', ['admin.plugins']))->get('/admin/plugins')->assertOk()->assertSee('Aus GitHub hinzufügen');
    }

    public function test_portal_page_issues_ticket_and_ticket_is_single_use(): void
    {
        $p = $this->installDemo();
        $member = $this->user('community');
        $this->actingAs($member)->get('/apps/demo')->assertForbidden();
        $this->actingAs($member)->get('/')->assertDontSee('/apps/demo');

        $user = $this->user('staff', ['plugin.demo.view']);
        Plugins::flush();
        $res = $this->actingAs($user)->get('/apps/demo/karten/neu')->assertOk()->assertSee('<iframe', false);
        preg_match('/ec_ticket=([A-Za-z0-9._-]+)/', $res->getContent(), $m);
        $this->assertStringContainsString('ec_path=karten%2Fneu', $res->getContent());
        $claims = Ticket::verify($p, $m[1]);
        $this->assertSame((string) $user->id, $claims['sub']);
        $this->assertSame(['view'], $claims['user']['permissions']);
        $this->assertLessThanOrEqual(time() + 60, $claims['exp']);
        $this->assertNull(Ticket::verify($p, $m[1].'x'));

        $this->api($p, 'POST', '/ticket', ['ticket' => $m[1]])->assertOk()->assertJsonPath('user.id', $user->id)->assertJsonPath('user.email', $user->email);
        $this->api($p, 'POST', '/ticket', ['ticket' => $m[1]])->assertStatus(422);

        // Menüpunkt und Kachel
        Todos::flush();
        $this->actingAs($user)->get('/')->assertSee(route('apps.show', 'demo'));
        // ohne Abschnitt zuunterst im ersten Abschnitt (keine eigene Trennlinie «Plugins»), nicht in den easychurch-Punkten
        $this->actingAs($user);
        \App\Support\Settings::set('menu', 'plugin_sections', null);
        $nav = \App\Support\Navigation::for($user);
        $this->assertSame(['plugin-demo'], array_column($nav['plugins'], 'key'));
        $this->assertNotContains('plugin-demo', array_column($nav['main'], 'key'));
        $this->assertSame(['plugin-demo'], array_column($nav['extra'], 'key'));
        $this->assertStringContainsString(route('apps.show', 'demo'), $this->get('/overview')->getContent());
        // Ausgeschaltet: weder Seite noch API
        Plugins::setActive($p, false, $user);
        $this->actingAs($user)->get('/apps/demo')->assertNotFound();
        $this->api($p, 'GET', '/')->assertStatus(401);
    }

    public function test_api_checks_key_and_scopes(): void
    {
        $p = $this->installDemo(['user:self']);
        $this->withToken('ecp_falsch')->getJson('/api/plugin/v1/users')->assertStatus(401);
        $this->api($p, 'GET', '/')->assertOk()->assertJsonPath('scopes', ['user:self']);
        $this->api($p, 'GET', '/users')->assertForbidden();
        $this->assertTrue(DB::table('core_audit_log')->where(['entity' => 'plugin', 'entity_id' => 'demo', 'action' => 'api_denied'])->exists());
        $this->api($p, 'POST', '/mail', ['to' => ['a@example.test'], 'subject' => 'x', 'text' => 'y'])->assertForbidden();

        // user:self: nur Konten, die das Plugin nutzen dürfen
        $other = $this->user('community');
        $self = $this->user('staff', ['plugin.demo.view']);
        $this->api($p, 'GET', '/users/'.$other->id)->assertNotFound();
        $this->api($p, 'GET', '/users/'.$self->id)->assertOk()->assertJsonPath('data.name', $self->name);

        Plugins::setScopes($p, ['user:self', 'users:read'], $self);
        $this->api($p, 'GET', '/users?q='.urlencode($other->name))->assertOk()->assertJsonPath('data.0.id', $other->id)
            ->assertJsonMissingPath('data.0.username')->assertJsonPath('meta.total', 1);
    }

    public function test_config_with_secret_and_design(): void
    {
        $p = $this->installDemo();
        $admin = $this->user('admin');
        $this->actingAs($admin)->put('/admin/plugins/demo/config', ['config' => ['public_url' => 'kein-link']])->assertSessionHasErrors('config.public_url');
        $this->actingAs($admin)->put('/admin/plugins/demo/config', ['config' => ['public_url' => 'https://karten.example.test', 'smtp_pass' => 'Geheim-123']])->assertSessionHasNoErrors();
        $stored = (string) DB::table('core_settings')->where(['namespace' => 'plugin.demo', 'key' => 'config'])->value('value');
        $this->assertStringNotContainsString('Geheim-123', $stored);
        $this->api($p, 'GET', '/config')->assertOk()->assertJsonPath('data.public_url', 'https://karten.example.test')->assertJsonPath('data.smtp_pass', 'Geheim-123');
        $this->actingAs($admin)->get('/admin/plugins/demo')->assertOk()->assertDontSee('Geheim-123')->assertSee('gesetzt');
        $this->assertStringNotContainsString('Geheim-123', (string) DB::table('core_audit_log')->where(['entity' => 'plugin', 'action' => 'configured'])->value('diff'));
        // leer lassen = unverändert
        $this->actingAs($admin)->put('/admin/plugins/demo/config', ['config' => ['public_url' => 'https://karten.example.test', 'smtp_pass' => '']]);
        $this->api($p, 'GET', '/config')->assertJsonPath('data.smtp_pass', 'Geheim-123');
        $this->api($p, 'GET', '/design')->assertOk()->assertJsonStructure(['data' => ['site_name', 'css', 'logo']]);
    }

    public function test_todos_show_on_menu_item(): void
    {
        $p = $this->installDemo();
        $this->api($p, 'PUT', '/todos', ['todos' => [['key' => 'cards', 'text' => '2 Karten warten', 'count' => 2], ['key' => 'setup', 'text' => 'Einrichten', 'permission' => 'admin', 'level' => 'red']]])->assertOk();
        $viewer = $this->user('staff', ['plugin.demo.view']);
        Todos::flush();
        $this->assertSame(2, Todos::forRoute($viewer, 'apps.demo')['count']);
        $admin = $this->user('admin');
        $this->assertSame(['count' => 3, 'level' => 'red'], array_intersect_key(Todos::forRoute($admin, 'apps.demo'), ['count' => 1, 'level' => 1]));
        $this->actingAs($viewer)->get('/apps/demo')->assertSee('2 Karten warten');
        $this->api($p, 'PUT', '/todos', ['todos' => [['key' => 'x', 'text' => 'y', 'permission' => 'gibtsnicht']]])->assertStatus(422);
    }

    public function test_mail_send_uses_portal_mailer(): void
    {
        $p = $this->installDemo();
        $u = $this->user('community');
        $this->api($p, 'POST', '/mail', ['to_users' => [$u->id], 'to' => ['extern@example.test'], 'subject' => 'Deine Karte', 'text' => 'Hallo'])->assertOk()->assertJsonPath('sent', 2);
        $sent = app('mailer')->getSymfonyTransport()->messages();
        $this->assertGreaterThanOrEqual(2, $sent->count());
        $this->assertTrue(DB::table('core_audit_log')->where(['entity' => 'plugin', 'action' => 'mail_sent'])->exists());
        $this->assertStringNotContainsString('Hallo', (string) DB::table('core_audit_log')->where(['entity' => 'plugin', 'action' => 'mail_sent'])->value('diff'));
    }

    public function test_update_keeps_keys_and_needs_new_scope_confirmation(): void
    {
        $p = $this->installDemo(['user:self'], ['scopes' => ['user:self']]);
        $key = $this->key($p);
        mkdir($this->dir.'/demo/data');
        file_put_contents($this->dir.'/demo/data/karten.json', '[1]');
        $admin = $this->user('admin');
        $file = $this->zip($this->manifest(['version' => '1.1.0', 'scopes' => ['user:self', 'users:read']]));
        $this->actingAs($admin)->post('/admin/plugins/stage', ['source' => 'zip', 'update' => 'demo', 'file' => new UploadedFile($file, 'demo.zip', 'application/zip', null, true)])->assertRedirect();
        $staged = collect(glob(PluginPackage::stagingRoot().'/*/meta.json'))->map(fn ($f) => json_decode(file_get_contents($f), true))->firstWhere('manifest.version', '1.1.0');
        $this->actingAs($admin)->get('/admin/plugins/staged/'.$staged['token'])->assertSee('1.0.0 →', false)->assertSee('neu');
        $this->fakeHooks();
        $this->actingAs($admin)->post('/admin/plugins/staged/'.$staged['token'], ['scopes' => ['user:self']])->assertRedirect('/admin/plugins/demo');
        Plugins::flush();
        $p = Plugins::find('demo');
        $this->assertSame('1.1.0', $p->version);
        $this->assertSame(['user:self'], $p->scopes);   // neuer Scope nicht bestätigt
        $this->assertSame($key['api_key'], $this->key($p)['api_key']);
        $this->assertSame('[1]', file_get_contents($this->dir.'/demo/data/karten.json'));
        $this->assertSame('1.0.0', $this->hooks[0]['previous_version']);

        // Fehler beim Update: alte Version kommt zurück
        $this->fakeHooks(500);
        $staged = PluginPackage::fromZip($this->zip($this->manifest(['version' => '1.2.0'])), 'demo.zip');
        $this->actingAs($admin)->post('/admin/plugins/staged/'.$staged['token'], ['scopes' => ['user:self']])->assertSessionHas('error');
        Plugins::flush();
        $this->assertSame('1.1.0', Plugins::find('demo')->version);
        $this->assertFileExists($this->dir.'/demo/'.Plugins::KEY_FILE);

        // Paket eines anderen Plugins wird abgelehnt
        $other = $this->zip($this->manifest(['id' => 'anderes']));
        $this->actingAs($admin)->post('/admin/plugins/stage', ['source' => 'zip', 'update' => 'demo', 'file' => new UploadedFile($other, 'x.zip', 'application/zip', null, true)])->assertSessionHas('error');
    }

    public function test_access_api_lists_entitled_people_with_their_keys(): void
    {
        DB::table('access_groups')->delete();
        $id = fn () => (string) Str::uuid7();
        $person = function (string $first, array $values = []) use ($id) {
            DB::table('people_persons')->insert($values + ['id' => $p = $id(), 'first_name' => $first, 'last_name' => 'Test', 'created_at' => now(), 'updated_at' => now()]);

            return $p;
        };
        [$anna, $beat, $gone] = [$person('Anna'), $person('Beat'), $person('Gina', ['status' => 'former'])];
        DB::table('people_groups')->insert(['id' => $team = $id(), 'name' => 'Technik', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([$anna, $gone] as $p) {
            DB::table('people_group_members')->insert(['group_id' => $team, 'person_id' => $p]);
        }
        $office = AccessGroups::create('EG Büro');
        AccessGroups::create('Leer');
        AccessGroups::grant($office, DB::table('people_groups')->find($team));
        DB::table('access_group_grants')->insert(['id' => $id(), 'access_group_id' => $office, 'group_name' => 'Fehlt noch']);
        $key = Keys::create('ZZ '.Str::random(6));
        foreach ([$anna, $beat, $gone] as $p) {
            $this->assertNull(Keys::issue($key, $p, '2026-12-01', null));
        }
        Keys::takeBack(DB::table('keys_assignments')->where(['key_id' => $key, 'person_id' => $beat])->first());

        Settings::set('keys', 'name_template', '{Nachname}, {Vorname} (Kirche)');
        $denied = $this->installDemo(['user:self'], ['scopes' => ['user:self', 'access:read']]);
        $this->api($denied, 'GET', '/access')->assertForbidden();
        Plugins::setScopes($denied, ['access:read'], $this->user('admin'));
        Plugins::flush();

        $r = $this->api($denied, 'GET', '/access')->assertOk()->assertJsonPath('meta.waiting', 1)->json('data');
        $this->assertSame(['EG Büro', 'Leer'], array_column($r['groups'], 'name'));
        $this->assertSame([['person_id' => $anna, 'via' => ['Technik']]], $r['groups'][0]['members']);
        $this->assertSame([1, 1, 0, 0, []], [$r['groups'][0]['grants'], $r['groups'][0]['waiting'], $r['groups'][1]['grants'], $r['groups'][1]['waiting'], $r['groups'][1]['members']]);
        $people = array_column($r['people'], null, 'id');
        $this->assertSame([true, $key, '2026-12-01'], [$people[$anna]['active'], $people[$anna]['keys'][0]['id'], $people[$anna]['keys'][0]['issued_on']]);
        $this->assertSame(['Test, Anna (Kirche)', 'Test, Anna (Kirche)'], [$people[$anna]['key_name'], $people[$anna]['keys'][0]['key_name']]);
        $this->assertTrue($people[$anna]['keys'][0]['primary']);
        $this->assertFalse($people[$gone]['active']);          // ehemalig: hat noch einen Schlüssel, ist aber nicht berechtigt
        $this->assertArrayNotHasKey($beat, $people);           // zurückgegeben
    }

    public function test_keys_api_assigns_existing_key_as_secondary(): void
    {
        [$anna, $beat] = array_map(function (string $first) {
            DB::table('people_persons')->insert(['id' => $id = (string) Str::uuid7(), 'first_name' => $first, 'last_name' => 'Test', 'created_at' => now(), 'updated_at' => now()]);

            return $id;
        }, ['Anna', 'Beat']);
        $this->assertNull(Keys::issue($first = Keys::create('ZA '.Str::random(6)), $anna, null, null));
        $admin = $this->user('admin');
        $p = $this->installDemo(['user:self'], ['scopes' => ['user:self', 'keys:assign']]);
        $number = 'ZB '.Str::random(6);
        $body = ['person_id' => $anna, 'number' => $number, 'user_id' => $admin->id];
        $this->api($p, 'POST', '/keys', $body)->assertForbidden();
        Plugins::setScopes($p, ['user:self', 'keys:assign'], $admin);
        Plugins::flush();
        $this->api($p, 'POST', '/keys', ['user_id' => $this->user('community')->id] + $body)->assertForbidden();   // darf keine Schlüssel ausgeben
        $this->assertNull(Keys::findByName($number));

        $keys = $this->api($p, 'POST', '/keys', $body)->assertCreated()->assertJsonPath('created', true)->json('data.keys');
        $this->assertSame([[$first, true], [Keys::findByName($number)->id, false]], array_map(fn ($k) => [$k['id'], $k['primary']], $keys));
        $this->assertSame($keys[0]['key_name'], $keys[1]['key_name']);
        $this->api($p, 'POST', '/keys', $body)->assertOk()->assertJsonPath('created', false);
        $this->api($p, 'POST', '/keys', ['person_id' => $beat] + $body)->assertStatus(409);
        DB::table('people_persons')->where('id', $beat)->update(['status' => 'former']);
        $this->api($p, 'POST', '/keys', ['person_id' => $beat, 'number' => 'ZC'] + $body)->assertNotFound();
    }

    public function test_uninstall_removes_rights_settings_and_files(): void
    {
        $p = $this->installDemo();
        $admin = $this->user('admin');
        $this->user('staff', ['plugin.demo.view']);
        DB::table('core_level_grants')->insert(['level' => 'member', 'key' => 'plugin.demo.view']);
        $this->actingAs($admin)->put('/admin/plugins/demo/config', ['config' => ['public_url' => 'https://x.example.test']]);
        $this->actingAs($admin)->delete('/admin/plugins/demo', ['confirm' => 'falsch'])->assertSessionHasErrors('confirm');
        $this->fakeHooks();
        $this->actingAs($admin)->delete('/admin/plugins/demo', ['confirm' => 'demo', 'keep_data' => 0])->assertRedirect('/admin/plugins');
        $this->assertFalse($this->hooks[0]['keep_data']);
        $this->assertFalse(DB::table('core_plugins')->where('id', 'demo')->exists());
        $this->assertSame(0, DB::table('core_role_permissions')->where('permission_key', 'like', 'plugin.demo.%')->count());
        $this->assertSame(0, DB::table('core_level_grants')->where('key', 'like', 'plugin.demo.%')->count());
        $this->assertFalse(DB::table('core_settings')->where('namespace', 'plugin.demo')->exists());
        $this->assertDirectoryDoesNotExist($this->dir.'/demo');
        $this->assertArrayNotHasKey('plugin.demo.view', config('permissions'));
    }

    public function test_uninstall_hook_error_blocks_unless_forced(): void
    {
        $this->installDemo();
        $admin = $this->user('admin');
        $this->fakeHooks(500);
        $this->actingAs($admin)->delete('/admin/plugins/demo', ['confirm' => 'demo'])->assertSessionHas('error');
        $this->assertTrue(DB::table('core_plugins')->where('id', 'demo')->exists());
        $this->actingAs($admin)->delete('/admin/plugins/demo', ['confirm' => 'demo', 'force' => 1, 'keep_data' => 1])->assertRedirect('/admin/plugins');
        $this->assertFalse(DB::table('core_plugins')->where('id', 'demo')->exists());
        $this->assertNotEmpty(glob(storage_path('app/plugin-backup/demo-1.0.0-entfernt-*'), GLOB_ONLYDIR));
    }

    public function test_geplante_aufgaben_der_plugins(): void
    {
        [$m, $e] = Manifest::parse(json_encode($this->manifest(['tasks' => [['key' => 'a', 'title' => 'A', 'path' => '../x.php', 'schedule' => '0 3 * * *'], ['key' => 'b', 'title' => 'B', 'path' => 'x.php', 'schedule' => 'nachts']]])));
        $this->assertNull($m);
        $this->assertCount(2, $e);

        \Illuminate\Support\Facades\Artisan::shouldReceive('call')->andReturn(0);
        \Illuminate\Support\Facades\Artisan::shouldReceive('output')->andReturn('');
        DB::table('core_scheduled_tasks')->delete();
        $this->travelTo('2027-03-10 12:00');
        $this->installDemo(manifest: ['tasks' => [
            ['key' => 'mail', 'title' => 'Erinnerung', 'description' => 'Schickt etwas.', 'path' => 'task.php', 'schedule' => '30 7 * * *'],
            ['key' => 'nacht', 'title' => 'Nachtlauf', 'path' => 'task.php', 'schedule' => '0 3 * * *', 'on_time_only' => true],
        ]]);
        $admin = $this->user('admin');
        $this->fakeHooks();
        ScheduledTasks::tick('cli');
        $this->assertCount(0, $this->hooks);
        $this->travelTo('2027-03-11 03:01');
        ScheduledTasks::tick('cli');
        $this->assertSame(['task', 'nacht'], [$this->hooks[0]['event'], $this->hooks[0]['task']]);
        $this->assertSame('sha256='.hash_hmac('sha256', $this->hooks[0]->header('X-Easychurch-Timestamp')[0].'.'.$this->hooks[0]->body(), Plugins::secret(Plugins::find('demo'))), $this->hooks[0]->header('X-Easychurch-Signature')[0]);

        // Zu spät: die Erinnerung wird nachgeholt, der Nachtlauf nicht
        $this->fakeHooks(500);
        $this->travelTo('2027-03-12 10:00');
        $done = ScheduledTasks::tick('cli');
        $this->assertFalse($done['plugin.demo.mail']);
        $this->assertArrayNotHasKey('plugin.demo.nacht', $done);
        $this->assertCount(1, $this->hooks);

        $this->actingAs($admin)->get('/admin/schedule')->assertOk()->assertSee('Aufgaben der Plugins')->assertSee('täglich um 07:30')->assertSee('Tabelle fehlt');
        $this->fakeHooks();
        $this->post('/admin/schedule/plugin.demo.mail/run')->assertSessionHas('status');
        $this->post('/admin/schedule/plugin.demo.nacht/run')->assertNotFound();

        // Ausgeschaltet läuft nichts, entfernt bleibt nichts zurück
        Plugins::setActive(Plugins::find('demo'), false, $admin);
        $this->assertArrayNotHasKey('plugin.demo.mail', ScheduledTasks::tasks());
        Plugins::uninstall(Plugins::find('demo'), false, true, $admin);
        $this->assertSame(0, DB::table('core_scheduled_tasks')->where('key', 'like', 'plugin.demo.%')->count());
    }

    public function test_plugin_list_follows_list_standard(): void
    {
        $this->installDemo();
        $admin = $this->user('admin');
        $this->actingAs($admin)->get('/admin/plugins')->assertOk()->assertSee('Demo')->assertSee('1.0.0');
        $this->actingAs($admin)->get('/admin/plugins/export?format=csv')->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->actingAs($admin)->get('/admin/plugins/demo')->assertOk()->assertSee('Demo einrichten')->assertSee('plugin.demo.admin');
    }

    public function test_failed_install_keeps_the_package(): void
    {
        $this->fakeHooks(500);
        $admin = $this->user('admin');
        $staged = PluginPackage::fromZip($this->zip($this->manifest()), 'demo.zip');
        $this->actingAs($admin)->post('/admin/plugins/staged/'.$staged['token'], ['scopes' => []])->assertSessionHas('error');
        $this->assertNotNull(PluginPackage::load($staged['token']));
        $this->actingAs($admin)->get('/admin/plugins/staged/'.$staged['token'])->assertOk()->assertSee('Demo');
        $this->fakeHooks();
        $this->actingAs($admin)->post('/admin/plugins/staged/'.$staged['token'], ['scopes' => []])->assertRedirect('/admin/plugins/demo');
        $this->assertFileExists($this->dir.'/demo/index.php');
        $this->assertNull(PluginPackage::load($staged['token']));
    }

    public function test_pending_migration_shows_on_system_page(): void
    {
        $admin = $this->user('admin');
        $this->assertSame(0, Todos::pendingMigrations());
        DB::table('migrations')->where('migration', '2026_12_22_000100_create_plugins')->delete();
        Todos::flush();
        $this->assertSame(1, Todos::pendingMigrations());
        $this->assertSame('red', Todos::forRoute($admin, 'admin.system')['level']);
    }
}
