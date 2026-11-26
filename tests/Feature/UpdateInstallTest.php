<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Administration → System → «Jetzt aktualisieren»: Updater laden, Einmal-Token ablegen, in den Updater leiten. */
class UpdateInstallTest extends TestCase
{
    use DatabaseTransactions;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ec-upd-'.Str::random(8);
        mkdir($this->dir);
        config(['easychurch.updater_dir' => $this->dir]);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function admin(): User
    {
        $u = new User;
        $u->forceFill(['username' => 'ui-'.Str::random(8), 'name' => 'Ui', 'tier' => 'admin', 'level' => 'leadership', 'email_verified_at' => now()])->save();

        return $u;
    }

    private function announce(): void
    {
        Settings::set(Settings::CORE, 'update_check', ['checked_at' => now()->toIso8601String(), 'version' => '99.0.0', 'url' => 'https://example.test/r', 'notes' => null, 'zip' => 'https://example.test/z.zip', 'updater' => 'https://example.test/easychurch-updater.php', 'error' => null]);
        Settings::flush();
    }

    private function validUpdater(): string
    {
        return "<?php\nconst EC_TOOL = 'Updater';\n".str_repeat("// Platzhalter\n", 200);
    }

    public function test_knopf_laedt_updater_legt_token_ab_und_leitet_hinein(): void
    {
        $this->announce();
        Http::fake(['example.test/*' => Http::response($this->validUpdater())]);

        $res = $this->actingAs($this->admin())->post('/admin/system/update-install');
        $loc = $res->headers->get('Location');
        $this->assertMatchesRegularExpression('~/easychurch-updater\.php\?auto=[0-9a-f]{40}$~', $loc);
        Http::assertSent(fn ($r) => $r->hasHeader('Accept', 'application/octet-stream'));   // nötig für private Repositories (Asset-API)
        $this->assertFileExists($this->dir.'/easychurch-updater.php');
        $this->assertFileExists($this->dir.'/easychurch-updater.key.php');
        $auto = include $this->dir.'/easychurch-updater.auto.php';
        $token = substr($loc, strrpos($loc, '=') + 1);
        $this->assertSame(hash('sha256', $token), $auto['hash']);     // das Token selbst steht nirgends im Dateisystem
        $this->assertGreaterThan(time(), $auto['exp']);
        $this->assertLessThanOrEqual(time() + 300, $auto['exp']);
    }

    public function test_ungueltiger_updater_wird_abgelehnt_und_nichts_geschrieben(): void
    {
        $this->announce();
        Http::fake(['example.test/*' => Http::response('<html>nicht gefunden</html>', 404)]);
        $this->actingAs($this->admin())->post('/admin/system/update-install')->assertSessionHas('error');
        $this->assertSame([], glob($this->dir.'/*'));
    }

    public function test_ohne_neue_version_und_ohne_recht_geht_nichts(): void
    {
        $this->actingAs($this->admin())->post('/admin/system/update-install')->assertSessionHas('error');   // keine neuere Version bekannt
        $this->assertSame([], glob($this->dir.'/*'));

        $u = new User;
        $u->forceFill(['username' => 'ui-'.Str::random(8), 'name' => 'Ui', 'tier' => 'community', 'level' => 'member', 'email_verified_at' => now()])->save();
        $this->announce();
        $this->actingAs($u)->post('/admin/system/update-install')->assertForbidden();
    }

    public function test_seite_zeigt_knopf_und_manuellen_weg(): void
    {
        $this->announce();
        $this->actingAs($this->admin())->get('/admin/system')->assertOk()->assertSee('Jetzt aktualisieren')->assertSee('Manuell aktualisieren');
    }
}
