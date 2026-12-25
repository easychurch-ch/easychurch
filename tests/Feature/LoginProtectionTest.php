<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Settings;
use App\Support\Todos;
use App\Support\TwoFactor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Anmeldung mit Passwort: Bremse gegen das Durchprobieren und zweiter Faktor. */
class LoginProtectionTest extends TestCase
{
    use DatabaseTransactions;

    private string $password;

    protected function setUp(): void
    {
        parent::setUp();
        $this->password = Str::random(16);
        config(['easychurch.admin_password' => '']);
    }

    private function account(bool $local = false): User
    {
        $u = new User;
        $u->forceFill(['username' => 'lp-'.Str::lower(Str::random(8)), 'name' => 'Lp', 'tier' => $local ? 'admin' : 'staff', 'level' => 'staff', 'is_local' => $local, 'password' => Hash::make($this->password), 'email_verified_at' => now()])->save();

        return $u;
    }

    private function attempt(User $u, string $password, string $ip = '198.51.100.1')
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->post('/login', ['username' => $u->username, 'password' => $password]);
    }

    public function test_viele_adressen_helfen_beim_durchprobieren_nicht(): void
    {
        $this->freezeTime(); // sonst zeigt die Meldung je nach Tempo 59 statt 60 Sekunden
        $u = $this->account();
        for ($i = 0; $i < 15; $i++) {
            $this->attempt($u, 'falsch', "198.51.100.{$i}");
        }
        $this->attempt($u, $this->password, '198.51.100.99')->assertSessionHasErrors(['username' => 'Zu viele Versuche. Bitte in 60 Sekunden nochmals.']);
        $this->assertGuest();

        // Nach der Wartezeit geht es wieder, ein weiterer Fehler verdoppelt sie
        $this->travel(61)->seconds();
        $this->attempt($u, 'falsch', '198.51.100.98');
        $this->travel(61)->seconds();
        $this->attempt($u, $this->password, '198.51.100.97')->assertSessionHasErrors('username');
        $this->travel(61)->seconds();
        $this->attempt($u, $this->password, '198.51.100.96')->assertRedirect();
        $this->assertAuthenticatedAs($u);
    }

    public function test_eine_adresse_kann_nicht_viele_benutzernamen_probieren(): void
    {
        $u = $this->account();
        for ($i = 0; $i < 50; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])->post('/login', ['username' => "unbekannt{$i}", 'password' => 'x']);
        }
        $this->attempt($u, $this->password, '198.51.100.7');
        $this->assertGuest();
    }

    public function test_bekannter_browser_wird_nicht_ausgesperrt(): void
    {
        $u = $this->account();
        $cookie = $this->attempt($u, $this->password)->assertRedirect()->getCookie('ec_device')->getValue();
        $this->post('/logout');
        for ($i = 0; $i < 15; $i++) {
            $this->attempt($u, 'falsch', "198.51.100.{$i}");
        }
        $this->attempt($u, $this->password, '198.51.100.50');
        $this->assertGuest();
        $other = $this->account();
        $this->withCookie('ec_device', $cookie)->attempt($u, $this->password, '198.51.100.51')->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($u);
        // das Cookie gilt nur für dieses Konto und nur mit Unterschrift
        $this->post('/logout');
        for ($i = 0; $i < 5; $i++) {
            $this->withCookie('ec_device', $cookie)->attempt($other, 'falsch');
        }
        $this->withCookie('ec_device', $cookie)->attempt($other, $this->password);
        $this->assertGuest();
    }

    public function test_code_stimmt_mit_der_norm_ueberein(): void
    {
        // RFC 6238, Anhang B (SHA-1, letzte 6 Stellen)
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        $this->assertSame('287082', TwoFactor::code($secret, intdiv(59, 30)));
        $this->assertSame('081804', TwoFactor::code($secret, intdiv(1111111109, 30)));
        $this->assertSame('005924', TwoFactor::code($secret, intdiv(1234567890, 30)));
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', TwoFactor::newSecret());
    }

    public function test_zweiter_faktor_einrichten_anmelden_ausschalten(): void
    {
        $this->travelTo(now()->startOfMinute());
        $u = $this->account(true);
        $this->attempt($u, $this->password)->assertRedirect(route('home'));
        $page = $this->get('/account/second-factor')->assertOk()->assertSee('<svg', false)->getContent();
        preg_match('/<code>([A-Z2-7 ]{39})<\/code>/', $page, $m);
        $secret = str_replace(' ', '', $m[1]);

        $this->post('/account/second-factor', ['password' => $this->password, 'code' => '000000'])->assertSessionHasErrors('code');
        $this->post('/account/second-factor', ['password' => 'falsch', 'code' => TwoFactor::code($secret)])->assertSessionHasErrors('password');
        $this->assertFalse(TwoFactor::active($u));
        $page = $this->post('/account/second-factor', ['password' => $this->password, 'code' => TwoFactor::code($secret)])->assertOk()->getContent();
        preg_match_all('/<code>([A-Z2-7-]{19})<\/code>/', $page, $m);
        $this->assertCount(8, $recovery = $m[1]);
        $this->assertStringNotContainsString($secret, (string) DB::table('core_two_factor')->where('user_id', $u->id)->value('secret'));
        $this->post('/logout');

        // Das Passwort allein genügt nicht mehr
        $this->travel(60)->seconds();
        $this->attempt($u, $this->password)->assertRedirect(route('login.code'));
        $this->assertGuest();
        $this->get('/account')->assertRedirect('/login');
        $this->get('/login/code')->assertOk();
        $this->post('/login/code', ['code' => '123 45'])->assertSessionHasErrors('code');
        $code = TwoFactor::code($secret);
        $this->post('/login/code', ['code' => $code])->assertRedirect(route('account'));   // die zuvor aufgerufene Seite
        $this->assertAuthenticatedAs($u);
        $this->post('/logout');

        // Derselbe Code gilt nicht zweimal, ein Notfallcode genau einmal
        $this->attempt($u, $this->password);
        $this->post('/login/code', ['code' => $code])->assertSessionHasErrors('code');
        $this->post('/login/code', ['code' => strtolower($recovery[0])])->assertRedirect();
        $this->assertAuthenticatedAs($u);
        $this->assertSame(7, TwoFactor::remainingCodes($u));
        $this->post('/logout');
        $this->attempt($u, $this->password);
        $this->post('/login/code', ['code' => $recovery[0]])->assertSessionHasErrors('code');
        $this->post('/login/code', ['code' => $recovery[1]]);

        $this->delete('/account/second-factor', ['tf_password' => $this->password, 'tf_code' => 'AAAA'])->assertSessionHasErrors('tf_code');
        $this->assertTrue(TwoFactor::active($u));
        $this->delete('/account/second-factor', ['tf_password' => $this->password, 'tf_code' => $recovery[2]])->assertRedirect(route('account'));
        $this->assertFalse(TwoFactor::active($u));
    }

    public function test_code_wird_gebremst_und_verfaellt(): void
    {
        $u = $this->account();
        TwoFactor::enable($u, $secret = TwoFactor::newSecret(), 0);
        $this->attempt($u, $this->password)->assertRedirect(route('login.code'));
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login/code', ['code' => 'falsch'.$i]);
        }
        $this->post('/login/code', ['code' => TwoFactor::code($secret)])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->travel(11)->minutes();
        $this->post('/login/code', ['code' => TwoFactor::code($secret)])->assertRedirect(route('syslogin'));
        $this->assertGuest();
        // ohne vorheriges Passwort gibt es den zweiten Schritt nicht
        $this->flushSession();
        $this->post('/login/code', ['code' => TwoFactor::code($secret)])->assertRedirect(route('syslogin'));
    }

    public function test_verlorenes_handy(): void
    {
        $admin = $this->account(true);
        $u = $this->account();
        TwoFactor::enable($u, TwoFactor::newSecret(), 0);
        $this->actingAs($u)->delete("/admin/users/{$u->id}/second-factor")->assertForbidden();
        $this->actingAs($admin)->get("/admin/users/{$u->id}")->assertSee('Zweiten Faktor entfernen');
        $this->delete("/admin/users/{$u->id}/second-factor")->assertRedirect();
        $this->assertFalse(TwoFactor::active($u));

        // Eingebauter Administrator: neues Passwort in der .env schaltet den zweiten Faktor aus
        TwoFactor::enable($admin, TwoFactor::newSecret(), 0);
        $this->delete("/admin/users/{$admin->id}/second-factor")->assertForbidden();
        $this->post('/logout');
        config(['easychurch.admin_user' => $admin->username, 'easychurch.admin_password' => 'Neues-Passwort-1', 'easychurch.env_file' => '']);
        $this->attempt($admin, 'Neues-Passwort-1')->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($admin);
    }

    public function test_aufgabe_erinnert_den_eingebauten_administrator(): void
    {
        $u = $this->account(true);
        $label = 'Zweiter Faktor für die System-Anmeldung fehlt';
        $this->app['env'] = 'production';
        Todos::flush();
        $this->assertStringContainsString($label, json_encode(Todos::for($u), JSON_UNESCAPED_UNICODE));
        TwoFactor::enable($u, TwoFactor::newSecret(), 0);
        Todos::flush();
        $this->assertStringNotContainsString($label, json_encode(Todos::for($u), JSON_UNESCAPED_UNICODE));
        $this->app['env'] = 'testing';
    }

    public function test_im_betrieb_geht_der_link_zum_passwort_nie_direkt_an_den_browser(): void
    {
        config(['mail.default' => 'array']);
        Settings::set('auth', 'registration_open', true);
        Settings::set('auth', 'email_confirmation', false);
        Settings::flush();
        $id = \App\Modules\People\Models\Person::create(['first_name' => 'Lea', 'last_name' => 'Direkt'.Str::random(5), 'status' => 'member'])->id;
        $p = DB::table('people_persons')->where('id', $id)->first();
        $mail = Str::lower(Str::random(8)).'@example.test';
        DB::table('people_contacts')->insert(['id' => (string) Str::uuid7(), 'person_id' => $id, 'type' => 'email', 'value' => $mail, 'created_at' => now(), 'updated_at' => now()]);
        $this->app['env'] = 'production';
        $r = $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)->post('/register', ['first_name' => 'Lea', 'last_name' => $p->last_name, 'email' => $mail]);
        $this->app['env'] = 'testing';
        $r->assertRedirect(route('register'));
    }
}
