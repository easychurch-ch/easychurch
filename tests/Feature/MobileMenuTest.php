<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Navigation;
use App\Support\Permissions;
use App\Support\Settings;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Untere Leiste auf dem Handy: alles, was auf dem PC in der Seitenleiste steht, ist direkt oder unter «Mehr» erreichbar. */
class MobileMenuTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Settings::set('menu', 'sections', null);
        Settings::set('menu', 'custom', [['id' => 'infrastruktur', 'label' => 'Infrastruktur', 'icon' => 'building', 'level' => 'staff', 'section' => '', 'tabs' => [['id' => 'beamer', 'label' => 'Beamer', 'url' => '/beamer']]]]);
        Settings::set('auth', 'synology_url', 'https://nas.example.test');
        Permissions::flush();
    }

    private function user(string $tier, string $level): User
    {
        $u = User::create(['username' => 'mm-'.Str::random(8), 'name' => 'Handy '.Str::random(4), 'email' => Str::random(6).'@example.test', 'tier' => $tier]);
        $u->forceFill(['email_verified_at' => now(), 'level' => $level])->save();
        Permissions::flush();

        return $u;
    }

    public function test_every_menu_item_is_reachable(): void
    {
        $admin = $this->user('admin', 'leadership');
        $html = $this->actingAs($admin)->get('/overview')->assertOk()->getContent();
        $bottom = substr($html, strpos($html, '<nav class="bottom-nav"'));
        $nav = Navigation::for($admin);
        $all = array_merge($nav['main'], $nav['extra'], $nav['management'], $nav['infrastructure'], $nav['system'], ...array_column($nav['sections'], 'items'));
        $this->assertContains('Infrastruktur', array_column($all, 'label'));
        foreach ($all as $i) {
            $this->assertStringContainsString('href="'.e($i['url']).'"', $bottom, 'Fehlt auf dem Handy: '.$i['label']);
        }
        $this->assertStringContainsString('id="more-btn"', $bottom);
    }

    public function test_sections_follow_with_their_heading(): void
    {
        $item = fn (string $key, bool $active = false, ?array $todo = null) => ['key' => $key, 'label' => $key, 'icon' => 'grid', 'url' => '/'.$key, 'active' => $active, 'todo' => $todo];
        $nav = ['main' => array_map($item, ['portal', 'a', 'b', 'c', 'd', 'e', 'f', 'g']), 'extra' => [], 'management' => [], 'infrastructure' => [], 'system' => [],
            'sections' => [['key' => 'synology', 'label' => 'Dateiablage', 'items' => [$item('file', true, ['count' => 2, 'level' => 'orange', 'label' => 'x'])]]]];
        $m = Navigation::mobile($nav);
        $this->assertSame(['a', 'b', 'c', 'd', 'e', 'f'], array_column($m['bar'], 'key'));
        $this->assertSame(['', 'Dateiablage'], array_column($m['groups'], 'label'));
        $this->assertSame(['portal', 'g'], array_column($m['groups'][0]['items'], 'key'));
        $this->assertTrue($m['active']);
        $this->assertSame(2, $m['todo']['count']);
    }

    public function test_no_more_button_without_further_items(): void
    {
        $this->actingAs($this->user('community', 'visitor'))->get('/events')->assertOk()->assertDontSee('id="more-btn"', false);
    }
}
