<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Impersonation;
use App\Support\Permissions;
use App\Support\Tour;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Tutorial durch das Portal: einmal beim ersten Login, pro Konto gemerkt, nur mit sichtbaren Bereichen. */
class TourTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Permissions::flush();
    }

    private function user(string $level): User
    {
        $u = new User;
        $u->forceFill(['username' => 'tour-'.Str::random(8), 'name' => 'Tina Tour', 'tier' => in_array($level, ['member', 'visitor'], true) ? 'community' : 'staff', 'level' => $level, 'email_verified_at' => now()])->save();

        return $u->refresh();
    }

    public function test_startet_beim_ersten_mal_und_danach_nicht_mehr(): void
    {
        $u = $this->user('member');
        $this->actingAs($u)->get('/')->assertOk()->assertSee('id="tour"', false)->assertSee('Willkommen, Tina Tour!');
        $this->get('/')->assertSee('id="tour"', false);   // nur anschauen genügt nicht: erst nach Beenden oder Überspringen
        $this->post('/tour/seen')->assertNoContent();
        $this->assertSame('full', $u->refresh()->tour_seen);
        $this->get('/')->assertOk()->assertDontSee('id="tour"', false);
        // Von Hand über die Hilfe
        $this->get('/help')->assertOk()->assertSee('?tour=1', false);
        $this->get('/?tour=1')->assertOk()->assertSee('id="tour"', false);
    }

    public function test_besucher_bekommt_ihn_nach_der_freischaltung_nochmals(): void
    {
        $u = $this->user('visitor');
        $this->actingAs($u)->get('/')->assertOk()->assertSee('id="tour"', false);
        $this->post('/tour/seen')->assertNoContent();
        $this->assertSame('visitor', $u->refresh()->tour_seen);
        $this->assertFalse(Tour::due($u));
        $u->forceFill(['level' => 'member'])->save();
        $this->assertTrue(Tour::due($u));
    }

    public function test_erklaert_nur_was_die_person_sieht(): void
    {
        $titles = fn (User $u) => array_column(Tour::steps($u), 'title');
        $visitor = $titles($this->user('visitor'));
        $this->assertContains('Termine', $visitor);
        $this->assertNotContains('Dienstplan', $visitor);
        $this->assertNotContains('Austausch', $visitor);
        $this->assertNotContains('Administration', $visitor);

        $admin = $this->user('employee');
        $admin->forceFill(['tier' => 'admin'])->save();
        foreach (['Übersicht', 'Personen', 'Gruppen', 'Termine', 'Reservationen', 'Dienstplan', 'Austausch', 'Administration'] as $t) {
            $this->assertContains($t, $titles($admin));
        }
        foreach (Tour::steps($admin) as $s) {
            $this->assertNotSame('', $s['title']);
            $this->assertStringNotContainsString('tour.', $s['title'].$s['text']);
        }
    }

    public function test_jede_kachel_des_tutorials_gibt_es_im_portal(): void
    {
        $u = $this->user('employee');
        $u->forceFill(['tier' => 'admin'])->save();
        $html = $this->actingAs($u)->get('/')->assertOk()->getContent();
        foreach (Tour::steps($u) as $s) {
            foreach ($s['target'] as $sel) {
                if (preg_match('/^\[data-tile="(.+)"\]$/', $sel, $m)) {
                    $this->assertStringContainsString('data-tile="'.e($m[1]).'"', $html);
                }
            }
        }
    }

    public function test_angenommene_identitaet_startet_und_merkt_nichts(): void
    {
        $u = $this->user('member');
        $admin = $this->user('employee');
        $this->actingAs($u)->withSession([Impersonation::KEY => $admin->id])->get('/')->assertOk()->assertDontSee('id="tour"', false);
        $this->post('/tour/seen')->assertNoContent();
        $this->assertNull($u->refresh()->tour_seen);
    }

    public function test_ohne_anmeldung_nicht_moeglich(): void
    {
        $this->post('/tour/seen')->assertRedirect('/login');
    }
}
