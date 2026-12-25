<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Navigation;
use App\Support\Permissions;
use App\Support\Security\LibraryCheck;
use App\Support\Security\PhpFunctions;
use App\Support\Security\PortChecks;
use App\Support\Security\SecurityCheck;
use App\Support\Security\ServerChecks;
use App\Support\Security\SynologyChecks;
use App\Support\Security\WebChecks;
use App\Support\Settings;
use App\Support\Todos;
use App\Support\TwoFactor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Administration → System → Sicherheitsprüfung: automatische Prüfungen, Blick von aussen, Punkte zum Bestätigen. */
class SecurityCheckTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('core_settings')->where('key', 'like', 'security_%')->delete();
        Permissions::flush();
        Settings::flush();
        Todos::flush();
        Cache::forget('security.external');
        config(['app.url' => 'https://portal.example.ch/easychurch']);
    }

    private function user(string $tier = 'admin', string $level = 'employee'): User
    {
        $u = new User;
        $u->forceFill(['username' => 'sec-'.Str::random(8), 'name' => 'Sina Sicher', 'tier' => $tier, 'level' => $level])->save();

        return $u;
    }

    /** Neue Antworten statt der bisherigen. */
    private function fake(array $answers): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake($answers);
    }

    private function resolvesTo(?string $ip): void
    {
        $this->mock(PortChecks::class)->shouldReceive('resolve')->andReturn($ip);
    }

    /** @param list<int> $open */
    private function ports(array $open): callable
    {
        return fn ($r) => Http::response(['error' => false, 'msg' => null, 'host' => $r['host'], 'check' => array_map(fn ($p) => ['port' => $p, 'status' => in_array($p, $open, true)], $r['ports'])]);
    }

    private function dsm(array $answers): void
    {
        foreach (['sso_provider' => 'oidc', 'oidc_issuer' => 'https://nas.example.ch/webman/sso', 'synology_api_user' => 'leser', 'synology_api_password' => Crypt::encryptString('geheim-12345')] as $k => $v) {
            Settings::set('auth', $k, $v, null, true);
        }
        $this->fake(['nas.example.ch/*' => function ($r) use ($answers) {
            $d = $r->data();
            if ($d['api'] === 'SYNO.API.Auth') {
                return Http::response(['success' => true, 'data' => ['sid' => 'S']]);
            }
            $a = $answers[$d['api']] ?? null;

            return Http::response($a === null ? ['success' => false, 'error' => ['code' => 102]] : ['success' => true, 'data' => $a]);
        }]);
    }

    public function test_nur_mit_recht_system_auch_zum_ansehen(): void
    {
        $admin = $this->user();
        $this->actingAs($admin)->get('/admin/security')->assertOk()->assertSee('Noch nie geprüft')->assertSee(PhpFunctions::line());
        $this->assertSame(['Übersicht', 'Einstellungen', 'Geplante Aufgaben', 'Sicherheitsprüfung', 'Danger Zone'], array_column(Navigation::for($admin)['tabs'], 'label'));

        // Angestellte und Gemeindeleitung sehen die übrige Systemadministration, diese Seite nicht
        $this->actingAs($this->user('staff'))->get('/admin/system')->assertOk()->assertDontSee('Sicherheitsprüfung');
        $this->get('/admin/security')->assertForbidden();
        foreach ([['post', 'run'], ['post', 'external'], ['put', 'hosting'], ['put', 'checklist']] as [$m, $path]) {
            $this->$m('/admin/security/'.$path)->assertForbidden();
        }
    }

    public function test_pruefung_speichert_ergebnis_ohne_protokoll_der_befunde(): void
    {
        $this->fake(['*' => Http::response('', 404)]);
        config(['app.debug' => true]);
        SecurityCheck::store('security_hosting', 'provider');
        $this->actingAs($this->user())->post('/admin/security/run')->assertRedirect();
        $f = SecurityCheck::findings();
        $this->assertSame('fail', $f['app.debug']['status']);
        $this->assertSame('ok', $f['web.files']['status']);
        $this->assertArrayNotHasKey('syno.access', $f);
        $log = DB::table('core_audit_log')->where('entity', 'security_check')->orderByDesc('id')->first();
        $this->assertSame(['checked', null], [$log->action, $log->diff]);
        $this->get('/admin/security')->assertOk()->assertSee('APP_DEBUG ist ein');
        $this->assertSame([], glob(storage_path('app/pruefung-*')), 'Testdatei wieder gelöscht');
    }

    public function test_abrufbare_dateien_und_unerreichbare_adresse(): void
    {
        $file = fn () => collect(WebChecks::run())->keyBy('key')['web.files'];
        $this->fake(['*/.env' => Http::response("APP_NAME=x\nAPP_KEY=base64:geheim"), '*' => Http::response('', 404)]);
        $this->assertSame('fail', $file()['status']);
        $this->assertStringNotContainsString('base64', json_encode($file()));

        $this->fake(['*' => Http::response('<html>Anmelden</html>')]);   // Anmeldeseite statt der Datei ist in Ordnung
        $this->assertSame('ok', $file()['status']);

        $this->fake(['*' => fn () => throw new ConnectionException('timeout')]);
        $this->assertSame('unknown', $file()['status'], 'nicht erreichbar ist nie bestanden');
    }

    public function test_php_version_und_datenbankrechte(): void
    {
        $this->travelTo('2026-12-24');
        $this->assertSame(['fail', 'warn', 'ok', 'unknown'], array_map(fn ($v) => ServerChecks::phpVersion($v, $v.'.1')['status'], ['8.1', '8.2', '8.4', '9.9']));
        $this->travelTo('2027-01-01 08:00');
        $this->assertSame('fail', ServerChecks::phpVersion('8.2', '8.2.37')['status']);

        $this->assertFalse(ServerChecks::wideGrants(["GRANT USAGE ON *.* TO `e`@`localhost` IDENTIFIED BY PASSWORD 'x'", 'GRANT ALL PRIVILEGES ON `easychurch`.* TO `e`@`localhost`']));
        $this->assertTrue(ServerChecks::wideGrants(['GRANT ALL PRIVILEGES ON *.* TO `root`@`localhost`']));
    }

    public function test_zweiter_faktor_bei_administratoren_mit_passwort(): void
    {
        DB::table('core_two_factor')->delete();
        $local = $this->user();
        $local->forceFill(['username' => '0-lokal', 'is_local' => true, 'password' => 'x'])->save();
        $sso = $this->user();
        $sso->forceFill(['username' => '0-sso', 'password' => null])->save();
        $check = fn () => collect(ServerChecks::app())->keyBy('key')['app.2fa'];
        $this->assertSame('warn', $check()['status']);
        $this->assertStringContainsString('0-lokal', $check()['info']);
        $this->assertStringNotContainsString('0-sso', $check()['info']);

        TwoFactor::enable($local, TwoFactor::newSecret(), 1);
        $this->assertStringNotContainsString('0-lokal', $check()['info']);
    }

    public function test_reverse_proxy_ohne_vertrauen_wird_gemeldet(): void
    {
        $check = function (string $from) {
            $this->fake(['*' => Http::response('', 404)]);
            $this->actingAs($this->user())->withServerVariables(['REMOTE_ADDR' => $from])->withHeader('X-Forwarded-For', '203.0.113.7')->post('/admin/security/run')->assertRedirect();

            return SecurityCheck::findings()['app.proxy']['status'];
        };
        $this->assertSame('ok', $check('127.0.0.1'));
        $this->assertSame('warn', $check('192.168.1.10'));
    }

    public function test_sperrliste_enthaelt_nichts_noetiges(): void
    {
        $this->assertSame([], array_intersect(PhpFunctions::BLOCK, array_keys(PhpFunctions::REQUIRED + PhpFunctions::OPTIONAL)));
        // easychurch, Installer und Updater rufen nichts aus der Sperrliste auf
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS));
        $calls = [];
        foreach ([...array_keys(iterator_to_array($files)), ...glob(base_path('installer/*.php'))] as $f) {
            $tokens = array_values(array_filter(token_get_all((string) file_get_contents($f)), fn ($t) => ! is_array($t) || $t[0] !== T_WHITESPACE));
            foreach ($tokens as $i => $t) {
                $before = $tokens[$i - 1][0] ?? null;
                if (is_array($t) && in_array($t[0], [T_STRING, T_NAME_FULLY_QUALIFIED], true) && ($tokens[$i + 1] ?? null) === '(' && ! in_array($before, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW], true)) {
                    $calls[strtolower(ltrim($t[1], '\\'))] = basename($f);
                }
            }
        }
        $this->assertArrayHasKey('curl_exec', $calls);
        $this->assertSame([], array_intersect_key($calls, array_flip(PhpFunctions::BLOCK)));
    }

    public function test_offene_ports_von_aussen(): void
    {
        $this->resolvesTo('93.184.215.14');
        SecurityCheck::store('security_hosting', 'synology');
        $this->fake(['portchecker.io/*' => $this->ports([443, 5001]), 'internetdb.shodan.io/*' => Http::response(['detail' => 'No information available'], 404)]);
        $this->actingAs($this->user())->post('/admin/security/external')->assertSessionHas('status');
        $f = SecurityCheck::findings();
        $this->assertSame('fail', $f['ext.ports']['status']);
        $this->assertStringContainsString('5001 DSM', $f['ext.ports']['info']);
        $this->assertSame('ok', $f['ext.shodan']['status']);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'portchecker.io') && $r['host'] === '93.184.215.14' && ! str_contains($r->body(), 'example.ch'));
        $this->post('/admin/security/external')->assertSessionHas('error');   // höchstens einmal pro Minute
        Http::assertSentCount(2);

        config(['app.url' => 'https://neu.example.ch']);   // Ergebnisse gelten nur für die geprüfte Adresse
        $this->assertArrayNotHasKey('ext.ports', SecurityCheck::findings());
    }

    public function test_ports_ohne_gegenprobe_sind_nicht_bestanden(): void
    {
        $this->resolvesTo('93.184.215.14');
        foreach ([[$this->ports([]), 'unknown'], [fn () => Http::response('Fehler', 502), 'unknown'], [$this->ports([443, 80]), 'ok']] as [$answer, $expected]) {
            $this->fake(['portchecker.io/*' => $answer, 'internetdb.shodan.io/*' => fn () => Http::response('', 500)]);
            $r = array_column(PortChecks::run('synology'), 'status', 'key');
            $this->assertSame([$expected, 'unknown'], [$r['ext.ports'], $r['ext.shodan']]);
        }
    }

    public function test_interne_adresse_geht_nie_an_fremde_dienste(): void
    {
        $this->fake([]);
        foreach (['http://localhost/easychurch', 'https://192.168.1.5', 'http://100.101.1.1', 'https://nas.local', 'http://[::1]'] as $url) {
            config(['app.url' => $url]);
            $this->assertNull(PortChecks::host(), $url);
            $this->assertSame('unknown', PortChecks::run('synology')[0]['status']);
        }
        $this->actingAs($this->user())->post('/admin/security/external')->assertSessionHas('error');
        Http::assertNothingSent();
    }

    public function test_synology_wird_gelesen_und_unbekanntes_bleibt_offen(): void
    {
        $this->dsm([
            'SYNO.DSM.Info' => ['version_string' => 'DSM 7.2.2-72806 Update 11'],
            'SYNO.Core.Terminal' => ['enable_ssh' => true, 'enable_telnet' => false],
            'SYNO.Core.Security.Firewall' => ['enable_firewall' => true],
            'SYNO.Core.QuickConnect' => ['etwas' => 'anderes'],
            'SYNO.Core.User' => ['users' => [['name' => 'admin', 'expired' => 'normal'], ['name' => 'guest', 'expired' => 'now']], 'total' => 2],
            'SYNO.Core.Group.Member' => ['users' => [['name' => 'rene']]],
        ]);
        $f = collect(SynologyChecks::run())->keyBy('key');
        $this->assertSame(['warn', 'ok', 'ok', 'unknown', 'unknown', 'unknown', 'fail', 'ok'],
            array_map(fn ($k) => $f[$k]['status'], ['syno.ssh', 'syno.telnet', 'syno.firewall', 'syno.quickconnect', 'syno.ftp', 'syno.update', 'syno.accounts', 'syno.admins']));
        $methods = Http::recorded()->map(fn ($p) => $p[0]->data()['method'])->unique()->sort()->values()->all();
        $this->assertSame([], array_diff($methods, ['login', 'logout', 'get', 'getinfo', 'check', 'list']), 'nur lesen');

        // Was die Synology beantwortet hat, muss niemand mehr bestätigen; der Rest steht in der Liste
        SecurityCheck::store('security_hosting', 'synology');
        SecurityCheck::store('security_check', ['at' => now()->toDateTimeString(), 'areas' => ['synology' => $f->values()->all()]]);
        $keys = array_column(SecurityCheck::checklist()['Synology'], 'key');
        $this->assertNotContains('syno.firewall', $keys);
        $this->assertContains('syno.quickconnect', $keys);
    }

    public function test_punkte_bestaetigen_und_wieder_faellig(): void
    {
        SecurityCheck::store('security_hosting', 'provider');
        $item = fn (string $key) => collect(SecurityCheck::checklist())->flatten(1)->firstWhere('key', $key);
        $this->assertNull($item('syno.firewall'), 'nur passende Punkte');
        $this->actingAs($this->user())->put('/admin/security/checklist', ['shown' => ['ops.log', 'ops.news', 'host.2fa'], 'done' => ['ops.log', 'ops.plan'], 'na' => ['ops.news']])->assertRedirect();
        $this->assertSame(['done', 'na', 'open', 'open'], array_map(fn ($k) => $item($k)['state'], ['ops.log', 'ops.news', 'host.2fa', 'ops.plan']));
        $this->assertSame('Sina Sicher', $item('ops.log')['by']);

        $this->travel(32)->days();
        $this->assertTrue($item('ops.log')['overdue']);
        $this->assertSame('na', $item('ops.news')['state']);
        // Anderes speichern lässt das letzte Datum des fälligen Punktes stehen
        $this->put('/admin/security/checklist', ['shown' => ['ops.log', 'host.2fa'], 'done' => ['host.2fa']]);
        $this->assertTrue($item('ops.log')['overdue']);
        $this->put('/admin/security/checklist', ['shown' => ['host.2fa']]);
        $this->assertSame('open', $item('host.2fa')['state']);
    }

    public function test_ampel(): void
    {
        $u = $this->user();
        $t = Todos::forRoute($u, 'admin.security');
        $this->assertSame([1, 'orange'], [$t['count'], $t['level']]);
        SecurityCheck::store('security_check', ['at' => now()->toDateTimeString(), 'areas' => ['app' => [['key' => 'app.debug', 'label' => 'x', 'status' => 'fail', 'info' => '', 'help' => '']]]]);
        Todos::flush();
        $this->assertSame('red', Todos::forRoute($u, 'admin.security')['level']);
        $this->assertNull(Todos::forRoute($this->user('staff'), 'admin.security'));
    }

    public function test_libraries_are_compared_with_known_advisories(): void
    {
        $advisory = fn (string $affected, ?string $severity) => ['affectedVersions' => $affected, 'severity' => $severity];
        $installed = ['easychurch' => ['a/a' => '1.2.0.0', 'b/b' => '2.0.0.0'], 'Kontaktkarten' => ['a/a' => '1.3.0.0']];
        $hits = LibraryCheck::match($installed, ['a/a' => [$advisory('>=1.0,<1.3|>=2.0,<2.1', 'low'), $advisory('<1.2.5', 'high')], 'b/b' => [$advisory('<2.0.0', 'critical')]]);

        $this->assertSame([['source' => 'easychurch', 'package' => 'a/a', 'version' => '1.2.0.0', 'severity' => 'high']], $hits);
    }

    public function test_daily_library_check_reports_known_vulnerability(): void
    {
        $version = LibraryCheck::installed()['easychurch']['laravel/framework'];
        $this->assertArrayNotHasKey('phpunit/phpunit', LibraryCheck::installed()['easychurch']);
        $this->assertSame('unknown', LibraryCheck::finding()['status']);

        $this->fake(['packagist.org/*' => Http::response(['advisories' => ['laravel/framework' => [['affectedVersions' => '<99.0', 'severity' => 'critical']]]])]);
        $this->artisan('easychurch:library-check')->assertSuccessful();
        Http::assertSent(fn ($r) => str_contains($r->body(), 'laravel') && ! str_contains($r->body(), $version) && ! str_contains($r->body(), 'portal.example.ch'));
        $this->assertSame('fail', LibraryCheck::finding()['status']);
        $this->assertSame(1, SecurityCheck::failures());
        $this->actingAs($this->user())->get(route('admin.security'))->assertOk()->assertSee('Bekannte Lücke in: laravel/framework (easychurch)');

        // Abfrage misslingt: der Fund bleibt stehen
        $this->fake(['packagist.org/*' => Http::response('', 503)]);
        $this->artisan('easychurch:library-check')->assertFailed();
        $this->assertSame('fail', LibraryCheck::finding()['status']);

        // Nach einem Update auf eine andere Version gilt er nicht mehr
        SecurityCheck::store('security_libraries', ['at' => now()->toDateTimeString(), 'hits' => [['source' => 'easychurch', 'package' => 'laravel/framework', 'version' => '1.0.0.0', 'severity' => 'critical']]]);
        $this->assertSame('ok', LibraryCheck::finding()['status']);

        // Zu lange keine Abfrage: keine Entwarnung
        SecurityCheck::store('security_libraries', ['at' => now()->subDays(4)->toDateTimeString(), 'hits' => []]);
        $this->assertSame('unknown', LibraryCheck::finding()['status']);
    }
}
