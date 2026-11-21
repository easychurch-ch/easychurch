<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Planungsübersicht (Matrix), Ein-/Austeilen per Klick, iCal-Links, Einstellungen. */
class RotaOverviewTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Permissions::flush();
    }

    private function admin(): User
    {
        return User::create(['username' => 'ro-'.Str::random(8), 'name' => 'Admin', 'tier' => 'admin']);
    }

    /** @return array{0: string, 1: string, 2: string, 3: string} Person, Dienst, Termin, Team */
    private function world(): array
    {
        $p = (string) Str::uuid7();
        DB::table('people_persons')->insert(['id' => $p, 'first_name' => 'Ova', 'last_name' => 'View'.Str::random(3), 'status' => 'member', 'created_at' => now(), 'updated_at' => now()]);
        $team = (string) Str::uuid7();
        DB::table('people_groups')->insert(['id' => $team, 'name' => 'T'.Str::random(4), 'is_team' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('people_group_members')->insert(['group_id' => $team, 'person_id' => $p, 'role' => 'member', 'created_at' => now(), 'updated_at' => now()]);
        $duty = (string) Str::uuid7();
        DB::table('rota_duties')->insert(['id' => $duty, 'name' => 'OD'.Str::random(4), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('rota_duty_groups')->insert(['duty_id' => $duty, 'group_id' => $team]);
        $eg = (string) Str::uuid7();
        DB::table('events_groups')->insert(['id' => $eg, 'name' => 'OG'.Str::random(4), 'has_rota' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('rota_duty_event_groups')->insert(['duty_id' => $duty, 'event_group_id' => $eg]);
        $e = (string) Str::uuid7();
        DB::table('events_events')->insert(['id' => $e, 'group_id' => $eg, 'title' => 'Matrix-Anlass', 'starts_at' => now()->addDay()->setTime(10, 0), 'ends_at' => now()->addDay()->setTime(11, 0), 'created_at' => now(), 'updated_at' => now()]);

        return [$p, $duty, $e, $team];
    }

    public function test_overview_shows_matrix_and_toggle_assigns(): void
    {
        [$p, $duty, $e] = $this->world();
        $m = now()->addDay()->format('Y-m');
        $this->actingAs($this->admin())->get("/rota?view=overview&m=$m")->assertOk()->assertSee('Matrix-Anlass')->assertSee('data-person="'.$p.'"', false);
        $this->postJson('/rota/toggle', ['event_id' => $e, 'duty_id' => $duty, 'person_id' => $p])->assertOk()->assertJson(['on' => true, 'count' => 1]);
        $this->assertSame(1, DB::table('rota_slots')->where(['event_id' => $e, 'person_id' => $p])->count());
        $this->postJson('/rota/toggle', ['event_id' => $e, 'duty_id' => $duty, 'person_id' => $p])->assertOk()->assertJson(['on' => false, 'count' => 0]);
    }

    public function test_overview_and_toggle_need_rota_write(): void
    {
        [$p, $duty, $e] = $this->world();
        $u = User::create(['username' => 'rc-'.Str::random(8), 'name' => 'Gast', 'tier' => 'community']);
        Permissions::flush();
        $this->actingAs($u)->postJson('/rota/toggle', ['event_id' => $e, 'duty_id' => $duty, 'person_id' => $p])->assertForbidden();
        $this->get('/rota?view=overview')->assertOk()->assertDontSee('data-ov', false);   // fällt auf öffentliche Ansicht zurück
    }

    public function test_ical_links_feed_and_renew(): void
    {
        [$p, $duty, $e] = $this->world();
        DB::table('rota_slots')->insert(['id' => (string) Str::uuid7(), 'event_id' => $e, 'duty_id' => $duty, 'person_id' => $p, 'assignee_name' => 'X', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->admin());
        $this->get('/rota/ical-links')->assertOk();
        $url = $this->postJson("/rota/ical-links/$p")->assertOk()->json('url');
        $this->assertSame($url, $this->postJson("/rota/ical-links/$p")->json('url'));     // bleibt gleich
        auth()->logout();
        $body = $this->get($url)->assertOk()->assertHeader('content-type', 'text/calendar; charset=utf-8')->getContent();
        $this->assertStringContainsString('SUMMARY:', $body);
        $this->assertStringContainsString('Matrix-Anlass', $body);
        $this->actingAs($this->admin());
        $new = $this->postJson("/rota/ical-links/$p?renew=1")->json('url');
        $this->assertNotSame($url, $new);
        auth()->logout();
        $this->get($url)->assertNotFound();                                                // alter Link ungültig
        $this->get('/rota/ical/'.str_repeat('a', 40).'.ics')->assertNotFound();
    }

    public function test_ical_link_only_own_person_without_permission(): void
    {
        [$p] = $this->world();
        $u = User::create(['username' => 'ri-'.Str::random(8), 'name' => 'Fremd', 'tier' => 'community']);
        Permissions::flush();
        $this->actingAs($u)->postJson("/rota/ical-links/$p")->assertForbidden();
        DB::table('people_persons')->where('id', $p)->update(['user_id' => $u->id]);
        $this->postJson("/rota/ical-links/$p")->assertOk();
    }

    public function test_settings_user_global_and_effects(): void
    {
        [$p, $duty, $e] = $this->world();
        $admin = $this->admin();
        Permissions::flush();
        $this->actingAs($admin)->get('/rota/settings')->assertOk()->assertSee('Standard-Ansicht');
        $this->put('/rota/settings/user', ['default_view' => 'overview', 'name_format' => 'short', 'person_sort' => 'last'])->assertRedirect();
        $this->assertSame('overview', \App\Modules\Rota\RotaRepo::prefs($admin->id)['default_view']);
        $this->get('/')->assertSee('view=overview', false);                    // Portal-Kachel und Menü folgen der Startansicht
        $this->put('/rota/settings/user', ['default_view' => 'nirgends', 'name_format' => 'full', 'person_sort' => 'first'])->assertSessionHasErrors('default_view');
        $this->put('/rota/settings/global', ['consensus_description' => 'Hallo Team', 'consensus_counts' => 'names', 'ical_past_days' => 90])->assertRedirect();
        $this->assertSame('Hallo Team', \App\Support\Settings::get('rota', 'consensus_description'));
        $this->put('/rota/settings/global', ['consensus_counts' => 'weird', 'ical_past_days' => 90])->assertSessionHasErrors('consensus_counts');
    }

    public function test_global_settings_need_admin_permission(): void
    {
        $u = User::create(['username' => 'rg-'.Str::random(8), 'name' => 'Nur Benutzer', 'tier' => 'community']);
        Permissions::flush();
        $this->actingAs($u)->get('/rota/settings?tab=global')->assertOk()->assertSee('Systemadministration');
        $this->put('/rota/settings/global', ['consensus_counts' => 'none', 'ical_past_days' => 0])->assertForbidden();
        $this->put('/rota/settings/user', ['default_view' => 'edit', 'name_format' => 'full', 'person_sort' => 'first'])->assertRedirect();
        $this->assertSame('public', \App\Modules\Rota\RotaRepo::prefs($u->id)['default_view']);   // ohne rota.write nicht Einteilen
    }
}
