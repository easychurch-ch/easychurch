<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\CustomMenu;
use App\Support\Permissions;
use App\Support\Settings;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Darstellung → Menü: eigene Menüpunkte für externe Seiten mit Tabs, Sichtbarkeit ab Stufe. */
class CustomMenuTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Settings::set('menu', 'custom', []);
        Settings::set('menu', 'custom_heading', null);
    }

    private function user(string $tier, string $level): User
    {
        $u = User::create(['username' => 'cm-'.Str::random(8), 'name' => 'Cm '.Str::random(4), 'email' => Str::random(6).'@example.test', 'tier' => $tier]);
        $u->forceFill(['email_verified_at' => now(), 'level' => $level])->save();
        Permissions::flush();

        return $u;
    }

    public function test_admin_page_suggests_infrastructure_example(): void
    {
        $this->actingAs($this->user('admin', 'leadership'))->get('/admin/menu')->assertOk()
            ->assertSee('Infrastruktur')->assertSee('Projektoren/Beamer | /beamer');
    }

    public function test_items_with_tabs_appear_for_staff_only(): void
    {
        $admin = $this->user('admin', 'leadership');
        $this->actingAs($admin)->put('/admin/menu', ['heading' => '', 'items' => [
            ['id' => '', 'label' => 'Infrastruktur', 'icon' => 'building', 'level' => 'staff', 'tabs' => "Projektoren/Beamer | /beamer\nNetz | https://net.example.test/"],
            ['id' => '', 'label' => '', 'icon' => 'grid', 'level' => 'staff', 'tabs' => ''],
        ]])->assertRedirect()->assertSessionHasNoErrors();

        $items = CustomMenu::items();
        $this->assertSame('infrastruktur', $items[0]['id']);
        $this->assertSame(['projektorenbeamer', 'netz'], array_column($items[0]['tabs'], 'id'));
        $this->actingAs($admin)->get('/admin/menu')->assertOk()->assertSee('Netz | https://net.example.test/');

        $staff = $this->user('staff', 'staff');
        $html = $this->actingAs($staff)->get('/overview')->assertOk()->getContent();
        $this->assertStringContainsString(route('links.show', 'infrastruktur'), $html);
        $this->actingAs($staff)->get('/seiten/infrastruktur')->assertOk()->assertSee('src="/beamer"', false)->assertSee('Netz');
        $this->actingAs($staff)->get('/seiten/infrastruktur/netz')->assertOk()->assertSee('src="https://net.example.test/"', false);
        $this->actingAs($staff)->get('/seiten/infrastruktur/gibtsnicht')->assertNotFound();

        $member = $this->user('community', 'member');
        $this->actingAs($member)->get('/overview')->assertOk()->assertDontSee(route('links.show', 'infrastruktur'));
        $this->actingAs($member)->get('/seiten/infrastruktur')->assertNotFound();
    }

    public function test_invalid_address_is_rejected_and_heading_adds_divider(): void
    {
        $admin = $this->user('admin', 'leadership');
        $this->actingAs($admin)->put('/admin/menu', ['items' => [['label' => 'X', 'level' => 'staff', 'tabs' => 'Seite | javascript:alert(1)']]])->assertSessionHasErrors();
        $this->assertSame([], CustomMenu::items());

        $this->actingAs($admin)->put('/admin/menu', ['heading' => 'Extern', 'items' => [['label' => 'Infrastruktur', 'level' => 'staff', 'tabs' => 'Beamer | /beamer']]])->assertSessionHasNoErrors();
        $this->actingAs($admin)->get('/overview')->assertSee('<span>Extern</span>', false);
    }

    public function test_only_design_right_may_save(): void
    {
        $this->actingAs($this->user('staff', 'staff'))->put('/admin/menu', ['items' => [['label' => 'X', 'tabs' => 'A | /a']]])->assertForbidden();
        $this->assertSame([], CustomMenu::items());
    }
}
