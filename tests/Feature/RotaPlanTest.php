<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Rota\RotaRepo;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Gruppen/Teams, Dienste (Teams, direkte Personen, Ausschlüsse), Standard pro Termingruppe, ad hoc pro Termin, Einteilen. */
class RotaPlanTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Permissions::flush();
    }

    private function admin(): User
    {
        return User::create(['username' => 'rp-'.Str::random(8), 'name' => 'Plan Admin', 'tier' => 'admin']);
    }

    private function person(string $first, string $last): string
    {
        $id = (string) Str::uuid7();
        DB::table('people_persons')->insert(['id' => $id, 'first_name' => $first, 'last_name' => $last, 'status' => 'member', 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function group(string $name, bool $team, ?string $parent = null): string
    {
        $id = (string) Str::uuid7();
        DB::table('people_groups')->insert(['id' => $id, 'name' => $name, 'is_team' => $team, 'parent_id' => $parent, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function member(string $group, string $person, string $role = 'member'): void
    {
        DB::table('people_group_members')->insert(['group_id' => $group, 'person_id' => $person, 'role' => $role, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function duty(string $name = 'Technik'): string
    {
        $id = (string) Str::uuid7();
        DB::table('rota_duties')->insert(['id' => $id, 'name' => $name.' '.Str::random(4), 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function eventGroup(bool $hasRota): string
    {
        $id = (string) Str::uuid7();
        DB::table('events_groups')->insert(['id' => $id, 'name' => 'G '.Str::random(4), 'has_rota' => $hasRota, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function event(?string $group, ?bool $rotaEnabled = null): string
    {
        $id = (string) Str::uuid7();
        DB::table('events_events')->insert(['id' => $id, 'group_id' => $group, 'title' => 'T '.Str::random(4), 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHour(),
            'rota_enabled' => $rotaEnabled, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    public function test_group_crud_and_members(): void
    {
        $a = $this->admin();
        $p = $this->person('Anna', 'Muster');
        $this->actingAs($a)->post('/people/groups', ['name' => 'Technik-Team', 'is_team' => 1])->assertRedirect();
        $g = DB::table('people_groups')->where('name', 'Technik-Team')->first();
        $this->assertTrue((bool) $g->is_team);
        $this->post("/people/groups/{$g->id}/members", ['person_id' => $p, 'role' => 'leader'])->assertRedirect();
        $this->assertSame('leader', DB::table('people_group_members')->where(['group_id' => $g->id, 'person_id' => $p])->value('role'));
        $this->get("/people/groups/{$g->id}")->assertOk()->assertSee('Anna Muster');
        $this->get('/people/groups?q=Technik-Team')->assertOk()->assertSee('Technik-Team');
        $this->get('/people/lookup?q=Muster')->assertOk()->assertJsonFragment(['name' => 'Anna Muster']);
        $this->put("/people/groups/{$g->id}", ['name' => 'Technik-Team', 'parent_id' => $g->id])->assertStatus(422); // nicht in sich selbst
    }

    public function test_groups_need_permission_to_change(): void
    {
        $u = User::create(['username' => 'ro-'.Str::random(8), 'name' => 'Leser', 'tier' => 'staff']);
        $role = (string) Str::uuid7();
        DB::table('core_roles')->insert(['id' => $role, 'name' => 'R '.Str::random(5), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('core_role_permissions')->insert(['role_id' => $role, 'permission_key' => 'people.read']);
        DB::table('core_user_roles')->insert(['user_id' => $u->id, 'role_id' => $role]);
        Permissions::flush();
        $this->actingAs($u)->get('/people/groups')->assertOk();
        $this->post('/people/groups', ['name' => 'X'])->assertForbidden();
    }

    public function test_candidates_are_team_members_plus_direct_minus_excluded(): void
    {
        $team = $this->group('Musik', true);
        $sub = $this->group('Band 1', false, $team);
        [$a, $b, $c, $d] = [$this->person('A', 'Eins'), $this->person('B', 'Zwei'), $this->person('C', 'Drei'), $this->person('D', 'Vier')];
        $this->member($team, $a);
        $this->member($sub, $b);      // Untergruppe zählt mit
        $duty = $this->duty();
        DB::table('rota_duty_groups')->insert(['duty_id' => $duty, 'group_id' => $team]);
        DB::table('rota_duty_people')->insert([['duty_id' => $duty, 'person_id' => $c, 'mode' => 'include'], ['duty_id' => $duty, 'person_id' => $a, 'mode' => 'exclude']]);

        $ids = array_keys(RotaRepo::candidates($duty));
        sort($ids);
        $expected = [$b, $c];
        sort($expected);
        $this->assertSame($expected, $ids);
        $this->assertNotContains($d, $ids);
        $this->assertSame([$b], RotaRepo::dutyTeams($duty)[0]['members']);
    }

    public function test_duty_form_saves_teams_and_event_groups(): void
    {
        $a = $this->admin();
        $team = $this->group('Kiosk-Team', true);
        $notTeam = $this->group('Kein Team', false);
        $eg = $this->eventGroup(true);
        $this->actingAs($a)->post('/rota/duties', ['name' => 'ZKiosk', 'groups' => [$team, $notTeam], 'event_groups' => [$eg]])->assertRedirect();
        $duty = DB::table('rota_duties')->where('name', 'ZKiosk')->value('id');
        $this->assertSame([$team], DB::table('rota_duty_groups')->where('duty_id', $duty)->pluck('group_id')->all());   // Nicht-Team wird ignoriert
        $this->assertSame([$eg], DB::table('rota_duty_event_groups')->where('duty_id', $duty)->pluck('event_group_id')->all());
        $p = $this->person('Pia', 'Direkt');
        $this->post("/rota/duties/$duty/people", ['person_id' => $p, 'mode' => 'include'])->assertRedirect();
        $this->get("/rota/duties/$duty")->assertOk()->assertSee('Pia Direkt');
        $this->get('/rota/duties?q=ZKiosk')->assertOk()->assertSee('ZKiosk');
    }

    public function test_duties_default_per_event_group_with_override_and_ad_hoc(): void
    {
        $withRota = $this->eventGroup(true);
        $without = $this->eventGroup(false);
        $d1 = $this->duty('Predigt');
        $d2 = $this->duty('Kaffee');
        DB::table('rota_duty_event_groups')->insert([['duty_id' => $d1, 'event_group_id' => $withRota], ['duty_id' => $d2, 'event_group_id' => $withRota]]);

        $e = $this->event($withRota);                       // Standard: Dienste ja
        $this->assertEqualsCanonicalizing([$d1, $d2], RotaRepo::eventDuties($e));

        DB::table('rota_event_duties')->insert(['event_id' => $e, 'duty_id' => $d2, 'mode' => 'exclude']);   // abgewählt
        $this->assertSame([$d1], RotaRepo::eventDuties($e));

        $off = $this->event($withRota, false);              // Termin ohne Dienste
        $this->assertSame([], RotaRepo::eventDuties($off));

        $plain = $this->event($without);                    // Gruppe ohne Dienste → keine …
        $this->assertSame([], RotaRepo::eventDuties($plain));
        DB::table('events_events')->where('id', $plain)->update(['rota_enabled' => true]);
        DB::table('rota_event_duties')->insert(['event_id' => $plain, 'duty_id' => $d1, 'mode' => 'add']);   // … ad hoc ja
        $this->assertSame([$d1], RotaRepo::eventDuties($plain));
    }

    public function test_event_form_stores_rota_choices(): void
    {
        $a = $this->admin();
        $g = $this->eventGroup(true);
        $d1 = $this->duty('A');
        $d2 = $this->duty('B');
        DB::table('rota_duty_event_groups')->insert(['duty_id' => $d1, 'event_group_id' => $g]);
        $this->actingAs($a)->post('/events', ['title' => 'Mit Diensten', 'group_id' => $g, 'date' => now()->addDays(3)->format('Y-m-d'), 'start' => '10:00', 'end' => '11:00',
            'rota_mode' => 'default', 'duties' => [$d2]])->assertRedirect();
        $e = DB::table('events_events')->where('title', 'Mit Diensten')->value('id');
        // Standard d1 abgewählt, d2 ad hoc ergänzt
        $this->assertSame([$d2], RotaRepo::eventDuties($e));
        $this->assertSame('exclude', DB::table('rota_event_duties')->where(['event_id' => $e, 'duty_id' => $d1])->value('mode'));

        $this->put("/events/$e", ['title' => 'Mit Diensten', 'group_id' => $g, 'date' => now()->addDays(3)->format('Y-m-d'), 'start' => '10:00', 'end' => '11:00', 'rota_mode' => 'off']);
        $this->assertSame([], RotaRepo::eventDuties($e));
    }

    public function test_assign_by_person_and_ad_hoc_duty_in_plan(): void
    {
        $a = $this->admin();
        $g = $this->eventGroup(true);
        $d = $this->duty('Ton');
        $d2 = $this->duty('Licht');
        DB::table('rota_duty_event_groups')->insert(['duty_id' => $d, 'event_group_id' => $g]);
        $e = $this->event($g);
        $p = $this->person('Tom', 'Ton');
        $this->actingAs($a)->postJson('/rota/assign', ['event_id' => $e, 'duty_id' => $d, 'person_id' => $p])->assertOk();
        $this->postJson('/rota/assign', ['event_id' => $e, 'duty_id' => $d, 'person_id' => $p])->assertOk()->assertJson(['duplicate' => true]);
        $this->assertSame(1, DB::table('rota_slots')->where('event_id', $e)->count());
        $this->postJson('/rota/assign', ['event_id' => $e, 'duty_id' => $d])->assertStatus(422);

        // Dienst mit Einteilungen lässt sich nicht entfernen, ein anderer ad hoc ergänzen
        $this->postJson("/rota/events/$e/duties", ['duty_id' => $d, 'action' => 'remove'])->assertStatus(422);
        $this->postJson("/rota/events/$e/duties", ['duty_id' => $d2, 'action' => 'add'])->assertOk();
        $this->assertEqualsCanonicalizing([$d, $d2], RotaRepo::eventDuties($e));

        $month = now()->addDay()->format('Y-m');
        $this->get("/rota?view=edit&m=$month")->assertOk()->assertSee('Tom Ton');
    }

    public function test_plan_marks_absence_and_double_booking_data(): void
    {
        $a = $this->admin();
        $team = $this->group('T', true);
        $p = $this->person('Abi', 'Sent');
        $this->member($team, $p);
        $g = $this->eventGroup(true);
        $d = $this->duty('X');
        DB::table('rota_duty_groups')->insert(['duty_id' => $d, 'group_id' => $team]);
        DB::table('rota_duty_event_groups')->insert(['duty_id' => $d, 'event_group_id' => $g]);
        $e = $this->event($g);
        $day = now()->addDay()->format('Y-m-d');
        DB::table('finder_absences')->insert(['id' => (string) Str::uuid7(), 'user_id' => $a->id, 'person_name' => 'Abi Sent', 'starts_on' => $day, 'ends_on' => $day, 'reason' => 'Ferien', 'created_at' => now(), 'updated_at' => now()]);
        $html = $this->actingAs($a)->get('/rota?view=edit&m='.now()->addDay()->format('Y-m'))->assertOk()->getContent();
        $this->assertStringContainsString('Ferien', $html);   // Abwesenheit steht in den Plan-Daten
        $this->assertStringContainsString($p, $html);
    }

    /** Öffentlicher Dienstplan: nur Anlässe ab heute, der nächste noch laufende oder kommende ist markiert und aufgeklappt. */
    public function test_public_plan_hides_past_and_marks_next(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2037-03-10 12:00')); // weit voraus: keine anderen Termine in der Datenbank
        $g = $this->eventGroup(true);
        DB::table('rota_duty_event_groups')->insert(['event_group_id' => $g, 'duty_id' => $this->duty()]);
        $at = function (string $title, $start, $end, ?string $group) {
            $id = $this->event($group);
            DB::table('events_events')->where('id', $id)->update(['title' => $title, 'starts_at' => $start, 'ends_at' => $end]);

            return $id;
        };
        $at('Von gestern', now()->subDay(), now()->subDay()->addHour(), $g);
        $at('Heute früh', today()->setTime(8, 0), today()->setTime(9, 0), $g);
        $next = $at('Heute Abend', today()->setTime(19, 0), today()->setTime(20, 0), $g);
        $at('Nächste Woche', now()->addWeek(), null, $g);
        $at('Ohne Dienste', now()->addWeek(), null, $this->eventGroup(true));

        $this->assertSame($next, RotaRepo::nextId(RotaRepo::upcoming()));
        $html = $this->actingAs($this->admin())->get('/rota')->assertOk()
            ->assertDontSee('Von gestern')->assertDontSee('Ohne Dienste')
            ->assertSeeInOrder(['Heute früh', 'Als Nächstes · heute', 'Heute Abend', 'Nächste Woche'])->getContent();
        $this->assertSame(1, substr_count($html, 'duty-card is-next'));
    }

    public function test_public_plan_without_events(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2037-03-10 12:00'));
        $this->actingAs($this->admin())->get('/rota')->assertOk()->assertSee('keine kommenden Anlässe')->assertDontSee('data-duty-all>', false);
    }
}
