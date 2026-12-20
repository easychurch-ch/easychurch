<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Permissions;
use App\Support\Settings;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Anmeldung & SSO → «Synology-Dienste einbetten»: Auswahl nur laufender Dienste, Menü nach Trennlinie, Rahmen-Seite. */
class SynologyTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Settings::set('auth', 'sso_provider', 'oidc');
        Settings::set('auth', 'oidc_issuer', 'https://nas.example.test:5001/webman/sso');
        Settings::set('auth', 'synology_embed', false);
        Settings::set('auth', 'synology_url', null);
        Settings::set('auth', 'synology_services', []);
        Http::fake([
            'https://nas.example.test:5001/file' => Http::response('', 200),
            'https://nas.example.test:5001/photo' => Http::response('', 302, ['Location' => '/photo/']),
            '*' => Http::response('', 404),
        ]);
    }

    private function user(string $tier, bool $sso = true): User
    {
        $u = User::create(['username' => 'syn-'.Str::random(8), 'name' => 'Syn '.Str::random(4), 'email' => Str::random(6).'@example.test', 'tier' => $tier,
            'oidc_sub' => $sso ? 'sub-'.Str::random(8) : null]);
        $u->forceFill(['email_verified_at' => now(), 'level' => $tier === 'admin' ? 'leadership' : 'staff'])->save();
        Permissions::flush();

        return $u;
    }

    public function test_settings_offer_only_running_services(): void
    {
        $this->actingAs($this->user('admin'))->get('/admin/auth')->assertOk()
            ->assertSee('Synology-Dienste einbetten')
            ->assertSee('https://nas.example.test:5001')
            ->assertSeeInOrder(['File Station', 'Audio Station', 'läuft nicht', 'Synology Office', 'läuft nicht', 'Synology Photos']);
    }

    public function test_option_hidden_without_sso(): void
    {
        Settings::set('auth', 'sso_provider', 'none');
        $this->actingAs($this->user('admin'))->get('/admin/auth')->assertOk()->assertDontSee('name="synology_embed"', false);
    }

    public function test_selected_services_appear_after_divider(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->put('/admin/auth', ['password_min' => 10, 'sso_provider' => 'oidc', 'oidc_issuer' => 'https://nas.example.test:5001/webman/sso',
            'synology_present' => 1, 'synology_embed' => 1, 'synology_services' => ['photo', 'file']])->assertRedirect();
        $this->assertSame(['photo', 'file'], \App\Support\Synology::selected());   // Reihenfolge wie gesendet (per Ziehen festgelegt)

        $html = $this->actingAs($this->user('staff'))->get('/overview')->assertOk()->getContent();
        $this->assertStringContainsString('nav-divider', $html);
        $this->assertGreaterThan(strpos($html, 'nav-divider'), strpos($html, '/synology/file'));
        $this->assertGreaterThan(strpos($html, '/synology/photo'), strpos($html, '/synology/file'));
        $this->assertStringNotContainsString('/synology/audio', $html);
        $this->assertStringContainsString('<span>Dateiablage</span>', $html);

        // eigener Name für die Trennlinie
        $this->actingAs($admin)->put('/admin/auth', ['password_min' => 10, 'sso_provider' => 'oidc', 'oidc_issuer' => 'https://nas.example.test:5001/webman/sso',
            'synology_present' => 1, 'synology_embed' => 1, 'synology_services' => ['photo', 'file'], 'synology_menu_label' => 'NAS der Pfimi'])->assertRedirect();
        $this->actingAs($this->user('staff'))->get('/overview')->assertSee('<span>NAS der Pfimi</span>', false);

        // eigene Namen der Dienste im Menü (leer = Standardname)
        $this->actingAs($admin)->put('/admin/auth', ['password_min' => 10, 'sso_provider' => 'oidc', 'oidc_issuer' => 'https://nas.example.test:5001/webman/sso',
            'synology_present' => 1, 'synology_embed' => 1, 'synology_services' => ['photo', 'file'], 'synology_service_labels' => ['photo' => ' Fotos ', 'file' => '']])->assertRedirect();
        $html = $this->actingAs($this->user('staff'))->get('/overview')->assertOk()->getContent();
        $this->assertStringContainsString('Fotos', $html);
        $this->assertStringContainsString('File Station', $html);
        $this->assertStringNotContainsString('Synology Photos', $html);
        $this->assertSame(['photo' => 'Fotos'], \App\Support\Settings::get('auth', 'synology_service_labels'));
        $this->actingAs($admin)->get('/synology/photo')->assertOk()->assertSee('Fotos');
        $this->actingAs($admin)->get('/admin/auth')->assertOk()->assertSee('name="synology_service_labels[photo]" maxlength="40" value="Fotos"', false);

        $this->actingAs($admin)->get('/synology/photo')->assertOk()->assertSee('src="https://nas.example.test:5001/photo"', false);
        $this->actingAs($admin)->get('/synology/audio')->assertNotFound();
    }

    public function test_hidden_for_people_without_sso_account(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->put('/admin/auth', ['password_min' => 10, 'sso_provider' => 'oidc', 'oidc_issuer' => 'https://nas.example.test:5001/webman/sso',
            'synology_present' => 1, 'synology_embed' => 1, 'synology_services' => ['file', 'dsm']])->assertRedirect();
        $this->actingAs($admin)->get('/synology/dsm')->assertOk()->assertSee('src="https://nas.example.test:5001/"', false);

        $local = $this->user('staff', false);
        $this->actingAs($local)->get('/overview')->assertOk()->assertDontSee('/synology/file');
        $this->actingAs($local)->get('/synology/file')->assertNotFound();
    }

    public function test_menu_empty_when_switched_off(): void
    {
        Settings::set('auth', 'synology_services', ['file']);
        $this->actingAs($this->user('staff'))->get('/overview')->assertOk()->assertDontSee('nav-divider', false);
        $this->actingAs($this->user('staff'))->get('/synology/file')->assertNotFound();
    }

    public function test_own_address_overrides_issuer(): void
    {
        Settings::set('auth', 'synology_url', 'https://dsm.example.test');
        $this->assertSame('https://dsm.example.test/file', \App\Support\Synology::url('file'));
    }
}
