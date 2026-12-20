<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Help;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Hilfe: Fragezeichen oben rechts, Hilfeseite, Kontexthilfe (blaues i) im Fenster. */
class HelpTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Permissions::flush();
    }

    private function user(string $tier = 'staff', ?string $level = null): User
    {
        $u = User::create(['username' => 'h-'.Str::random(7), 'name' => 'Hanna Hilfe '.Str::random(3), 'tier' => $tier, 'level' => $level ?? ($tier === 'staff' ? 'staff' : 'member')]);
        Permissions::flush();

        return $u;
    }

    public function test_jedes_thema_ist_vollstaendig_und_zeigt_auf_bestehende_seiten(): void
    {
        $areas = Help::areas();
        foreach (Help::topics() as $key => $t) {
            $this->assertMatchesRegularExpression('/^[a-z0-9-]+$/', $key);
            $this->assertArrayHasKey($t['area'] ?? '', $areas, "Bereich fehlt: {$key}");
            $this->assertNotEmpty($t['title'] ?? '', "Titel fehlt: {$key}");
            $this->assertNotEmpty($t['intro'] ?? '', "Einleitung fehlt: {$key}");
            $this->assertNotEmpty($t['faq'] ?? [], "Fragen fehlen: {$key}");
            foreach ($t['faq'] as $qa) {
                $this->assertCount(2, $qa, "Frage/Antwort unvollständig: {$key}");
                $this->assertStringNotContainsString('Mitarbeitende', $qa[0].$qa[1]);
            }
            foreach ((array) ($t['routes'] ?? []) as $r) {
                $name = explode('?', $r)[0];
                $this->assertTrue(Route::has($name), "Route {$name} im Thema {$key} gibt es nicht");
            }
            foreach ((array) ($t['can'] ?? []) as $p) {
                $this->assertArrayHasKey($p, config('permissions'), "Recht {$p} im Thema {$key} gibt es nicht");
            }
        }
    }

    public function test_fragezeichen_und_hilfeseite(): void
    {
        $u = $this->user();
        // Fragezeichen oben rechts führt zum Thema der Seite
        $this->actingAs($u)->get('/events')->assertOk()
            ->assertSee('id="help-btn"', false)->assertSee('help?t=events#events', false)
            ->assertSee('data-help-page="events"', false)->assertSee('id="help-dialog"', false);
        // Ganze Hilfe
        $this->get('/help?t=events')->assertOk()->assertSee('So findest du dich zurecht')->assertSee('Kalender')->assertSee('help-current', false);
    }

    public function test_kontexthilfe_im_fenster(): void
    {
        $this->actingAs($this->user())->get('/help/rota-auto')->assertOk()
            ->assertSee('data-help-title="Automatisch einteilen"', false)->assertSee('Entwurf annehmen')->assertDontSee('<html', false);
        $this->get('/help/gibt-es-nicht')->assertNotFound();
        // Unteransicht (?view=…) hat ein eigenes Thema
        $this->get('/finder?view=absences')->assertOk()->assertSee('data-help-page="absences"', false);
    }

    public function test_besucher_sieht_hilfe_ohne_interne_themen(): void
    {
        $v = $this->user('community', 'visitor');
        $this->actingAs($v)->get('/help')->assertOk()->assertSee('Reservationen')->assertDontSee('Planungsübersicht')->assertDontSee('Rollen und Rechte')->assertDontSee('Personenliste');
        $this->get('/help/events')->assertOk();
    }

    public function test_ohne_anmeldung_keine_hilfe(): void
    {
        $this->get('/help')->assertRedirect('/login');
    }
}
