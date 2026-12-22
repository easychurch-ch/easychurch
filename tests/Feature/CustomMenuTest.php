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
        Settings::set('menu', 'sections', null);
        Settings::set('menu', 'plugin_sections', null);
    }

    protected function tearDown(): void
    {
        Settings::flush();   // Zwischenspeicher gilt pro Prozess, sonst sehen andere Tests diese Menüpunkte
        parent::tearDown();
    }

    private function user(string $tier, string $level): User
    {
        $u = User::create(['username' => 'cm-'.Str::random(8), 'name' => 'Cm '.Str::random(4), 'email' => Str::random(6).'@example.test', 'tier' => $tier]);
        $u->forceFill(['email_verified_at' => now(), 'level' => $level])->save();
        Permissions::flush();

        return $u;
    }

    /** Ohne Menüpunkte darf die Seite keinen Beispiel-Eintrag mitschicken: Er kam sonst nach dem Entfernen immer wieder. */
    public function test_last_item_can_be_removed_and_stays_removed(): void
    {
        $admin = $this->user('admin', 'leadership');
        $item = ['id' => 'infrastruktur', 'label' => 'Infrastruktur', 'level' => 'staff', 'tabs' => 'Projektoren/Beamer | /beamer'];
        $this->actingAs($admin)->put('/admin/menu', ['items' => [$item]])->assertSessionHasNoErrors();
        $this->actingAs($admin)->get('/admin/menu')->assertOk()->assertSee('name="items[0][delete]"', false);

        $this->actingAs($admin)->put('/admin/menu', ['items' => [$item + ['delete' => 1], ['id' => '', 'label' => '', 'tabs' => '']]])->assertSessionHasNoErrors();
        $this->assertSame([], CustomMenu::items());
        $this->actingAs($admin)->get('/admin/menu')->assertOk()->assertSee('Noch keine eigenen Menüpunkte')
            ->assertDontSee('[delete]', false)->assertDontSee('value="Infrastruktur"', false);
    }

    public function test_new_item_with_error_keeps_input_in_dialog(): void
    {
        $admin = $this->user('admin', 'leadership');
        $this->actingAs($admin)->from('/admin/menu')->followingRedirects()
            ->put('/admin/menu', ['items' => [['id' => '', 'label' => 'Netzwerk', 'level' => 'staff', 'tabs' => 'Seite | falsch']]])
            ->assertOk()->assertSee('value="Netzwerk"', false)->assertSee('aria-labelledby="item-dlg-title" data-open', false)->assertDontSee('[delete]', false);
    }

    public function test_items_with_tabs_appear_for_staff_only(): void
    {
        $admin = $this->user('admin', 'leadership');
        $this->actingAs($admin)->put('/admin/menu', ['items' => [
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

    public function test_invalid_address_is_rejected(): void
    {
        $admin = $this->user('admin', 'leadership');
        $this->actingAs($admin)->put('/admin/menu', ['items' => [['label' => 'X', 'level' => 'staff', 'tabs' => 'Seite | javascript:alert(1)']]])->assertSessionHasErrors();
        $this->assertSame([], CustomMenu::items());
    }

    public function test_sections_are_created_freely_and_items_assigned(): void
    {
        $admin = $this->user('admin', 'leadership');
        $item = ['label' => 'Infrastruktur', 'level' => 'staff', 'tabs' => 'Beamer | /beamer'];
        // Neuer Abschnitt, leer: Menüpunkt steht ohne Trennlinie bei den easychurch-Punkten
        $this->actingAs($admin)->put('/admin/menu', ['sections' => [['id' => '', 'label' => 'Technik'], ['id' => 'synology', 'label' => '']], 'items' => [$item]])->assertSessionHasNoErrors();
        $this->assertSame(['technik', 'synology'], array_column(CustomMenu::sections(), 'id'));
        $html = $this->actingAs($admin)->get('/overview')->getContent();
        $this->assertStringNotContainsString('<span>Technik</span>', $html);   // ohne Punkte keine Trennlinie
        $this->assertSame(['custom-infrastruktur'], array_column(\App\Support\Navigation::for($admin)['extra'], 'key'));

        // Zuweisen: Trennlinie erscheint mit dem Menüpunkt darunter
        $this->actingAs($admin)->put('/admin/menu', ['sections' => [['id' => 'technik', 'label' => 'Technik'], ['id' => 'synology', 'label' => '']], 'items' => [$item + ['id' => 'infrastruktur', 'section' => 'technik']]])->assertSessionHasNoErrors();
        $html = $this->actingAs($admin)->get('/overview')->getContent();
        $this->assertGreaterThan(strpos($html, '<span>Technik</span>'), strpos($html, route('links.show', 'infrastruktur')));
        $nav = \App\Support\Navigation::for($admin);
        $this->assertSame([], $nav['extra']);
        $this->assertSame(['technik'], array_column($nav['sections'], 'key'));

        // Abschnitt entfernen: Menüpunkt rückt zu den easychurch-Punkten
        $this->actingAs($admin)->put('/admin/menu', ['sections' => [['id' => 'technik', 'label' => 'Technik', 'delete' => 1]], 'items' => [$item + ['id' => 'infrastruktur', 'section' => 'technik']]])->assertSessionHasNoErrors();
        $this->assertSame('', CustomMenu::items()[0]['section']);
        $this->assertSame(['synology'], array_column(CustomMenu::sections(), 'id'));
    }

    public function test_items_can_be_added_to_file_storage_section(): void
    {
        $admin = $this->user('admin', 'leadership');
        $this->actingAs($admin)->put('/admin/menu', ['sections' => [['id' => 'synology', 'label' => 'Ablage']], 'items' => [['label' => 'Drive', 'level' => 'staff', 'section' => 'synology', 'tabs' => 'Drive | /drive']]])->assertSessionHasNoErrors();
        $this->assertSame('Ablage', \App\Support\Synology::menuLabel());
        $html = $this->actingAs($admin)->get('/overview')->getContent();
        $this->assertGreaterThan(strpos($html, '<span>Ablage</span>'), strpos($html, route('links.show', 'drive')));
        Settings::set('auth', 'synology_menu_label', null);
    }

    public function test_old_heading_becomes_section(): void
    {
        Settings::set('menu', 'custom', [['id' => 'infra', 'label' => 'Infrastruktur', 'level' => 'staff', 'tabs' => [['label' => 'Beamer', 'url' => '/beamer']]]]);
        Settings::set('menu', 'custom_heading', 'Infrastruktur');
        $this->assertSame(['infrastruktur', 'synology'], array_column(CustomMenu::sections(), 'id'));
        $this->assertSame('infrastruktur', CustomMenu::items()[0]['section']);
    }

    public function test_only_design_right_may_save(): void
    {
        $this->actingAs($this->user('staff', 'staff'))->put('/admin/menu', ['items' => [['label' => 'X', 'tabs' => 'A | /a']]])->assertForbidden();
        $this->assertSame([], CustomMenu::items());
    }
}
