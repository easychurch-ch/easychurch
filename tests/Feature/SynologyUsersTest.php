<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Permissions;
use App\Support\Settings;
use App\Support\SynologyUsers;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Administration → Benutzer → «Synology-Benutzer»: Tab nur bei SSO über eine Synology, Einlesen über die DSM-API, letztes Login. */
class SynologyUsersTest extends TestCase
{
    use DatabaseTransactions;

    private array $dsmUsers;

    private array $log;

    private array $errors = [];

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
        Http::fake(function ($request) {
            $d = $request->data();
            if (! str_ends_with($request->url(), '/webapi/entry.cgi')) {
                return Http::response('', 404);
            }
            if ($code = $this->errors[$d['api']] ?? null) {
                return Http::response(['success' => false, 'error' => ['code' => $code]]);
            }

            return Http::response(['success' => true, 'data' => match ($d['api']) {
                'SYNO.API.Auth' => ['sid' => 'sid-1', 'synotoken' => 'tok-1'],
                'SYNO.Core.User' => ['total' => count($this->dsmUsers), 'users' => array_slice($this->dsmUsers, (int) $d['offset'], (int) $d['limit'])],
                'SYNO.Core.SyslogClient.Log' => ['total' => count($this->log), 'items' => array_slice($this->log, (int) $d['start'], (int) $d['limit'])],
            }]);
        });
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
        Settings::set('auth', 'synology_url', 'http://nas.example.test:5000');
        $this->assertStringContainsString('https://', SynologyUsers::sync()['error']);
        Http::assertNothingSent();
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
}
