<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Permissions;
use App\Support\Plugins\GitHubToken;
use App\Support\Plugins\PluginCatalog;
use App\Support\Plugins\PluginPackage;
use App\Support\Plugins\Plugins;
use App\Support\Settings;
use App\Support\Todos;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

/** Offizielle Plugins (GitHub-Organisation mit Topic easychurch-plugin): Liste, Installieren, Update auch für ZIP-Installationen. */
class PluginCatalogTest extends TestCase
{
    use DatabaseTransactions;

    private const API = 'https://api.github.com';

    private const TOKEN = 'github_pat_erfunden_1234567890';

    private string $dir;

    /** @var array<string, mixed> Antworten für GitHub-Adressen */
    private array $github = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/ec-catalog-'.Str::random(8);
        config(['easychurch.plugin_dir' => $this->dir, 'easychurch.plugin_url' => 'http://plugins.test', 'easychurch.plugin_catalog' => 'easychurch-ch', 'easychurch.plugin_token' => '', 'easychurch.update_token' => '']);
        DB::table('core_settings')->where('namespace', 'core')->whereIn('key', [PluginCatalog::KEY, GitHubToken::KEY])->delete();
        Settings::flush();
        Plugins::flush();
        Plugins::registerPermissions();
        Permissions::flush();
        Http::fake(function (HttpRequest $r) {
            $auth = $r->header('Authorization')[0] ?? '';
            if ($auth !== '' && $auth !== 'Bearer '.self::TOKEN) {
                return Http::response(['message' => 'Bad credentials'], 401);
            }
            if ($r->url() === self::API.'/rate_limit') {
                return Http::response(['rate' => []]);
            }
            if ($auth === '' && (str_contains($r->url(), 'easychurch-geheim') || str_contains($r->url(), 'private'))) {
                return Http::response(['message' => 'Not Found'], 404);   // privat: ohne Token unsichtbar
            }
            foreach ($this->github as $url => $response) {
                if ($r->url() === $url) {
                    return is_string($response) ? Http::response($response, 200, ['Content-Type' => 'application/octet-stream']) : Http::response($response);
                }
            }

            return Http::response(['message' => 'Not Found'], 404);
        });
    }

    protected function tearDown(): void
    {
        PluginPackage::rrmdir($this->dir);
        foreach (glob(PluginPackage::stagingRoot().'/*/meta.json') ?: [] as $f) {
            if (in_array(json_decode((string) file_get_contents($f), true)['manifest']['id'] ?? null, ['catdemo', 'other', 'geheim'], true)) {
                PluginPackage::rrmdir(dirname($f));
            }
        }
        foreach (glob(storage_path('app/plugin-backup/catdemo-*'), GLOB_ONLYDIR) ?: [] as $d) {
            PluginPackage::rrmdir($d);
        }
        Plugins::flush();
        parent::tearDown();
    }

    private function admin(): User
    {
        return User::create(['username' => 'test-'.Str::random(8), 'name' => 'Test '.Str::random(4), 'email' => Str::random(6).'@example.test', 'tier' => 'admin']);
    }

    private function manifest(string $id, string $version): array
    {
        return ['id' => $id, 'name' => ucfirst($id).' offiziell', 'version' => $version, 'description' => 'Beispiel', 'entry' => 'index.php',
            'scopes' => ['user:self'], 'permissions' => ['view' => 'nutzen']];
    }

    private function zip(array $manifest): string
    {
        $file = tempnam(sys_get_temp_dir(), 'ecz').'.zip';
        $z = new ZipArchive;
        $z->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $z->addFromString('plugin.json', json_encode($manifest));
        $z->addFromString('index.php', '<?php echo "Hallo";');
        $z->close();

        return $file;
    }

    /** Organisation mit einem Plugin-Repository (catdemo, Release v1.2.0), einem ohne Topic und einem archivierten. */
    private function fakeOrg(string $version = '1.2.0'): void
    {
        $repo = fn ($name, $topics, $extra = []) => $extra + ['full_name' => "easychurch-ch/{$name}", 'name' => $name, 'html_url' => "https://github.com/easychurch-ch/{$name}",
            'description' => "Plugin {$name}", 'topics' => $topics, 'private' => false, 'archived' => false, 'fork' => false];
        $this->github = [
            self::API.'/orgs/easychurch-ch/repos?type=public&per_page=100' => [
                $repo('easychurch', []), $repo('easychurch-catdemo', ['easychurch-plugin']), $repo('easychurch-alt', ['easychurch-plugin'], ['archived' => true]),
                $repo('easychurch-other', []), $repo('easychurch-website', []),
            ],
            // ohne Topic, aber mit plugin.json im Release: zählt auch; easychurch-website ohne plugin.json nicht
            self::API.'/repos/easychurch-ch/easychurch-other/releases/latest' => ['tag_name' => 'v0.1.0', 'assets' => []],
            self::API.'/repos/easychurch-ch/easychurch-other/contents/plugin.json?ref=v0.1.0' => ['content' => base64_encode(json_encode($this->manifest('other', '0.1.0')))],
            self::API.'/repos/easychurch-ch/easychurch-website/releases/latest' => ['tag_name' => 'v1.0.0', 'assets' => []],
            self::API.'/repos/easychurch-ch/easychurch-catdemo/releases/latest' => ['tag_name' => "v{$version}", 'published_at' => '2026-12-20T10:00:00Z',
                'assets' => [['name' => "catdemo-{$version}.zip", 'url' => self::API.'/repos/easychurch-ch/easychurch-catdemo/releases/assets/7']]],
            self::API.'/repos/easychurch-ch/easychurch-catdemo/contents/plugin.json?ref=v'.$version => ['content' => base64_encode(json_encode($this->manifest('catdemo', $version)))],
            self::API.'/repos/easychurch-ch/easychurch-catdemo/releases/assets/7' => (string) file_get_contents($this->zip($this->manifest('catdemo', $version))),
        ];
    }

    private function installFromZip(string $id, string $version): object
    {
        $staged = PluginPackage::fromZip($this->zip($this->manifest($id, $version)), "{$id}.zip");
        Plugins::install(PluginPackage::load($staged['token']), ['user:self'], $this->admin());
        Plugins::flush();

        return Plugins::find($id);
    }

    public function test_lists_only_public_repositories_with_topic(): void
    {
        $this->fakeOrg();
        $s = PluginCatalog::refresh();
        $this->assertNull($s['error']);
        $this->assertSame(['easychurch-ch/easychurch-catdemo', 'easychurch-ch/easychurch-other'], array_column($s['items'], 'repo'));
        $this->assertSame(['catdemo', 'Catdemo offiziell', '1.2.0'], [$s['items'][0]['id'], $s['items'][0]['name'], $s['items'][0]['version']]);

        $this->actingAs($this->admin())->get('/admin/plugins')->assertOk()
            ->assertSeeInOrder(['Installierte Plugins', 'Offizielle Plugins', 'Aus GitHub hinzufügen', 'Catdemo offiziell', 'Installieren']);
    }

    public function test_install_from_catalog_uses_latest_release(): void
    {
        $this->fakeOrg();
        PluginCatalog::refresh();
        $admin = $this->admin();
        $res = $this->actingAs($admin)->post('/admin/plugins/stage', ['source' => 'git', 'repo' => 'easychurch-ch/easychurch-catdemo']);
        $token = basename(parse_url($res->headers->get('Location'), PHP_URL_PATH));
        $this->actingAs($admin)->post('/admin/plugins/staged/'.$token, ['scopes' => ['user:self']])->assertRedirect('/admin/plugins/catdemo');
        Plugins::flush();
        $p = Plugins::find('catdemo');
        $this->assertSame(['1.2.0', 'git', 'easychurch-ch/easychurch-catdemo'], [$p->version, $p->source_type, $p->source_repo]);

        $this->actingAs($admin)->get('/admin/plugins')->assertOk()->assertSee('installiert 1.2.0')->assertDontSee('Neue Versionen');
    }

    public function test_zip_installation_gets_update_from_official_source(): void
    {
        $p = $this->installFromZip('catdemo', '1.0.0');
        $this->assertNull(Plugins::updateRepo($p));
        $this->fakeOrg('1.2.0');
        PluginCatalog::refresh();
        $p = Plugins::find('catdemo');
        $this->assertSame('1.2.0', Plugins::updateAvailable($p));
        $this->assertSame('easychurch-ch/easychurch-catdemo', Plugins::updateRepo($p));
        $admin = $this->admin();
        Todos::flush();
        $this->assertSame(1, Todos::forRoute($admin, 'admin.plugins')['count'] ?? null);

        $this->actingAs($admin)->get('/admin/plugins')->assertOk()->assertSeeInOrder(['Neue Versionen', 'Catdemo offiziell', '1.0.0', '1.2.0', 'Update']);

        $res = $this->actingAs($admin)->post('/admin/plugins/catdemo/update');
        $token = basename(parse_url($res->headers->get('Location'), PHP_URL_PATH));
        $this->actingAs($admin)->get('/admin/plugins/staged/'.$token)->assertOk()->assertSee('easychurch-ch/easychurch-catdemo @ v1.2.0');
        $this->actingAs($admin)->post('/admin/plugins/staged/'.$token, ['scopes' => ['user:self']])->assertRedirect('/admin/plugins/catdemo');
        Plugins::flush();
        $p = Plugins::find('catdemo');
        $this->assertSame(['1.2.0', 'git', 'easychurch-ch/easychurch-catdemo'], [$p->version, $p->source_type, $p->source_repo]);
        $this->assertNull(Plugins::updateAvailable($p));
    }

    public function test_plugin_from_other_repository_is_not_touched(): void
    {
        $this->installFromZip('catdemo', '1.0.0');
        DB::table('core_plugins')->where('id', 'catdemo')->update(['source_type' => 'git', 'source_repo' => 'jemand/eigenes-catdemo', 'latest_version' => null]);
        Plugins::flush();
        $this->fakeOrg();
        PluginCatalog::refresh();
        $p = Plugins::find('catdemo');
        $this->assertNull($p->latest_version);
        $this->assertSame('jemand/eigenes-catdemo', Plugins::updateRepo($p));
    }

    public function test_errors_keep_old_list_and_empty_owner_turns_it_off(): void
    {
        $this->fakeOrg();
        PluginCatalog::refresh();
        $this->github = [];
        $s = PluginCatalog::refresh();
        $this->assertStringContainsString('easychurch-ch', (string) $s['error']);
        $this->assertCount(2, $s['items']);

        config(['easychurch.plugin_catalog' => '']);
        $this->assertNull(PluginCatalog::url());
        $this->assertFalse(PluginCatalog::stale());
        $this->actingAs($this->admin())->get('/admin/plugins')->assertOk()->assertSee('Ausgeschaltet');
    }

    /** Wie fakeOrg(), dazu ein privates Plugin, das nur mit Token zu sehen ist. */
    private function fakePrivate(): void
    {
        $this->fakeOrg();
        $repo = 'easychurch-ch/easychurch-geheim';
        $this->github += [
            self::API.'/orgs/easychurch-ch/repos?type=private&per_page=100' => [['full_name' => $repo, 'name' => 'easychurch-geheim', 'html_url' => "https://github.com/{$repo}", 'topics' => [], 'private' => true]],
            self::API."/repos/{$repo}/releases/latest" => ['tag_name' => 'v0.1.0', 'assets' => [['name' => 'geheim.zip', 'url' => self::API."/repos/{$repo}/releases/assets/9"]]],
            self::API."/repos/{$repo}/contents/plugin.json?ref=v0.1.0" => ['content' => base64_encode(json_encode($this->manifest('geheim', '0.1.0')))],
            self::API."/repos/{$repo}/releases/assets/9" => (string) file_get_contents($this->zip($this->manifest('geheim', '0.1.0'))),
        ];
    }

    public function test_private_plugins_appear_with_token_and_token_is_never_shown(): void
    {
        $this->fakePrivate();
        $admin = $this->admin();
        $this->assertNotContains('geheim', array_column(PluginCatalog::refresh()['items'], 'id'));

        $this->actingAs($admin)->put('/admin/plugins/github/token', ['github_token' => self::TOKEN])
            ->assertRedirect(route('admin.plugins').'#plugin-official')->assertSessionHas('status');
        $this->assertSame(self::TOKEN, GitHubToken::get());
        $this->assertStringNotContainsString(self::TOKEN, (string) DB::table('core_settings')->where('key', GitHubToken::KEY)->value('value'));
        $this->assertStringNotContainsString(self::TOKEN, DB::table('core_audit_log')->orderByDesc('id')->limit(20)->get()->toJson());
        $this->actingAs($admin)->get('/admin/plugins')->assertOk()->assertSee('Geheim offiziell')->assertSeeInOrder(['Catdemo offiziell', 'Other offiziell', 'Geheim offiziell', 'nicht veröffentlicht'])->assertSee('Der Token sieht ein privates Repository')->assertSee('Gespeichert am')->assertDontSee(self::TOKEN);

        $res = $this->actingAs($admin)->post('/admin/plugins/stage', ['source' => 'git', 'repo' => 'easychurch-ch/easychurch-geheim'])->assertSessionMissing('error');
        PluginPackage::discard(basename(parse_url($res->headers->get('Location'), PHP_URL_PATH)));

        $this->actingAs($admin)->delete('/admin/plugins/github/token')->assertSessionHas('status');
        $this->assertNull(GitHubToken::get());
        $this->assertNotContains('geheim', array_column(PluginCatalog::items(), 'id'));
    }

    public function test_rejected_token_is_not_saved_and_not_flashed(): void
    {
        $this->fakePrivate();
        $bad = 'github_pat_falsch_1234567890';
        $this->actingAs($this->admin())->put('/admin/plugins/github/token', ['github_token' => $bad])->assertSessionHas('error');
        $this->assertNull(GitHubToken::get());
        $this->assertStringNotContainsString($bad, json_encode(session()->all()));
        $this->actingAs($this->admin())->put('/admin/plugins/github/token', ['github_token' => 'kurz'])->assertSessionHas('error');
        $this->assertNull(GitHubToken::get());
    }

    public function test_expired_token_keeps_public_plugins_and_reports_it(): void
    {
        $this->fakePrivate();
        config(['easychurch.plugin_token' => 'github_pat_abgelaufen_123456']);
        $s = PluginCatalog::refresh();
        $this->assertNull($s['error']);
        $this->assertStringContainsString('Token', (string) $s['token_error']);
        $this->assertSame(['catdemo', 'other'], array_column($s['items'], 'id'));
        $this->actingAs($this->admin())->get('/admin/plugins')->assertOk()->assertSee('Token ansehen und ersetzen')->assertDontSee('abgelaufen_123456');
    }

    public function test_env_token_wins_and_only_plugin_admins_may_change_it(): void
    {
        $this->fakePrivate();
        GitHubToken::save(self::TOKEN);
        config(['easychurch.update_token' => 'update']);
        $this->assertSame(['settings', self::TOKEN], [GitHubToken::source(), GitHubToken::get()]);
        config(['easychurch.plugin_token' => 'aus-der-env']);
        $this->assertSame(['env', 'aus-der-env'], [GitHubToken::source(), GitHubToken::get()]);

        $user = User::create(['username' => 'test-'.Str::random(8), 'name' => 'Test', 'email' => Str::random(6).'@example.test', 'tier' => 'member']);
        $this->actingAs($user)->put('/admin/plugins/github/token', ['github_token' => self::TOKEN])->assertForbidden();
        $this->actingAs($user)->delete('/admin/plugins/github/token')->assertForbidden();
    }

    public function test_token_without_access_is_reported(): void
    {
        $this->fakePrivate();
        config(['easychurch.plugin_token' => self::TOKEN]);
        $list = self::API.'/orgs/easychurch-ch/repos?type=private&per_page=100';
        $private = $this->github[$list];

        // Gültiger Token, der die Organisation nicht umfasst: öffentliche bleiben, dazu eine klare Meldung
        $this->github[$list] = [];
        $s = PluginCatalog::refresh();
        $this->assertSame(['catdemo', 'other'], array_column($s['items'], 'id'));
        $this->assertStringContainsString('Resource owner', (string) $s['token_error']);
        $this->actingAs($this->admin())->post('/admin/plugins/catalog')->assertSessionHas('error');

        // Nur über /user/repos sichtbar; fremde private Repositories zählen nicht
        $this->github[self::API.'/user/repos?visibility=private&per_page=100'] = [...$private, ['full_name' => 'jemand/easychurch-fremd', 'name' => 'easychurch-fremd', 'private' => true]];
        $s = PluginCatalog::refresh();
        $this->assertNull($s['token_error']);
        $this->assertSame([1, ['catdemo', 'other', 'geheim']], [$s['private_repos'], array_column($s['items'], 'id')]);

        // Repository sichtbar, aber ohne Recht «Contents»
        $this->github = array_filter($this->github, fn ($u) => ! str_contains($u, '/repos/easychurch-ch/easychurch-geheim'), ARRAY_FILTER_USE_KEY);
        $s = PluginCatalog::refresh();
        $this->assertStringContainsString('Contents', (string) $s['items'][2]['error']);
        // Lesbar, aber kein Plugin: nicht in der Liste
        $this->github[self::API.'/repos/easychurch-ch/easychurch-geheim/contents'] = [['name' => 'README.md']];
        $this->assertCount(2, PluginCatalog::refresh()['items']);
    }
}
