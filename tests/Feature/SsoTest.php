<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/** SSO-Login über OIDC (Anbieter simuliert): Ablauf, Stufe aus Gruppen, Konto anlegen/verknüpfen, Sicherheitsprüfungen. */
class SsoTest extends TestCase
{
    use DatabaseTransactions;

    private const ISSUER = 'https://sso.example.test/webman/sso';

    private string $nonce = '';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        foreach (['sso_provider' => 'oidc', 'oidc_issuer' => self::ISSUER, 'oidc_client_id' => 'ec-client', 'oidc_staff_group' => 'gt-staff', 'oidc_admin_group' => 'gt-admin', 'oidc_community_group' => 'gt-community', 'sso_display_name' => 'Synology'] as $k => $v) {
            Settings::set('auth', $k, $v);
        }
        Settings::set('auth', 'oidc_client_secret', Crypt::encryptString('geheim'), sensitive: true);
    }

    private function jwt(array $claims): string
    {
        $b = fn ($a) => rtrim(strtr(base64_encode(json_encode($a)), '+/', '-_'), '=');

        return $b(['alg' => 'RS256']).'.'.$b($claims).'.sig';
    }

    /** Anbieter simulieren; liefert das Token passend zu nonce und Gruppen. */
    private function fakeProvider(array $overrides = [], array $info = []): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        $nonce = $this->nonce;
        Http::fake([
            self::ISSUER.'/.well-known/openid-configuration' => Http::response(['issuer' => self::ISSUER, 'authorization_endpoint' => self::ISSUER.'/auth', 'token_endpoint' => self::ISSUER.'/token', 'userinfo_endpoint' => self::ISSUER.'/userinfo']),
            self::ISSUER.'/token' => Http::response(['access_token' => 'at', 'id_token' => $this->jwt($overrides + ['iss' => self::ISSUER, 'aud' => 'ec-client', 'exp' => time() + 300, 'nonce' => $nonce, 'sub' => 'sub-1'])]),
            self::ISSUER.'/userinfo' => Http::response($info + ['sub' => 'sub-1', 'preferred_username' => 'maria.sso', 'name' => 'Maria SSO', 'email' => 'maria.sso@example.org', 'groups' => ['gt-staff', 'gt-community']]),
        ]);
    }

    private function begin(): string
    {
        Http::fake([self::ISSUER.'/.well-known/openid-configuration' => Http::response(['issuer' => self::ISSUER, 'authorization_endpoint' => self::ISSUER.'/auth', 'token_endpoint' => self::ISSUER.'/token', 'userinfo_endpoint' => self::ISSUER.'/userinfo'])]);
        $r = $this->get('/auth/sso');
        $r->assertRedirect();
        $url = $r->headers->get('Location');
        $this->assertStringStartsWith(self::ISSUER.'/auth?', $url);
        parse_str(parse_url($url, PHP_URL_QUERY), $q);
        $this->assertSame('S256', $q['code_challenge_method']);
        $this->assertSame('code', $q['response_type']);
        $this->assertStringContainsString('/auth/callback', $q['redirect_uri']);
        Cache::flush();

        $this->nonce = $q['nonce'];

        return $q['state'];
    }

    public function test_login_page_offers_sso_when_configured(): void
    {
        $this->get('/login')->assertOk()->assertSee('Konto für Synology');
        Settings::set('auth', 'sso_provider', 'none');
        Settings::flush();
        $this->get('/login')->assertDontSee('Konto für Synology');
    }

    public function test_full_login_creates_visitor_with_trusted_email(): void
    {
        $state = $this->begin();
        $this->fakeProvider();
        $this->get('/auth/callback?code=abc&state='.$state)->assertRedirect(route('home'));
        $u = User::where('oidc_sub', 'sub-1')->first();
        $this->assertNotNull($u);
        $this->assertSame('community', $u->tier);       // Stufe kommt aus der Person, nicht aus den Gruppen (ausser Admin)
        $this->assertSame('visitor', $u->level);
        $this->assertNotNull($u->email_verified_at);   // Wer sich über SSO anmeldet, ist vertrauenswürdig: keine Bestätigung nötig
        $this->assertSame(0, DB::table('core_audit_log')->where('entity_id', (string) $u->id)->where('action', 'verification_sent')->count());
        $this->assertSame('maria.sso', $u->username);
        $this->assertFalse((bool) $u->is_local);
        $this->assertNull($u->password);
        $this->assertAuthenticatedAs($u);
    }

    public function test_admin_group_wins_and_tier_follows_groups_on_next_login(): void
    {
        $state = $this->begin();
        $this->fakeProvider(info: ['groups' => ['gt-admin', 'gt-staff']]);
        $this->get('/auth/callback?code=abc&state='.$state);
        $this->assertSame('admin', User::where('oidc_sub', 'sub-1')->value('tier'));
        $this->post('/logout');
        $state = $this->begin();
        $this->fakeProvider(info: ['groups' => ['gt-community']]);
        $this->get('/auth/callback?code=abc&state='.$state);
        $this->assertSame('community', User::where('oidc_sub', 'sub-1')->value('tier'));   // Admin nur, solange die Plattform-Admin-Gruppe stimmt
    }

    public function test_no_group_means_no_access(): void
    {
        $state = $this->begin();
        $this->fakeProvider(info: ['groups' => ['irgendwas']]);
        $this->get('/auth/callback?code=abc&state='.$state)->assertRedirect(route('login'))->assertSessionHasErrors('username');
        $this->assertGuest();
        $this->assertSame(0, User::where('oidc_sub', 'sub-1')->count());
    }

    public function test_wrong_state_nonce_audience_and_expiry_are_rejected(): void
    {
        $this->begin();
        $this->fakeProvider();
        $this->get('/auth/callback?code=abc&state=falsch')->assertSessionHasErrors('username');   // falscher state
        $this->assertGuest();

        foreach ([['nonce' => 'anderer'], ['aud' => 'fremder-client'], ['exp' => time() - 3600], ['iss' => 'https://boese.example']] as $bad) {
            $state = $this->begin();
            $this->fakeProvider($bad);
            $this->get('/auth/callback?code=abc&state='.$state)->assertSessionHasErrors('username');
            $this->assertGuest();
        }
        $this->assertSame(0, User::where('oidc_sub', 'sub-1')->count());
    }

    public function test_local_admin_cannot_be_taken_over_and_locked_users_are_denied(): void
    {
        User::create(['username' => 'maria.sso', 'name' => 'Lokal', 'tier' => 'admin', 'is_local' => true]);
        $state = $this->begin();
        $this->fakeProvider();
        $this->get('/auth/callback?code=abc&state='.$state)->assertSessionHasErrors('username');
        $this->assertGuest();
        DB::table('users')->where('username', 'maria.sso')->delete();

        $locked = User::create(['username' => 'maria.sso', 'name' => 'Gesperrt', 'tier' => 'staff', 'oidc_sub' => 'sub-1']);
        $locked->forceFill(['locked_at' => now()])->save();
        $state = $this->begin();
        $this->fakeProvider();
        $this->get('/auth/callback?code=abc&state='.$state)->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_vorhandenes_konto_mit_passwort_nur_bei_gleicher_adresse_und_ohne_altes_passwort(): void
    {
        $u = User::create(['username' => 'maria.sso', 'name' => 'Fremd', 'tier' => 'community', 'email' => 'fremd@example.org', 'password' => 'Altes-Passwort-1']);
        $state = $this->begin();
        $this->fakeProvider();
        $this->get('/auth/callback?code=c&state='.$state)->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertNull($u->refresh()->oidc_sub);

        $u->forceFill(['email' => 'Maria.SSO@example.org'])->save();
        $state = $this->begin();
        $this->fakeProvider();
        $this->get('/auth/callback?code=c&state='.$state);
        $this->assertAuthenticatedAs($u);
        $this->assertSame('sub-1', $u->refresh()->oidc_sub);
        $this->assertNull($u->password);
    }

    public function test_link_zum_passwort_gilt_nach_der_sso_anmeldung_nicht_mehr(): void
    {
        $u = User::create(['username' => 'link'.Str::random(5), 'name' => 'L', 'tier' => 'community', 'email' => 'l@example.org']);
        DB::table('core_registrations')->insert(['id' => (string) Str::uuid7(), 'first_name' => 'L', 'last_name' => 'L', 'email' => 'l@example.org', 'status' => 'linked', 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        $url = \Illuminate\Support\Facades\URL::temporarySignedRoute('register.complete', now()->addDay(), ['id' => $u->id]);
        $this->get($url)->assertOk();
        $u->forceFill(['oidc_sub' => 'sub-'.Str::random(6)])->save();
        $this->get($url)->assertRedirect(route('login'));
    }

    public function test_two_accounts_may_share_an_email_address(): void
    {
        // Z. B. «admin» und «rene» auf der Synology mit derselben Adresse: das Konto wird über die Konto-ID des Anbieters erkannt, nicht über die E-Mail
        User::create(['username' => 'anderes.konto', 'name' => 'Anderes', 'email' => 'maria.sso@example.org', 'tier' => 'community', 'oidc_sub' => 'sub-other']);
        $state = $this->begin();
        $this->fakeProvider();
        $this->get('/auth/callback?code=abc&state='.$state)->assertRedirect();
        $this->assertSame(2, User::where('email', 'maria.sso@example.org')->count());
        $this->assertSame('maria.sso', User::where('oidc_sub', 'sub-1')->value('username'));
    }

    public function test_email_is_not_overwritten_at_login_but_flagged_as_mismatch(): void
    {
        $state = $this->begin();
        $this->fakeProvider();
        $this->get('/auth/callback?code=abc&state='.$state);
        $u = User::where('oidc_sub', 'sub-1')->first();
        $this->assertSame('maria.sso@example.org', $u->email);
        $this->assertSame('maria.sso@example.org', $u->sso_email);
        $this->post('/logout');

        // Der Anbieter meldet später eine andere Adresse: im Konto bleibt die alte, die neue wird als Abweichung gemerkt
        $state = $this->begin();
        $this->fakeProvider(info: ['email' => 'neu@example.org']);
        $this->get('/auth/callback?code=abc&state='.$state);
        $u = $u->fresh();
        $this->assertSame('maria.sso@example.org', $u->email);
        $this->assertNotNull($u->email_verified_at);
        $this->assertSame('neu@example.org', $u->sso_email);

        // Verwaltung sieht die Abweichung und löst sie
        $admin = User::create(['username' => 'ad-'.Str::random(6), 'name' => 'Admin', 'tier' => 'admin']);
        $this->post('/logout');
        $this->actingAs($admin)->get('/admin/users')->assertOk()->assertSee('E-Mail-Abweichung');
        $this->get("/admin/users/{$u->id}")->assertOk()->assertSee('neu@example.org')->assertSee('Adresse vom Anbieter übernehmen');
        $this->put("/admin/users/{$u->id}/email", ['choice' => 'keep'])->assertRedirect();
        $this->assertSame('maria.sso@example.org', $u->fresh()->email);
        $this->assertSame('maria.sso@example.org', $u->fresh()->sso_email);   // erledigt
        $this->put("/admin/users/{$u->id}/email", ['choice' => 'keep'])->assertStatus(422);   // keine Abweichung mehr

        $u = $u->fresh();
        $u->forceFill(['sso_email' => 'neu@example.org'])->save();
        $this->put("/admin/users/{$u->id}/email", ['choice' => 'adopt'])->assertRedirect();
        $u = $u->fresh();
        $this->assertSame('neu@example.org', $u->email);
        $this->assertNotNull($u->email_verified_at);   // Adresse des Anbieters ist vertrauenswürdig
    }

    public function test_only_user_admins_resolve_email_mismatches(): void
    {
        $u = User::create(['username' => 'mm-'.Str::random(6), 'name' => 'X', 'email' => 'a@example.org', 'tier' => 'community']);
        $u->forceFill(['sso_email' => 'b@example.org'])->save();
        $staff = User::create(['username' => 'st-'.Str::random(6), 'name' => 'S', 'tier' => 'staff']);
        $this->actingAs($staff)->put("/admin/users/{$u->id}/email", ['choice' => 'adopt'])->assertForbidden();
        $this->assertSame('a@example.org', $u->fresh()->email);
    }

    public function test_no_automatic_link_to_person_by_email(): void
    {
        $p = (string) Str::uuid7();
        DB::table('people_persons')->insert(['id' => $p, 'first_name' => 'Maria', 'last_name' => 'SSO', 'status' => 'member', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('people_contacts')->insert(['id' => (string) Str::uuid7(), 'person_id' => $p, 'type' => 'email', 'value' => 'Maria.SSO@example.org', 'created_at' => now(), 'updated_at' => now()]);
        $state = $this->begin();
        $this->fakeProvider();
        $this->get('/auth/callback?code=abc&state='.$state);
        $this->assertNull(DB::table('people_persons')->where('id', $p)->value('user_id'));   // Verknüpfen macht das Sekretariat
        $this->assertSame('visitor', User::where('oidc_sub', 'sub-1')->value('level'));
    }

    public function test_sso_start_without_configuration_goes_back_to_login(): void
    {
        Settings::set('auth', 'sso_provider', 'none');
        Settings::flush();
        $this->get('/auth/sso')->assertRedirect(route('login'))->assertSessionHasErrors('username');
    }

    public function test_scope_follows_what_the_provider_supports(): void
    {
        Http::fake([self::ISSUER.'/.well-known/openid-configuration' => Http::response(['issuer' => self::ISSUER, 'authorization_endpoint' => self::ISSUER.'/auth', 'token_endpoint' => self::ISSUER.'/token',
            'scopes_supported' => ['email', 'groups', 'openid']])]);
        parse_str(parse_url($this->get('/auth/sso')->headers->get('Location'), PHP_URL_QUERY), $q);
        $this->assertSame('openid email groups', $q['scope']);   // ohne «profile»
    }

    public function test_admin_settings_form_submits_with_put(): void
    {
        $admin = User::create(['username' => 'sa-'.Str::random(8), 'name' => 'Admin', 'tier' => 'admin']);
        $html = $this->actingAs($admin)->get('/admin/auth')->assertOk()->getContent();
        $this->assertStringContainsString('name="_method" value="put"', $html);           // das Formular schickt PUT, nicht POST
        $this->post('/admin/auth', [])->assertStatus(405);
        $this->put('/admin/auth', ['password_min' => 10, 'sso_provider' => 'oidc', 'oidc_issuer' => self::ISSUER, 'oidc_client_id' => 'x', 'oidc_groups_claim' => 'groups'])->assertRedirect();
    }

    public function test_login_page_is_sso_only_with_small_system_login_link(): void
    {
        $html = $this->get("/login")->assertOk()->assertSee("Anmelden")->assertSee("Konto für Synology")->assertSee("System-Anmeldung")->getContent();
        $this->assertStringNotContainsString('name="password"', $html);            // keine Passwortmaske auf /login
        $this->assertStringContainsString('href="'.route('syslogin').'"', $html);
        $sys = $this->get('/syslogin')->assertOk()->assertSee('Nicht für Mitarbeiter')->assertSee('name="password"', false)->getContent();
        $this->assertStringNotContainsString('Pfimi', strip_tags(explode('<h1>', $sys)[1] ?? ''));   // Titel ist «System-Anmeldung», nicht der Gemeindename
        $this->assertStringContainsString('<h1>System-Anmeldung</h1>', $sys);
        $this->assertStringNotContainsString('Mit Synology anmelden', $sys);
    }

    public function test_without_sso_login_goes_straight_to_system_login(): void
    {
        Settings::set('auth', 'sso_provider', 'none');
        Settings::flush();
        $this->get('/login')->assertRedirect(route('syslogin'));
    }

    public function test_login_page_has_website_and_help_tiles(): void
    {
        Settings::set('core', 'public_website', 'https://www.example-gemeinde.ch/');
        $html = $this->get('/login')->assertOk()->assertSee('Öffentliche Webseite')->assertSee('Hilfe')->assertSee('Bist du nicht sicher, ob du ein Login hast?')->getContent();
        $this->assertStringContainsString('href="https://www.example-gemeinde.ch/" target="_blank" rel="noopener noreferrer"', $html);
        Settings::set('core', 'public_website', '');
        Settings::flush();
        $this->get('/login')->assertDontSee('Öffentliche Webseite');
    }

    public function test_help_mail_tells_whether_a_login_exists_and_answers_neutrally(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        \Illuminate\Support\Facades\RateLimiter::clear('login-help-ip:127.0.0.1');
        User::create(['username' => 'hilfe.user', 'name' => 'Hilfe', 'email' => 'hat.login@example.org', 'tier' => 'community']);
        $this->post('/login/help', ['help_email' => 'Hat.Login@example.org'])->assertRedirect(route('login'))->assertSessionHas('help_sent');
        $this->post('/login/help', ['help_email' => 'unbekannt@example.org'])->assertRedirect(route('login'))->assertSessionHas('help_sent');   // gleiche Antwort
        \Illuminate\Support\Facades\Mail::assertSentCount(0);   // Mail::raw ist nicht «sent» im Sinne von Mailables
    }

    public function test_help_mail_content_and_limits(): void
    {
        config(['mail.default' => 'array']);
        \Illuminate\Support\Facades\RateLimiter::clear('login-help-ip:127.0.0.1');
        User::create(['username' => 'hilfe.user2', 'name' => 'Hilfe', 'email' => 'login2@example.org', 'tier' => 'community']);
        $this->post('/login/help', ['help_email' => 'login2@example.org']);
        $this->post('/login/help', ['help_email' => 'login2@example.org']);                 // zweites Mal an dieselbe Adresse: nicht nochmals
        $this->post('/login/help', ['help_email' => 'nobody@example.org']);
        $messages = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(2, $messages);
        $first = $messages[0]->getOriginalMessage();
        $this->assertSame('login2@example.org', $first->getTo()[0]->getAddress());
        $this->assertStringContainsString('gibt es ein Login', $first->getTextBody());
        $this->assertStringContainsString('kein Login', $messages[1]->getOriginalMessage()->getTextBody());
        $this->post('/login/help', ['help_email' => 'kaputt'])->assertSessionHasErrors('help_email');
    }
    public function test_sso_verknuepft_person_per_email_nur_ohne_bestaetigungspflicht(): void
    {
        $email = 'maria.sso@example.org';
        $person = \App\Modules\People\Models\Person::create(['first_name' => 'Maria', 'last_name' => 'Sso'.Str::random(4), 'status' => 'member']);
        DB::table('people_contacts')->insert(['id' => (string) Str::uuid7(), 'person_id' => $person->id, 'type' => 'email', 'value' => $email, 'created_at' => now(), 'updated_at' => now()]);
        $gid = (string) Str::uuid7();
        DB::table('people_groups')->insert(['id' => $gid, 'name' => 'Rolle'.Str::random(4), 'is_role' => true, 'grants_level' => 'leader', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('people_group_members')->insert(['group_id' => $gid, 'person_id' => $person->id, 'created_at' => now(), 'updated_at' => now()]);

        // Bestätigung verlangt (Standard): keine automatische Verknüpfung
        $state = $this->begin();
        $this->fakeProvider();
        $this->get('/auth/callback?code=abc&state='.$state);
        $this->assertNull($person->refresh()->user_id);
        $this->assertSame('visitor', User::where('oidc_sub', 'sub-1')->value('level'));
        $this->post('/logout');

        // Bestätigung aus (Test): verknüpft, Stufe aus den Gruppen der Person
        Settings::set('auth', 'email_confirmation', false);
        Settings::flush();
        $state = $this->begin();
        $this->fakeProvider();
        $this->get('/auth/callback?code=abc&state='.$state);
        $u = User::where('oidc_sub', 'sub-1')->first();
        $this->assertSame($u->id, $person->refresh()->user_id);
        $this->assertSame('leader', $u->level);
    }

    public function test_fehler_beim_token_austausch_nennt_den_grund_im_protokoll(): void
    {
        $state = $this->begin();
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake([
            self::ISSUER.'/.well-known/openid-configuration' => Http::response(['issuer' => self::ISSUER, 'authorization_endpoint' => self::ISSUER.'/auth', 'token_endpoint' => self::ISSUER.'/token', 'userinfo_endpoint' => self::ISSUER.'/userinfo']),
            self::ISSUER.'/token' => Http::response(['error' => 'invalid_grant', 'error_description' => 'code expired'], 400),
        ]);
        // Erster Fehlversuch: die Anmeldung startet einmal automatisch neu
        $this->get('/auth/callback?code=abc&state='.$state)->assertRedirect(route('auth.sso'))->assertSessionHas('sso_retry');
        $entry = DB::table('core_audit_log')->where('action', 'sso_failed')->latest('id')->first();
        $this->assertStringContainsString('HTTP 400 invalid_grant', (string) $entry->diff);
        // Zweiter Fehlversuch in Folge: Meldung auf der Anmeldeseite
        $state2 = $this->begin();
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake([
            self::ISSUER.'/.well-known/openid-configuration' => Http::response(['issuer' => self::ISSUER, 'authorization_endpoint' => self::ISSUER.'/auth', 'token_endpoint' => self::ISSUER.'/token', 'userinfo_endpoint' => self::ISSUER.'/userinfo']),
            self::ISSUER.'/token' => Http::response(['error' => 'invalid_grant'], 400),
        ]);
        $this->get('/auth/callback?code=abc&state='.$state2)->assertRedirect(route('login'))->assertSessionHasErrors('username');
    }

    public function test_server_error_des_anbieters_wird_einmal_wiederholt(): void
    {
        $state = $this->begin();
        Http::swap(new \Illuminate\Http\Client\Factory);
        $id = $this->jwt(['iss' => self::ISSUER, 'aud' => 'ec-client', 'exp' => time() + 300, 'nonce' => $this->nonce, 'sub' => 'sub-1']);
        Http::fake([
            self::ISSUER.'/.well-known/openid-configuration' => Http::response(['issuer' => self::ISSUER, 'authorization_endpoint' => self::ISSUER.'/auth', 'token_endpoint' => self::ISSUER.'/token', 'userinfo_endpoint' => self::ISSUER.'/userinfo']),
            self::ISSUER.'/token' => Http::sequence()->push(['error' => 'server_error'], 400)->push(['access_token' => 'at', 'id_token' => $id]),
            self::ISSUER.'/userinfo' => Http::response(['sub' => 'sub-1', 'preferred_username' => 'wieder.holt', 'name' => 'Wieder Holt', 'email' => 'wh@example.org', 'groups' => ['gt-community']]),
        ]);
        $this->get('/auth/callback?code=abc&state='.$state)->assertRedirect(route('home'));   // trotz des ersten Fehlers angemeldet
        $this->assertAuthenticated();
    }

    private function ssoUser(): User
    {
        $user = new User(['username' => 'sso.'.Str::random(6), 'name' => 'Maria SSO', 'is_local' => false]);
        $user->forceFill(['oidc_sub' => 'sub-'.Str::random(6), 'email' => Str::random(6).'@example.org', 'email_verified_at' => now()])->save();

        return $user;
    }

    public function test_logout_offers_to_sign_out_of_the_synology_too(): void
    {
        $this->actingAs($this->ssoUser())->post('/logout')->assertRedirect(route('logged-out'));
        $this->assertGuest();
        $r = $this->get('/logged-out')->assertOk()->assertSee('Du bist von easychurch abgemeldet')->assertSee('Auch bei Synology abmelden')->assertSee('data-embed="0"', false);
        $this->assertSame(1, preg_match('/data-url="([^"]+)"/', $r->getContent(), $m));
        $url = html_entity_decode($m[1]);
        $this->assertStringStartsWith(self::ISSUER.'/SSOOauth.cgi?', $url);
        parse_str(parse_url($url, PHP_URL_QUERY), $q);
        $this->assertSame(['ec-client', 'logout', url('/auth/callback')], [$q['app_id'], $q['method'], $q['redirect_uri']]);
    }

    public function test_logout_page_embeds_the_synology_on_the_same_host(): void
    {
        Settings::set('auth', 'oidc_issuer', 'http://localhost/login/webman/sso/.well-known/openid-configuration');
        $this->get('/logged-out')->assertOk()->assertSee('data-embed="1"', false)->assertSee('http://localhost/login/webman/sso/SSOOauth.cgi?', false);
    }

    public function test_logout_goes_to_login_without_synology(): void
    {
        $local = User::factory()->create(['username' => 'lokal.'.Str::random(6), 'oidc_sub' => null]);
        $this->actingAs($local)->post('/logout')->assertRedirect(route('login'));   // Konto mit Passwort: bei der Synology nicht angemeldet
        Settings::set('auth', 'oidc_issuer', 'https://keycloak.example.test/realms/gemeinde');
        $this->actingAs($this->ssoUser())->post('/logout')->assertRedirect(route('login'));
        $this->get('/logged-out')->assertRedirect(route('login'));
    }
}
