<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Permissions;
use App\Support\Settings;
use App\Support\Todos;
use App\Support\UpdateCheck;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Update-Prüfung: neuere Version auf GitHub → Ampel «System» (nur mit Recht admin.system), Hinweis und Vorgehen auf der Seite. */
class UpdateCheckTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Permissions::flush();
        Settings::flush();
        Todos::flush();
        config(['easychurch.version' => '0.2.0', 'easychurch.update_repo' => 'besitzer/easychurch', 'easychurch.update_token' => '']);
    }

    private function release(string $tag): void
    {
        Http::fake(['api.github.com/*' => Http::response([
            'tag_name' => $tag, 'html_url' => "https://github.com/besitzer/easychurch/releases/tag/{$tag}", 'body' => 'Neu: Dinge',
            'assets' => [['name' => 'easychurch-'.ltrim($tag, 'v').'.zip', 'browser_download_url' => 'https://example.test/x.zip']],
        ])]);
    }

    private function admin(string $tier = 'admin'): User
    {
        return User::create(['username' => 'up-'.Str::random(8), 'name' => 'Admin', 'tier' => $tier]);
    }

    public function test_neuere_version_wird_erkannt(): void
    {
        $this->release('v0.3.0');
        $s = UpdateCheck::refresh();
        $this->assertNull($s['error']);
        $this->assertSame('0.3.0', UpdateCheck::available()['version']);
        $this->assertSame('https://example.test/x.zip', UpdateCheck::available()['zip']);
    }

    public function test_gleiche_oder_aeltere_version_meldet_nichts(): void
    {
        foreach (['v0.2.0', 'v0.1.9'] as $tag) {
            $this->release($tag);
            UpdateCheck::refresh();
            $this->assertNull(UpdateCheck::available(), $tag);
        }
    }

    public function test_versionsvergleich_ist_nicht_textuell(): void
    {
        config(['easychurch.version' => '0.9.0']);
        $this->release('v0.10.0');
        UpdateCheck::refresh();
        $this->assertNotNull(UpdateCheck::available());
    }

    public function test_fehler_werden_gemeldet_ohne_abzustuerzen(): void
    {
        config(['easychurch.update_repo' => '']);
        $this->assertStringContainsString('Kein Repository', UpdateCheck::refresh()['error']);

        config(['easychurch.update_repo' => 'besitzer/easychurch']);
        Http::fake(['api.github.com/*' => Http::response([], 404)]);
        $this->assertStringContainsString('Noch kein Release', UpdateCheck::refresh()['error']);
        $this->assertNull(UpdateCheck::available());
    }

    public function test_ampel_nur_mit_systemrecht(): void
    {
        $this->release('v0.3.0');
        UpdateCheck::refresh();
        $this->assertArrayHasKey('admin.system', Todos::for($this->admin()));
        Todos::flush();
        $this->assertArrayNotHasKey('admin.system', Todos::for($this->admin('community')));
    }

    public function test_systemseite_zeigt_update_und_vorgehen(): void
    {
        $this->release('v0.3.0');
        UpdateCheck::refresh();
        $this->actingAs($this->admin())->get('/admin/system')->assertOk()->assertSee('0.3.0')->assertSee('php artisan migrate --force')->assertSee('neue Version verfügbar');
    }

    public function test_jetzt_pruefen_knopf(): void
    {
        $this->release('v0.3.0');
        $this->actingAs($this->admin())->post('/admin/system/update-check')->assertRedirect()->assertSessionHas('status');
        $this->actingAs($this->admin('community'))->post('/admin/system/update-check')->assertForbidden();
    }
}
