<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Permissions;
use App\Support\Settings;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Logo: Standard von easychurch oder eigenes Logo (Systemadministration → Einstellungen). */
class LogoTest extends TestCase
{
    use DatabaseTransactions;

    private array $created = [];

    protected function setUp(): void
    {
        parent::setUp();
        Permissions::flush();
        Settings::flush();
        // Das echte Logo der Instanz darf nie angefasst werden: Beim Hochladen/Zurücksetzen löscht die Action das «alte» Logo
        // aus der Einstellung. Darum in der (zurückgerollten) Transaktion zuerst auf «kein Logo» stellen.
        Settings::set(Settings::CORE, 'logo', null);
    }

    protected function tearDown(): void
    {
        // Nur Dateien löschen, die dieser Test selbst angelegt hat.
        foreach ($this->created as $name) {
            @unlink(public_path('uploads/'.$name));
        }
        parent::tearDown();
    }

    private function admin(): User
    {
        return User::create(['username' => 'lg-'.Str::random(8), 'name' => 'Admin', 'tier' => 'admin']);
    }

    private function svg(string $body = '<rect width="10" height="10" fill="#fff"/>'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('logo.svg', '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10">'.$body.'</svg>');
    }

    public function test_default_logo_is_easychurch_and_shown_in_menu_and_login(): void
    {
        Settings::set(Settings::CORE, 'logo', null);   // unabhängig vom Stand der lokalen Datenbank
        $this->assertFalse(logo_info()['custom']);
        $this->enableSso();
        $this->get('/login')->assertOk()->assertSee('img/easychurch-logo.webp', false);
        $this->assertFileExists(public_path('img/easychurch-logo.webp'));
        $this->actingAs($this->admin())->get('/')->assertSee('img/easychurch-logo.webp', false);
    }

    public function test_admin_uploads_svg_logo_then_resets(): void
    {
        $this->actingAs($this->admin())->post('/admin/settings/logo', ['logo' => $this->svg()])->assertSessionHasNoErrors()->assertRedirect();
        Settings::flush();
        $info = logo_info();
        $this->assertTrue($info['custom']);
        $this->created[] = basename($info['url']);
        $this->assertFileExists(public_path('uploads/'.basename($info['url'])));
        $this->get('/')->assertSee('uploads/'.basename($info['url']), false);
        $this->delete('/admin/settings/logo')->assertRedirect();
        Settings::flush();
        $this->assertFalse(logo_info()['custom']);
        $this->assertFileDoesNotExist(public_path('uploads/'.basename($info['url'])));
    }

    public function test_svg_with_script_or_non_image_is_rejected(): void
    {
        $this->actingAs($this->admin());
        $this->post('/admin/settings/logo', ['logo' => $this->svg('<script>alert(1)</script>')])->assertSessionHasErrors('logo');
        $this->post('/admin/settings/logo', ['logo' => $this->svg('<rect onload="x()" width="1" height="1"/>')])->assertSessionHasErrors('logo');
        $this->post('/admin/settings/logo', ['logo' => UploadedFile::fake()->createWithContent('logo.png', 'das ist kein bild')])->assertSessionHasErrors('logo');
        $this->post('/admin/settings/logo', ['logo' => UploadedFile::fake()->createWithContent('logo.php', '<?php echo 1;')])->assertSessionHasErrors('logo');
        Settings::flush();
        $this->assertFalse(logo_info()['custom']);
    }

    public function test_only_settings_admins_may_change_the_logo(): void
    {
        $u = User::create(['username' => 'lu-'.Str::random(8), 'name' => 'Nur Benutzer', 'tier' => 'community']);
        Permissions::flush();
        $this->actingAs($u)->post('/admin/settings/logo', ['logo' => $this->svg()])->assertForbidden();
        $this->delete('/admin/settings/logo')->assertForbidden();
    }
}
