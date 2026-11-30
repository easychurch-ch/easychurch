<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Konsensus (Verfügbarkeit Ja/Vielleicht/Nein) und Absenzen mit Personenbezug. */
class ConsensusTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Permissions::flush();
    }

    /** @return array{0: User, 1: string, 2: string, 3: string, 4: string} Benutzer mit Person, Person, Dienst, Termin, Gruppe */
    private function world(bool $consensus = true): array
    {
        $u = User::create(['username' => 'cs-'.Str::random(8), 'name' => 'Mitarbeiter', 'tier' => 'community']);
        $p = (string) Str::uuid7();
        DB::table('people_persons')->insert(['id' => $p, 'user_id' => $u->id, 'first_name' => 'Mia', 'last_name' => 'Kons'.Str::random(3), 'status' => 'member', 'created_at' => now(), 'updated_at' => now()]);
        $team = (string) Str::uuid7();
        DB::table('people_groups')->insert(['id' => $team, 'name' => 'T'.Str::random(4), 'is_team' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('people_group_members')->insert(['group_id' => $team, 'person_id' => $p, 'role' => 'member', 'created_at' => now(), 'updated_at' => now()]);
        $duty = (string) Str::uuid7();
        DB::table('rota_duties')->insert(['id' => $duty, 'name' => 'KD'.Str::random(4), 'allow_consensus' => $consensus, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('rota_duty_groups')->insert(['duty_id' => $duty, 'group_id' => $team]);
        $eg = (string) Str::uuid7();
        DB::table('events_groups')->insert(['id' => $eg, 'name' => 'EG'.Str::random(4), 'has_rota' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('rota_duty_event_groups')->insert(['duty_id' => $duty, 'event_group_id' => $eg]);
        $e = (string) Str::uuid7();
        DB::table('events_events')->insert(['id' => $e, 'group_id' => $eg, 'title' => 'Konsensus-Anlass', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHour(), 'created_at' => now(), 'updated_at' => now()]);

        return [$u, $p, $duty, $e, $team];
    }

    public function test_ein_termin_eine_karte_eine_antwort_fuer_alle_dienste_vergangenes_ausgeblendet(): void
    {
        [$u, $p, $duty, $e, $team] = $this->world();
        // zweiter Dienst mit Konsensus am selben Termin
        $duty2 = (string) Str::uuid7();
        DB::table('rota_duties')->insert(['id' => $duty2, 'name' => 'Zweitdienst', 'allow_consensus' => true, 'consensus_description' => 'Mit \"Nein\" markieren', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('rota_duty_groups')->insert(['duty_id' => $duty2, 'group_id' => $team]);
        $eg = DB::table('events_events')->where('id', $e)->value('group_id');
        DB::table('rota_duty_event_groups')->insert(['duty_id' => $duty2, 'event_group_id' => $eg]);
        // vergangener Termin im selben Monat (falls noch im Monat möglich)
        $past = (string) Str::uuid7();
        DB::table('events_events')->insert(['id' => $past, 'group_id' => $eg, 'title' => 'Vorbei-Anlass', 'starts_at' => now()->subHours(2), 'ends_at' => now()->subHour(), 'created_at' => now(), 'updated_at' => now()]);

        $html = $this->actingAs($u)->get('/rota/consensus?m='.now()->addDay()->format('Y-m'))->assertOk()
            ->assertSee('Zweitdienst')->assertSee('Terminfinder → Abwesenheiten')->assertSee('das ganze Jahr')
            ->assertSee('Mit "Nein" markieren')->assertDontSee('\&quot;', false)->assertDontSee('Vorbei-Anlass')->getContent();
        $this->assertSame(1, substr_count($html, 'Konsensus-Anlass'), 'ein Termin erscheint nur einmal');

        $this->post('/rota/consensus', ['event_id' => $e, 'duty_ids' => [$duty, $duty2], 'answer' => 'no'])->assertRedirect();
        $this->assertSame(['no', 'no'], DB::table('rota_consensus')->where(['event_id' => $e, 'person_id' => $p])->pluck('answer')->all());
    }

    public function test_answer_and_clear_own_availability(): void
    {
        [$u, $p, $duty, $e] = $this->world();
        $this->actingAs($u)->get('/rota/consensus?m='.now()->addDay()->format('Y-m'))->assertOk()->assertSee('Konsensus-Anlass');
        $this->postJson('/rota/consensus', ['event_id' => $e, 'duty_id' => $duty, 'answer' => 'maybe'])->assertOk();
        $this->assertSame('maybe', DB::table('rota_consensus')->where(['event_id' => $e, 'person_id' => $p])->value('answer'));
        $this->postJson('/rota/consensus', ['event_id' => $e, 'duty_id' => $duty, 'answer' => 'yes']);
        $this->assertSame('yes', DB::table('rota_consensus')->where(['event_id' => $e, 'person_id' => $p])->value('answer'));
        $this->postJson('/rota/consensus', ['event_id' => $e, 'duty_id' => $duty, 'answer' => 'clear']);
        $this->assertSame(0, DB::table('rota_consensus')->where('event_id', $e)->count());
    }

    public function test_consensus_needs_to_be_enabled_per_duty(): void
    {
        [$u, , $duty, $e] = $this->world(false);
        $this->actingAs($u)->postJson('/rota/consensus', ['event_id' => $e, 'duty_id' => $duty, 'answer' => 'yes'])->assertStatus(422);
    }

    public function test_others_cannot_be_answered_for_without_permission(): void
    {
        [$u, $p, $duty, $e] = $this->world();
        $other = User::create(['username' => 'cx-'.Str::random(8), 'name' => 'Fremd', 'tier' => 'community']);
        $op = (string) Str::uuid7();
        DB::table('people_persons')->insert(['id' => $op, 'user_id' => $other->id, 'first_name' => 'Otto', 'last_name' => 'Fremd', 'status' => 'member', 'created_at' => now(), 'updated_at' => now()]);
        // person_id wird ohne Recht ignoriert → Antwort landet bei der eigenen Person
        $this->actingAs($u)->postJson('/rota/consensus', ['event_id' => $e, 'duty_id' => $duty, 'answer' => 'no', 'person_id' => $op])->assertOk();
        $this->assertSame(0, DB::table('rota_consensus')->where('person_id', $op)->count());
        $this->assertSame(1, DB::table('rota_consensus')->where('person_id', $p)->count());
        // Mit rota.write darf man für andere eintragen
        $admin = User::create(['username' => 'ca-'.Str::random(8), 'name' => 'Admin', 'tier' => 'admin']);
        Permissions::flush();
        $this->actingAs($admin)->postJson('/rota/consensus', ['event_id' => $e, 'duty_id' => $duty, 'answer' => 'yes', 'person_id' => $p])->assertOk();
        $this->assertSame('yes', DB::table('rota_consensus')->where('person_id', $p)->value('answer'));
    }

    public function test_plan_receives_consensus_and_absence_by_person(): void
    {
        [$u, $p, $duty, $e] = $this->world();
        $admin = User::create(['username' => 'cp-'.Str::random(8), 'name' => 'Admin', 'tier' => 'admin']);
        Permissions::flush();
        DB::table('rota_consensus')->insert(['event_id' => $e, 'duty_id' => $duty, 'person_id' => $p, 'answer' => 'no', 'created_at' => now(), 'updated_at' => now()]);
        $day = now()->addDay()->format('Y-m-d');
        // Absenz für andere Person erfassen (Verwaltung); Name weicht bewusst ab → Zuordnung über person_id
        $this->actingAs($admin)->post('/finder/absences', ['person_id' => $p, 'starts_on' => $day, 'reason' => 'Ferien'])->assertRedirect();
        $this->assertSame(1, DB::table('finder_absences')->where(['person_id' => $p, 'reason' => 'Ferien'])->count());
        $html = $this->get('/rota?view=edit&m='.now()->addDay()->format('Y-m'))->assertOk()->getContent();
        $this->assertStringContainsString('"no"', $html);
        $this->assertStringContainsString('Ferien', $html);
    }

    public function test_duty_form_stores_consensus_setting(): void
    {
        $admin = User::create(['username' => 'cd-'.Str::random(8), 'name' => 'Admin', 'tier' => 'admin']);
        Permissions::flush();
        $this->actingAs($admin)->post('/rota/duties', ['name' => 'ZKons', 'allow_consensus' => 1, 'consensus_description' => 'Bitte Nein markieren'])->assertRedirect();
        $d = DB::table('rota_duties')->where('name', 'ZKons')->first();
        $this->assertTrue((bool) $d->allow_consensus);
        $this->assertSame('Bitte Nein markieren', $d->consensus_description);
    }
}
