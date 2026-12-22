<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\People\Models\Person;
use App\Support\Permissions;
use App\Support\Settings;
use App\Support\SynologyHandshake;
use App\Support\SynologyUsers;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Administration → Benutzer → «Synology-Benutzer»: Tab nur bei SSO über eine Synology, Einlesen über die DSM-API, letztes Login. */
class SynologyUsersTest extends TestCase
{
    use DatabaseTransactions;

    private array $dsmUsers;

    private array $log;

    private array $errors = [];

    private array $urls = [];

    private int $loseSession = 0;

    private string $dsm = 'https://nas.example.test:5001';

    private array $admins = ['easychurch-reader', 'chef'];

    private array $deleteCalls = [];

    private ?string $undeletable = null;

    /** Handschlag mit festen Schlüsseln, gerechnet mit einer fremden Umsetzung (Python «noiseprotocol») */
    private const DSM_KEY = 'pOCSkrZRwni5dyxWn1-puxPZBrRqtoyd-dwrRAn4ogk';

    private const MESSAGE = 'Xf7dO2vUf2-ijuFdlp1bsOpTd01Ii9r53xxuASSz7yKuY_mKbtmszZHL6vSjsG3XHPNfOBmuChIvBckuB83Ua4pZmjQcI7zxIdSr99_bqNuKwVhWybKE7Ra2JGKHucDsrIK_o35983EhJvQZCVG5rJOoXQ';

    private const REPLY = 'rAGyIJ6GNU-4UyN7XeD0-rE8f8v0M6YcAZNpYX_s8QtiPSEDzrAd3YqCOkjA8ENR';

    private const HASHES = ['YA5K6ZQsOls43f9np4yEJTHPr8Iieg.MA', 'YA5K6ZQsodefFL7qb5tzupbkowaZ2g.MQ'];

    private bool $offersHandshake = true;

    private array $hashes = [];

    /** Ordner unter «homes»: Name => [erstellt, geändert, Dateien [Pfad => geändert]] */
    private array $homes = [];

    /** Ordner, die es gibt, aber die das DSM-Konto nicht sehen darf */
    private array $hiddenHomes = [];

    private bool $searchFinishes = true;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('core_synology_users')->delete();
        DB::table('core_settings')->where(['namespace' => 'auth', 'key' => 'synology_users_state'])->delete();
        Settings::flush();
        Settings::set('auth', 'sso_provider', 'oidc');
        Settings::set('auth', 'oidc_issuer', 'https://nas.example.test:5001/webman/sso');
        Settings::set('auth', 'synology_embed', false);
        Settings::set('auth', 'synology_url', null);
        Settings::set('auth', 'synology_api_user', 'easychurch-reader');
        Settings::set('auth', 'synology_api_password', Crypt::encryptString('geheim-test'), sensitive: true);
        $this->dsmUsers = [
            ['name' => 'Anna', 'description' => 'Anna Muster', 'email' => 'anna@example.test', 'expired' => 'normal'],
            ['name' => 'bruno', 'description' => '', 'email' => '', 'expired' => 'now'],
            ['name' => 'carla', 'description' => 'Carla Beispiel', 'email' => '', 'expired' => '2020/1/31'],
        ];
        $this->log = [
            $this->entry('2026/12/20 08:00:00', 'warn', 'bruno', 'User [bruno] from [10.0.0.1] failed to sign in to [DSM] via [password] due to authorization failure.'),
            $this->entry('2026/12/19 09:00:00', 'info', 'anna', 'User [anna] from [10.0.0.2] logged out the server via [DSM].'),
            $this->entry('2026/12/18 07:30:00', 'info', 'anna', 'User [anna] from [10.0.0.2] signed in to [DSM] successfully via [password].'),
            $this->entry('2025/01/02 03:04:05', 'info', 'bruno', 'User [bruno] from [10.0.0.1] signed in to [DSM] successfully via [password].'),
        ];
        app()->bind(SynologyHandshake::class, fn ($app, array $p) => new SynologyHandshake($p['responder'], '{"time":1797897600}', str_repeat("\x02", 32), str_repeat("\x03", 32)));
        Http::fake(function ($request) {
            $d = $request->data();
            $this->urls[] = $request->url();
            if (($d['api'] ?? '') !== 'SYNO.API.Auth') {   // wie DSM: Angaben als JSON, ausser der Sitzung
                foreach ($d as $k => $v) {
                    if (! in_array($k, ['api', 'method', 'version', '_sid'], true)) {
                        $d[$k] = json_decode((string) $v, true, 512, JSON_THROW_ON_ERROR);
                    }
                }
            }
            if ($request->url() !== $this->dsm.'/webapi/entry.cgi') {
                return Http::response('', 404);
            }
            if ($d['api'] === 'SYNO.API.Auth.UIConfig') {
                return Http::response(['success' => true, 'data' => []], 200, $this->offersHandshake ? ['Set-Cookie' => '_SSID='.self::DSM_KEY.'; path=/'] : []);
            }
            // wie DSM: Sitzung und Token (nur im Kopf der Anfrage) gehören zusammen, sonst Fehler 119
            if ($d['api'] !== 'SYNO.API.Auth' && (($d['_sid'] ?? '') !== 'sid-1' || ! $request->hasHeader('X-SYNO-TOKEN', 'tok-1') || $this->loseSession-- > 0)) {
                return Http::response(['success' => false, 'error' => ['code' => 119]]);
            }
            if ($code = $this->errors[$d['api'].'.'.$d['method']] ?? $this->errors[$d['api']] ?? null) {
                return Http::response(['success' => false, 'error' => ['code' => $code]]);
            }

            if ($hash = $request->header('X-SYNO-HASH')[0] ?? null) {
                $this->assertNotContains($hash, $this->hashes, 'Jede Nummer gilt nur einmal');
                $this->hashes[] = $hash;
            }
            if ($d['api'] === 'SYNO.Core.User' && $d['method'] === 'delete') {
                if (! $hash) {   // wie DSM: eingeschränkte Sitzung ohne Handschlag
                    return Http::response(['success' => false, 'error' => ['code' => 105]]);
                }
                $this->deleteCalls[] = $d['name'];
                if ($d['name'] !== $this->undeletable) {
                    $this->dsmUsers = array_values(array_filter($this->dsmUsers, fn ($u) => $u['name'] !== $d['name']));
                }

                return Http::response(['success' => true, 'data' => ['name' => $d['name']]]);
            }

            if (str_starts_with($d['api'], 'SYNO.FileStation.')) {
                return Http::response(['success' => true, 'data' => $this->fileStation($d)]);
            }

            return Http::response(['success' => true, 'data' => match ($d['api']) {
                'SYNO.API.Auth' => ['sid' => 'sid-1', 'synotoken' => 'tok-1']
                    + (($d['ik_message'] ?? '') === self::MESSAGE && (int) $d['version'] === 7 && $d['client'] === 'browser' ? ['ik_message' => self::REPLY] : []),
                'SYNO.Core.User.PasswordConfirm' => ['SynoConfirmPWToken' => 'pw-tok'],
                'SYNO.Core.Group.Member' => ['users' => array_map(fn ($n) => ['name' => $n], $this->admins)],
                'SYNO.Core.User' => ['total' => count($this->dsmUsers), 'users' => array_slice($this->dsmUsers, (int) $d['offset'], (int) $d['limit'])],
                'SYNO.Core.SyslogClient.Log' => ['total' => count($this->log), 'items' => array_slice($this->log, (int) $d['start'], (int) $d['limit'])],
            }]);
        });
    }

    /** File Station wie bei DSM 7: Ordner auflisten, einzeln nachfragen (408 = gibt es nicht, 407 = keine Berechtigung), Suche mit Sortierung */
    private function fileStation(array $d): array
    {
        $time = fn (string $c, string $m) => ['time' => ['crtime' => strtotime($c), 'mtime' => strtotime($m), 'atime' => time(), 'ctime' => time()]];
        $dir = fn (string $n) => ['name' => $n, 'path' => "/homes/{$n}", 'isdir' => true, 'additional' => $time(...array_slice($this->homes[$n], 0, 2))];

        return match ($d['api'].'.'.$d['method']) {
            'SYNO.FileStation.List.list' => ['total' => count($this->homes), 'files' => array_slice(array_map($dir, array_keys($this->homes)), $d['offset'], $d['limit'])],
            'SYNO.FileStation.List.getinfo' => ['files' => array_map(fn ($p) => ['path' => $p, 'code' => in_array(basename($p), $this->hiddenHomes, true) ? 407 : 408], $d['path'])],
            'SYNO.FileStation.Search.start' => ['taskid' => $d['folder_path']],
            'SYNO.FileStation.Search.list' => ['finished' => $this->searchFinishes, 'files' => collect($this->homes[basename($d['taskid'])][2])
                ->map(fn ($m, $p) => ['path' => $d['taskid'].'/'.$p, 'additional' => $time('2026-12-01', $m)])->values()->sortByDesc('additional.time.'.$d['sort_by'])->take($d['limit'])->values()->all()],
            default => [],
        };
    }

    private function entry(string $time, string $level, string $who, string $descr): array
    {
        return compact('time', 'level', 'who', 'descr') + ['logtype' => 'Connection'];
    }

    private function user(string $tier = 'admin', array $attrs = []): User
    {
        $u = User::create($attrs + ['username' => 'syu-'.Str::random(8), 'name' => 'Syu '.Str::random(4), 'tier' => $tier]);
        Permissions::flush();

        return $u;
    }

    private function lastLogin(string $username): ?string
    {
        return DB::table('core_synology_users')->where('username', $username)->value('last_login_at');
    }

    public function test_tab_only_with_synology_sso(): void
    {
        $admin = $this->user();
        $this->actingAs($admin)->get('/admin/users')->assertOk()->assertSee('Verwaltung easychurch-Benutzer')->assertSee(route('admin.users.synology'));
        $this->get('/admin/users/synology')->assertOk();

        Settings::set('auth', 'oidc_issuer', 'https://login.example.test/realms/x');   // anderer Anbieter
        $this->get('/admin/users')->assertOk()->assertSee('Verwaltung easychurch-Benutzer')->assertDontSee(route('admin.users.synology'));
        $this->get('/admin/users/synology')->assertNotFound();

        Settings::set('auth', 'oidc_issuer', 'https://nas.example.test:5001/webman/sso');
        Settings::set('auth', 'sso_provider', 'none');
        $this->get('/admin/users')->assertOk()->assertDontSee(route('admin.users.synology'));
        $this->get('/admin/users/synology')->assertNotFound();
        $this->get('/admin/users/synology/export')->assertNotFound();
    }

    public function test_needs_permission(): void
    {
        $this->actingAs($this->user('staff'))->get('/admin/users/synology')->assertForbidden();
        $this->post('/admin/users/synology/sync')->assertForbidden();
        $this->get('/admin/users/synology/export')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_sync_reads_users_and_last_successful_login(): void
    {
        $this->actingAs($this->user())->post('/admin/users/synology/sync')->assertRedirect()->assertSessionHas('status');
        $this->assertSame('2026-12-18 07:30:00', $this->lastLogin('Anna'));    // Abmeldung zählt nicht, Gross-/Kleinschreibung egal
        $this->assertSame('2025-01-02 03:04:05', $this->lastLogin('bruno'));   // Fehlversuch zählt nicht
        $this->assertNull($this->lastLogin('carla'));
        $this->assertEquals(['Anna' => 1, 'bruno' => 0, 'carla' => 0], DB::table('core_synology_users')->orderBy('username')->pluck('is_active', 'username')->all());
        $this->assertSame('2025-01-02 03:04:05', SynologyUsers::state()['log_since']);
        $this->get('/admin/users/synology')->assertOk()->assertSee('Anna Muster')->assertSee('18.12.2026 07:30')->assertSee('nie erfasst')->assertSee('02.01.2025');

        // Passwort nie in der Adresse
        Http::assertSent(fn ($r) => $r->method() === 'POST' && ! str_contains($r->url(), 'geheim') && ! str_contains($r->url(), '?'));
        Http::assertSent(fn ($r) => ($r->data()['method'] ?? '') === 'logout');
    }

    public function test_second_sync_keeps_old_logins_and_removes_deleted_users(): void
    {
        SynologyUsers::sync();
        $this->log = [$this->entry('2026/12/21 10:00:00', 'info', 'carla', 'User [carla] from [10.0.0.3] signed in to [DSM] successfully via [password].')];
        array_shift($this->dsmUsers);
        SynologyUsers::sync();
        $this->assertSame(['bruno', 'carla'], DB::table('core_synology_users')->orderBy('username')->pluck('username')->all());
        $this->assertSame('2025-01-02 03:04:05', $this->lastLogin('bruno'));
        $this->assertSame('2026-12-21 10:00:00', $this->lastLogin('carla'));
        $this->assertSame('2025-01-02 03:04:05', SynologyUsers::state()['log_since']);
    }

    public function test_reads_all_log_pages(): void
    {
        $this->log = [];
        for ($i = 0; $i < 2300; $i++) {
            $this->log[] = $this->entry(now()->startOfDay()->subMinutes($i)->format('Y/m/d H:i:s'), 'info', 'anna', 'signed in');
        }
        $this->log[] = $this->entry('2024/05/05 05:05:05', 'info', 'bruno', 'signed in');
        SynologyUsers::sync();
        $this->assertSame('2024-05-05 05:05:05', $this->lastLogin('bruno'));
    }

    public function test_later_easychurch_login_counts_and_activity_filter(): void
    {
        SynologyUsers::sync();
        $this->user('community', ['username' => 'bruno', 'oidc_sub' => 'sub-'.Str::random(8)])->forceFill(['last_login_at' => now()->subDay()])->save();
        $this->actingAs($this->user());
        $this->get('/admin/users/synology?f[activity]=recent')->assertOk()->assertSee('bruno')->assertSee(now()->subDay()->format('d.m.Y'));
        $this->get('/admin/users/synology?f[activity]=never')->assertOk()->assertSee('carla')->assertDontSee('bruno');
        $this->get('/admin/users/synology/export?format=csv&reset=1')->assertOk();
    }

    public function test_errors_keep_the_list(): void
    {
        SynologyUsers::sync();
        $this->errors = ['SYNO.API.Auth' => 403];
        $this->assertStringContainsString('2FA', SynologyUsers::sync()['error']);
        $this->assertSame(3, DB::table('core_synology_users')->count());

        // Ohne Recht auf das Protokoll: Liste kommt trotzdem, mit Hinweis
        $this->errors = ['SYNO.Core.SyslogClient.Log' => 105];
        $s = SynologyUsers::sync();
        $this->assertNull($s['error']);
        $this->assertStringContainsString('administrators', $s['log_error']);
        $this->assertSame('2026-12-18 07:30:00', $this->lastLogin('Anna'));
        $this->actingAs($this->user())->get('/admin/users/synology')->assertOk()->assertSee('Letztes Login unvollständig');
    }

    public function test_password_is_not_sent_without_https(): void
    {
        Settings::set('auth', 'oidc_issuer', 'http://nas.example.test:5000/webman/sso');
        $this->assertStringContainsString('https://', SynologyUsers::sync()['error']);
        Http::assertNothingSent();
    }

    public function test_home_folders_fill_missing_logins(): void
    {
        $mk = fn (string $u) => ['name' => $u, 'description' => '', 'email' => '', 'expired' => 'normal'];
        array_push($this->dsmUsers, $mk('dora'), $mk('emil'), $mk('fay'), $mk('chef'), $mk('gina'));
        $this->log[] = $this->entry('2025/01/01 03:04:05', 'info', 'gina', 'signed in');
        $this->homes = [
            'Anna' => ['2019-01-01', '2019-01-01', ['alt.txt' => '2026-12-20']],                    // Login im Protokoll geht vor
            'Carla' => ['2020-02-03 10:00', '2020-02-03 10:00', ['a/b/bild.jpg' => '2021-03-04 05:06:07', 'alt.txt' => '2001-01-01', 'kamera.jpg' => '2099-01-01', '#recycle/x' => '2022-01-01', '@eaDir/y' => '2023-01-01']],
            'dora' => ['2022-05-06 10:00', '2022-05-06 10:00', []],                                   // leer
        ];
        $this->hiddenHomes = ['fay'];
        $s = SynologyUsers::sync();
        $this->assertNull($s['home_error']);
        $this->assertSame(0, $s['home_open']);
        $rows = DB::table('core_synology_users')->get()->keyBy('username');
        $this->assertSame(['2020-02-03 10:00:00', '2021-03-04 05:06:07'], [$rows['carla']->home_created_at, $rows['carla']->home_active_at]);
        $this->assertNull($rows['Anna']->home_active_at);
        $this->assertNull($rows['dora']->home_active_at);
        $this->assertEquals(['Anna' => 1, 'bruno' => 0, 'carla' => 1, 'dora' => 1, 'emil' => 0, 'fay' => null, 'chef' => 0, 'gina' => 0], $rows->map->home_exists->all());
        $this->assertFalse(Http::recorded(fn ($r) => str_contains((string) ($r->data()['folder_path'] ?? ''), 'Anna'))->isNotEmpty());

        $this->actingAs($this->user());
        $this->get('/admin/users/synology')->assertOk()->assertSee('04.03.2021 05:06')->assertSee('Dateien im Home-Ordner')->assertSee('03.02.2020');
        // empfohlen: nur ohne Ordner, ohne Login, nicht geschützt und nicht unklar
        $csv = fn (string $f) => $this->get("/admin/users/synology/export?format=csv&f[advice]={$f}")->assertOk()->streamedContent();
        $delete = $csv('delete');
        $this->assertStringContainsString('emil', $delete);
        foreach (['Anna', 'bruno', 'carla', 'dora', 'fay', 'chef', 'gina'] as $n) {
            $this->assertStringNotContainsString($n, $delete);
        }
        $this->assertStringContainsString('gina', $csv('noHome'));
        $this->post('/admin/users/synology/delete', ['ids' => $this->ids('emil', 'carla')])->assertOk()->assertSee('kein Home-Ordner')->assertSee('(Dateien)');

        // eine Woche lang nicht nochmals durchsuchen
        $before = Http::recorded(fn ($r) => ($r->data()['method'] ?? '') === 'start')->count();
        SynologyUsers::sync();
        $this->assertCount($before, Http::recorded(fn ($r) => ($r->data()['method'] ?? '') === 'start'));
    }

    public function test_unfinished_or_unreadable_homes_never_recommend_deletion(): void
    {
        $this->assertStringContainsString('kein Ordner eines Benutzers', SynologyUsers::sync()['home_error']);   // «homes» leer
        $this->assertSame(0, DB::table('core_synology_users')->whereNotNull('home_exists')->count());

        $this->homes = ['carla' => ['2020-01-01', '2020-01-01', ['x' => '2021-01-01']]];
        $this->searchFinishes = false;
        $s = SynologyUsers::sync(1);
        $this->assertSame(1, $s['home_open']);
        $this->assertNull(DB::table('core_synology_users')->where('username', 'carla')->value('home_active_at'));
        $this->actingAs($this->user())->get('/admin/users/synology')->assertOk()->assertSee('Noch 1 Home-Ordner zu durchsuchen');

        $this->errors = ['SYNO.FileStation.List' => 407];
        $s = SynologyUsers::sync();
        $this->assertNull($s['error']);
        $this->assertStringContainsString('homes', $s['home_error']);
    }

    public function test_delete_uses_full_session(): void
    {
        SynologyUsers::sync();
        $this->assertSame([], $this->hashes);   // zum Lesen genügt die einfache Anmeldung

        $r = SynologyUsers::delete(['bruno'], $this->user());
        $this->assertSame(['bruno'], $r['deleted']);
        $this->assertSame(self::HASHES, array_slice($this->hashes, 0, 2));

        $this->offersHandshake = false;
        $r = SynologyUsers::delete(['carla'], $this->user());
        $this->assertSame([], $r['deleted']);
        $this->assertStringContainsString('eingeschränkte Sitzung', $r['failed']['carla']);
    }

    public function test_forged_handshake_reply_is_refused(): void
    {
        $h = new SynologyHandshake(SynologyHandshake::decode(self::DSM_KEY), 'x');
        $this->expectException(\RuntimeException::class);
        $h->finish(SynologyHandshake::decode(self::REPLY));
    }

    public function test_lost_session_is_retried_once(): void
    {
        $this->loseSession = 1;
        $this->assertNull(SynologyUsers::sync()['error']);
        $this->assertSame(3, DB::table('core_synology_users')->count());

        $this->loseSession = 2;
        $this->assertStringContainsString('119', SynologyUsers::sync()['error']);
        $this->assertCount(2 + 1 + 2, Http::recorded(fn ($r) => ($r->data()['method'] ?? '') === 'login'));   // zweiter Lauf: zweimal anmelden, dann aufgeben
    }

    /** DSM unter einem Unterpfad (…/login), auf der Hauptadresse läuft eine Website. */
    public function test_dsm_below_a_path(): void
    {
        $this->dsm = 'https://nas.example.test/login';
        Settings::set('auth', 'oidc_issuer', 'https://nas.example.test/login/webman/sso');
        Settings::set('auth', 'synology_url', 'https://nas.example.test');   // Adresse der Dienste, nicht von DSM
        $this->assertNull(SynologyUsers::sync()['error']);
        $this->assertSame(3, DB::table('core_synology_users')->count());
        $this->assertSame(['https://nas.example.test/login/webapi/entry.cgi'], array_values(array_unique($this->urls)));

        $this->dsm = 'https://anders.example.test';
        $this->assertStringContainsString('https://nas.example.test/login antwortet kein DSM', SynologyUsers::sync()['error']);
    }

    public function test_settings_store_password_encrypted_and_never_show_it(): void
    {
        $base = ['password_min' => 10, 'sso_provider' => 'oidc', 'oidc_issuer' => 'https://nas.example.test:5001/webman/sso', 'synology_users_present' => 1];
        $this->actingAs($this->user())->put('/admin/auth', $base + ['synology_api_user' => 'leser', 'synology_api_password' => 'neu-geheim-1'])->assertSessionHasNoErrors();
        $raw = (string) DB::table('core_settings')->where(['namespace' => 'auth', 'key' => 'synology_api_password'])->value('value');
        $this->assertStringNotContainsString('neu-geheim-1', $raw);
        $this->assertSame('neu-geheim-1', Crypt::decryptString(json_decode($raw)));
        $this->assertFalse(DB::table('core_audit_log')->where('diff', 'like', '%neu-geheim-1%')->exists());
        $this->get('/admin/auth')->assertOk()->assertSee('Synology-Benutzer anzeigen')->assertDontSee('neu-geheim-1');

        $this->put('/admin/auth', $base + ['synology_api_user' => 'leser', 'synology_api_password' => ''])->assertSessionHasNoErrors();
        $this->assertTrue(SynologyUsers::configured());      // leer = unverändert
        $this->put('/admin/auth', $base + ['synology_api_user' => ''])->assertSessionHasNoErrors();
        $this->assertFalse(SynologyUsers::configured());     // Konto entfernt = Passwort auch weg
        $this->assertNull(Settings::get('auth', 'synology_api_password'));
    }

    private function person(string $first, string $last, ?string $email = null, ?int $userId = null): Person
    {
        $p = Person::create(['first_name' => $first, 'last_name' => $last, 'status' => 'member', 'user_id' => $userId]);
        if ($email) {
            DB::table('people_contacts')->insert(['id' => (string) Str::uuid7(), 'person_id' => $p->id, 'type' => 'email', 'value' => $email, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $p;
    }

    /** @return list<int> */
    private function ids(string ...$names): array
    {
        return DB::table('core_synology_users')->whereIn('username', $names)->pluck('id')->all();
    }

    private function match(string $username): array
    {
        $r = DB::table('core_synology_users')->where('username', $username)->first();

        return [$r->person_id, $r->person_match];
    }

    public function test_person_match_by_account_email_and_name(): void
    {
        $x = 'Syntest'.Str::lower(Str::random(6));
        $mk = fn (string $u, string $name, string $email = '') => ['name' => $u, 'description' => $name, 'email' => $email, 'expired' => 'normal'];
        $this->dsmUsers = [
            $mk('konto', 'Ganz Anders'), $mk('beides', "Béa {$x}", "bea@{$x}.test"), $mk('mail', 'Unbekannt', strtoupper("mail@{$x}.test")), $mk('name', "{$x} Nora"),
            $mk('fritz', 'Fritz', "familie@{$x}.test"), $mk('familie', 'Familie', "familie@{$x}.test"), $mk('doppelt', "Dora {$x}"), $mk('niemand', "Niemand {$x}"),
        ];
        $u = $this->user('community', ['username' => 'Konto', 'oidc_sub' => 'sub-'.Str::random(8)]);
        $konto = $this->person('Kontra', $x, null, $u->id);
        $bea = $this->person('Bea', $x, "bea@{$x}.test");
        $mail = $this->person('Max', $x, "mail@{$x}.test");
        $nora = $this->person('Nora', $x);
        $fritz = $this->person('Fritz', $x, "familie@{$x}.test");
        $this->person('Frida', $x, "familie@{$x}.test");
        $this->person('Dora', $x);
        $this->person('Dora', $x);
        SynologyUsers::sync();
        $this->actingAs($this->user());
        $this->get('/admin/users/synology?per=250')->assertOk()->assertSee(route('people.show', $bea->id))->assertSee('E-Mail und Name')->assertSee('mehrere möglich');
        $this->assertSame([$konto->id, 'account'], $this->match('konto'));
        $this->assertSame([$bea->id, 'both'], $this->match('beides'));
        $this->assertSame([$mail->id, 'email'], $this->match('mail'));
        $this->assertSame([$nora->id, 'name'], $this->match('name'));
        $this->assertSame([$fritz->id, 'email'], $this->match('fritz'));
        $this->assertSame([null, 'ambiguous'], $this->match('familie'));
        $this->assertSame([null, 'ambiguous'], $this->match('doppelt'));
        $this->assertSame([null, 'none'], $this->match('niemand'));

        // filtern und sortieren wie jede Spalte
        $this->get('/admin/users/synology?f[person]=Nora&sort=person')->assertOk()->assertSee("{$x} Nora")->assertDontSee('niemand');
        $this->get('/admin/users/synology?f[personMatch]=none&sort=personMatch')->assertOk()->assertSee('niemand')->assertDontSee("{$x} Nora");

        // gelöschte Person fällt weg
        $nora->delete();
        $this->get('/admin/users/synology?reset=1')->assertOk();
        $this->assertSame([null, 'none'], $this->match('name'));
    }

    public function test_person_column_needs_people_permission(): void
    {
        $p = $this->person('Anna', 'Muster');
        SynologyUsers::sync();
        $staff = $this->user('staff');
        $role = (string) Str::uuid7();
        DB::table('core_roles')->insert(['id' => $role, 'name' => 'T '.Str::random(6), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('core_role_permissions')->insert(['role_id' => $role, 'permission_key' => 'admin.users']);
        DB::table('core_user_roles')->insert(['user_id' => $staff->id, 'role_id' => $role]);
        Permissions::flush();
        $this->actingAs($staff)->get('/admin/users/synology')->assertOk()->assertDontSee(route('people.show', $p->id))->assertDontSee('Person in Datenbank</')
            ->assertSee('Zur Anmeldung einladen')->assertDontSee('Auf der Synology löschen');
        $this->post('/admin/users/synology/delete', ['ids' => $this->ids('bruno')])->assertForbidden();
        $this->delete('/admin/users/synology', ['ids' => $this->ids('bruno'), 'confirm' => 1])->assertForbidden();
        $this->assertSame([], $this->deleteCalls);
    }

    public function test_delete_with_confirmation_and_protected_accounts(): void
    {
        foreach (['admin', 'chef', 'easychurch-reader'] as $n) {
            $this->dsmUsers[] = ['name' => $n, 'description' => '', 'email' => '', 'expired' => 'normal'];
        }
        SynologyUsers::sync();
        $this->actingAs($this->user('admin', ['username' => 'carla']));
        $ids = $this->ids('Anna', 'bruno', 'carla', 'admin', 'chef', 'easychurch-reader');
        $this->post('/admin/users/synology/delete', ['ids' => $ids])->assertOk()->assertSee('2 Benutzer')->assertSee('Administrator der Synology')->assertSee('Systemkonto')->assertSee('das eigene Konto');
        $this->assertSame([], $this->deleteCalls);

        $this->delete('/admin/users/synology', ['ids' => $ids])->assertRedirect(route('admin.users.synology'))->assertSessionHasErrors('delete');   // nicht bestätigt
        $this->assertSame([], $this->deleteCalls);

        $this->undeletable = 'bruno';   // Synology meldet Erfolg, der Benutzer bleibt aber
        $this->delete('/admin/users/synology', ['ids' => $ids, 'confirm' => 1])->assertRedirect(route('admin.users.synology'))
            ->assertSessionHas('status', '1 Benutzer auf der Synology gelöscht.')->assertSessionHasErrors('bulk');
        $this->assertEqualsCanonicalizing(['Anna', 'bruno'], $this->deleteCalls);
        $this->assertSame([], $this->ids('Anna'));
        $this->assertCount(5, $this->ids('bruno', 'carla', 'admin', 'chef', 'easychurch-reader'));
        $this->assertTrue(DB::table('core_audit_log')->where(['entity' => 'synology_user', 'entity_id' => 'Anna', 'action' => 'deleted'])->exists());
    }

    public function test_nothing_is_deleted_without_knowing_the_administrators(): void
    {
        SynologyUsers::sync();
        $this->admins = [];
        $this->actingAs($this->user());
        $this->delete('/admin/users/synology', ['ids' => $this->ids('bruno'), 'confirm' => 1])->assertSessionHasErrors('delete');
        $this->errors = ['SYNO.Core.Group.Member' => 105];
        $this->delete('/admin/users/synology', ['ids' => $this->ids('bruno'), 'confirm' => 1])->assertSessionHasErrors('delete');
        $this->post('/admin/users/synology/delete', ['ids' => $this->ids('bruno')])->assertRedirect()->assertSessionHasErrors('delete');
        $this->assertSame([], $this->deleteCalls);
    }

    public function test_invite_selected_users(): void
    {
        $this->dsmUsers = [
            ['name' => 'anna', 'description' => 'Anna Muster', 'email' => 'anna@example.test', 'expired' => 'normal'],
            ['name' => 'bruno', 'description' => '', 'email' => 'bruno@example.test', 'expired' => 'now'],
            ['name' => 'carla', 'description' => 'Carla Ohnemail', 'email' => '', 'expired' => 'normal'],
            ['name' => 'dora', 'description' => 'Dora', 'email' => 'dora@example.test', 'expired' => 'normal'],
            ['name' => 'emil', 'description' => 'Emil Personenmail', 'email' => '', 'expired' => 'normal'],
        ];
        $this->person('Emil', 'Personenmail', 'emil.person@example.test');
        $this->user('community', ['username' => 'dora', 'oidc_sub' => 'sub-'.Str::random(8)]);
        SynologyUsers::sync();
        $this->actingAs($this->user());
        $this->post('/admin/users/synology/invite', [])->assertSessionHasErrors('ids');
        $this->post('/admin/users/synology/invite', ['ids' => $this->ids('anna', 'bruno', 'carla', 'dora', 'emil')])->assertSessionHasErrors('bulk')
            ->assertSessionHas('status', fn ($s) => str_starts_with($s, '2 Einladungen verschickt.'));
        $skipped = session('errors')->first('bulk');
        foreach (['bruno (Konto ist auf der Synology deaktiviert)', 'carla (keine E-Mail-Adresse)', 'dora (hat sich schon angemeldet)'] as $t) {
            $this->assertStringContainsString($t, $skipped);
        }
        $messages = Mail::getSymfonyTransport()->messages();
        $this->assertCount(2, $messages);
        $this->assertStringContainsString('anna', $messages[0]->getOriginalMessage()->getTextBody());
        $this->assertSame(['anna', 'emil'], DB::table('core_synology_users')->whereNotNull('invited_at')->orderBy('username')->pluck('username')->all());
    }

    public function test_bulk_actions_on_easychurch_users(): void
    {
        $admin = $this->user();
        $a = $this->user('community');
        $b = $this->user('community');
        $this->actingAs($admin)->get('/admin/users')->assertOk()->assertSee('data-lv-bulk', false)->assertSee('Austragen');
        $this->post('/admin/users/bulk', ['action' => 'lock', 'ids' => [$a->id, $b->id, $admin->id]])->assertSessionHas('status', '2 Konten gesperrt.')->assertSessionHasErrors('bulk');
        $this->assertNotNull($a->fresh()->locked_at);
        $this->assertNull($admin->fresh()->locked_at);
        $this->post('/admin/users/bulk', ['action' => 'unlock', 'ids' => [$a->id]])->assertSessionHas('status', '1 Konto entsperrt.');
        $this->assertNull($a->fresh()->locked_at);
        $p = $this->person('Bulk', 'Test', null, $a->id);
        $this->post('/admin/users/bulk', ['action' => 'destroy', 'ids' => [$a->id, $b->id, $admin->id]])->assertSessionHas('status', '2 Konten ausgetragen.')->assertSessionHasErrors('bulk');
        $this->assertNull($a->fresh());
        $this->assertNull($p->fresh()->user_id);
        $this->assertNotNull($admin->fresh());
        $this->actingAs($this->user('staff'))->post('/admin/users/bulk', ['action' => 'lock', 'ids' => [$b->id]])->assertForbidden();
    }
}
