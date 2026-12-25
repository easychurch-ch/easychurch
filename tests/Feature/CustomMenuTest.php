<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\CustomMenu;
use App\Support\Navigation;
use App\Support\Permissions;
use App\Support\Plugins\Plugins;
use App\Support\Settings;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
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
        foreach (['plugin_sections', 'order', 'places', 'parents'] as $k) {
            Settings::set('menu', $k, null);
        }
    }

    private function plugin(string $id, string $label): void
    {
        DB::table('core_plugins')->insert(['id' => $id, 'name' => $label, 'version' => '1.0.0', 'source_type' => 'zip', 'api_key_hash' => hash('sha256', $id), 'secret' => 'x', 'active' => true, 'scopes' => '[]',
            'manifest' => json_encode(['id' => $id, 'name' => $label, 'menu' => ['label' => $label, 'icon' => 'key', 'permission' => 'view', 'tile' => ''], 'permissions' => ['view' => 'Öffnen'], 'scopes' => [], 'config' => [], 'hooks' => []]),
            'created_at' => now(), 'updated_at' => now()]);
        Plugins::registerPermissions();
        Plugins::flush();
    }

    /** Menü einer Person: Abschnitt => Schlüssel, untergeordnete mit «>» */
    private function menuOf(User $u): array
    {
        $nav = Navigation::for($u);
        $keys = fn ($items) => array_merge([], ...array_map(fn ($i) => array_merge([$i['key']], array_map(fn ($c) => '>'.$c['key'], $i['nested'])), $items));

        return ['' => $keys($nav['top'])] + array_map($keys, array_column($nav['sections'], 'items', 'key'));
    }

    public function test_menu_is_arranged_by_dragging(): void
    {
        $admin = $this->user('admin', 'leadership');
        $this->plugin('tbeamer', 'Beamer');
        $this->plugin('tglutz', 'Glutz eAccess');
        $this->plugin('txlock', 'XLOCK');
        $sections = [['id' => 'infrastructure', 'label' => 'Infrastruktur'], ['id' => 'synology', 'label' => ''], ['id' => 'technik', 'label' => 'Technik']];
        $this->actingAs($admin)->put('/admin/menu', ['sections' => $sections, 'layout' => ['section:', 'portal', 'events', 'overview',
            'section:technik', 'plugin-tbeamer', 'chat', 'section:infrastructure', 'keys', '>plugin-txlock', '>plugin-tglutz', 'section:synology']])->assertSessionHasNoErrors();

        $menu = $this->menuOf($admin);
        $this->assertSame(['portal', 'events', 'overview'], array_slice($menu[''], 0, 3));
        $this->assertContains('people', $menu['']);   // nicht genannte Punkte gehen nicht verloren
        $this->assertNotContains('chat', $menu['']);
        $this->assertSame(['plugin-tbeamer', 'chat'], $menu['technik']);
        $this->assertSame(['keys', '>plugin-txlock', '>plugin-tglutz'], $menu['infrastructure']);
        $this->assertSame(['', 'technik', 'infrastructure'], array_keys($menu));

        // eingerückt unter «Schlüssel»: zugeklappt, auf der Seite selbst offen; auch auf dem Handy und im Portal erreichbar
        $html = $this->get('/overview')->assertOk()->getContent();
        $this->assertStringContainsString('id="nested-keys" hidden', $html);
        $this->assertStringContainsString(route('apps.show', 'txlock'), substr($html, strpos($html, '<nav class="bottom-nav"')));
        $this->assertStringNotContainsString('id="nested-keys" hidden', $this->get('/keys')->assertOk()->getContent());
        $cards = collect($this->get('/')->assertOk()->viewData('cards'))->keyBy(1);
        $this->assertSame(['Schlüssel', 'XLOCK', 'Glutz eAccess'], array_column($cards['Infrastruktur'][7], 2));
        $this->assertSame(['Beamer'], array_column($cards['Technik'][7], 2));   // «Austausch» hat seine eigene Kachel
        $this->assertTrue($cards->has('Austausch'));
        $this->get('/admin/menu')->assertOk()->assertSee('value="&gt;plugin-txlock"', false);

        // Abschnitt entfernen: Seine Punkte rücken samt Unterordnung in den obersten Teil
        $sections[0]['delete'] = 1;
        $this->put('/admin/menu', ['sections' => $sections, 'layout' => ['section:', 'portal', 'section:infrastructure', 'keys', '>plugin-txlock', 'plugin-tglutz']])->assertSessionHasNoErrors();
        $menu = $this->menuOf($admin);
        $this->assertArrayNotHasKey('infrastructure', $menu);
        $this->assertSame(['portal', 'keys', '>plugin-txlock', 'plugin-tglutz'], array_slice($menu[''], 0, 4));
    }

    public function test_nested_item_stays_reachable_without_its_parent(): void
    {
        $admin = $this->user('admin', 'leadership');
        $tabs = [['label' => 'Seite', 'url' => '/x']];
        CustomMenu::save([['id' => 'chef', 'label' => 'Chef', 'level' => 'leadership', 'tabs' => $tabs], ['id' => 'alle', 'label' => 'Alle', 'level' => 'staff', 'tabs' => $tabs]], [['id' => 'technik', 'label' => 'Technik']], [],
            CustomMenu::parseLayout(['section:technik', 'custom-chef', '>custom-alle']));
        $this->assertSame(['custom-chef', '>custom-alle'], $this->menuOf($admin)['technik']);
        $this->assertSame(['custom-alle'], $this->menuOf($this->user('staff', 'staff'))['technik']);
        // Ist ein Punkt einem mit eigener Kachel untergeordnet, steht er im Portal dort
        CustomMenu::place('custom-alle', '', 'events');
        $cards = collect($this->actingAs($admin)->get('/')->assertOk()->viewData('cards'))->keyBy(1);
        $this->assertContains('Alle', array_column($cards['Termine'][7], 2));
        $this->assertSame(['Chef'], array_column($cards['Technik'][7], 2));
    }

    public function test_layout_ignores_nonsense(): void
    {
        $l = CustomMenu::parseLayout(['>a', 'portal', '>b', 'c', '>d', '>c', 'c', '<x>', 'section:t', '>e']);
        $this->assertSame(['a', 'portal', 'b', 'c', 'd', 'e'], $l['order']);
        $this->assertSame(['d' => 'c'], $l['parents']);   // nichts unter «Portal», nichts über die Abschnittsgrenze
        $this->assertSame('t', $l['places']['e']);
    }

    public function test_input_error_keeps_the_arrangement(): void
    {
        $admin = $this->user('admin', 'leadership');
        CustomMenu::save([['id' => 'netz', 'label' => 'Netz', 'level' => 'staff', 'tabs' => [['label' => 'Seite', 'url' => '/x']]]], []);
        $html = $this->actingAs($admin)->from('/admin/menu')->followingRedirects()->put('/admin/menu', ['sections' => [['id' => 'synology', 'label' => 'Ablage']],
            'items' => [['id' => 'netz', 'label' => 'Netz', 'level' => 'staff', 'tabs' => 'Seite | falsch']], 'layout' => ['section:', 'portal', 'chat', '>custom-netz', 'section:synology', 'events']])->assertOk()->getContent();
        $this->assertStringContainsString('value="&gt;custom-netz"', $html);
        $this->assertStringContainsString('aria-labelledby="item-netz-title" data-open', $html);
        $this->assertGreaterThan(strpos($html, 'value="section:synology"'), strpos($html, 'value="events"'));
        $this->assertSame([], (array) Settings::get('menu', 'order', []));
    }

    public function test_place_in_menu_is_chosen_at_the_plugin(): void
    {
        $admin = $this->user('admin', 'leadership');
        $this->plugin('tglutz', 'Glutz eAccess');
        $this->actingAs($admin)->get('/admin/plugins/tglutz')->assertOk()->assertSee('Platz im Menü')->assertSee('Eingerückt unter «Schlüssel»');
        $this->put('/admin/plugins/tglutz/menu', ['place' => '>keys'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(['keys', '>plugin-tglutz'], $this->menuOf($admin)['infrastructure']);
        $this->put('/admin/plugins/tglutz/menu', ['place' => 'section:'])->assertRedirect();
        $this->assertContains('plugin-tglutz', $this->menuOf($admin)['']);
        $this->put('/admin/plugins/tglutz/menu', ['place' => 'section:gibtsnicht'])->assertStatus(422);
        $this->actingAs($this->user('staff', 'staff'))->put('/admin/plugins/tglutz/menu', ['place' => 'section:'])->assertForbidden();
    }

    public function test_synology_order_is_the_same_in_both_places(): void
    {
        Settings::set('auth', 'synology_services', ['file', 'audio', 'photo']);
        CustomMenu::save([], [], [], CustomMenu::parseLayout(['section:', 'synology-photo', 'events', 'section:synology', 'synology-file', 'synology-audio']));
        $this->assertSame(['photo', 'file', 'audio'], \App\Support\Synology::selected());
        Settings::set('auth', 'synology_services', ['audio', 'photo', 'file']);
        CustomMenu::followSynologyOrder();
        $this->assertSame(['synology-audio', 'events', 'synology-photo', 'synology-file'], Settings::get('menu', 'order'));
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
        $this->actingAs($admin)->get('/admin/menu')->assertOk()
            ->assertDontSee('name="items[0][delete]"', false)->assertDontSee('id="item-infrastruktur"', false);
    }

    public function test_new_item_with_error_keeps_input_in_dialog(): void
    {
        $admin = $this->user('admin', 'leadership');
        $this->actingAs($admin)->from('/admin/menu')->followingRedirects()
            ->put('/admin/menu', ['items' => [['id' => '', 'label' => 'Netzwerk', 'level' => 'staff', 'tabs' => 'Seite | falsch']]])
            ->assertOk()->assertSee('value="Netzwerk"', false)->assertSee('aria-labelledby="item-dlg-title" data-open', false)->assertDontSee('name="items[0][delete]"', false);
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
        $this->assertSame(['infrastructure', 'technik'], array_column($nav['sections'], 'key'));   // «Schlüssel» bringt seinen Abschnitt mit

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
