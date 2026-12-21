<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Auswahl rechts (Termingruppen, Räume, Gruppen, Personen beim Einteilen): auf dem Handy als Schublade mit Lasche am Rand. */
class DrawerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Permissions::flush();
    }

    private function admin(): User
    {
        return User::create(['username' => 'dr-'.Str::random(8), 'name' => 'Schublade Admin', 'tier' => 'admin']);
    }

    public function test_jede_auswahl_rechts_hat_eine_beschriftete_lasche(): void
    {
        $this->actingAs($this->admin());
        foreach ([
            '/events' => ['rightbar', 'Termingruppen'],
            '/reservations' => ['rightbar', 'Räume &amp; Infrastruktur'],
            '/people' => ['rightbar', 'Gruppen'],
            '/rota?view=edit' => ['plan-side', 'Personen'],
        ] as $url => [$id, $label]) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, 'data-drawer-open="'.$id.'"'), "Lasche fehlt: {$url}");
            $this->assertStringContainsString('id="'.$id.'" data-drawer', $html, "Schublade fehlt: {$url}");
            $this->assertStringContainsString('aria-label="'.$label.' einblenden"', $html, "Beschriftung: {$url}");
        }
    }

    public function test_seite_ohne_auswahl_hat_keine_lasche(): void
    {
        $this->actingAs($this->admin())->get('/overview')->assertOk()->assertDontSee('data-drawer-open', false);
    }

    public function test_lasche_zeigt_aktiven_gruppenfilter(): void
    {
        $id = (string) Str::uuid7();
        DB::table('people_groups')->insert(['id' => $id, 'name' => 'Lasche', 'is_team' => false, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->admin());
        $this->get('/people')->assertOk()->assertSee('class="drawer-tab"', false);
        $this->get('/people?f[groups]='.$id)->assertOk()->assertSee('class="drawer-tab on"', false);
    }
}
