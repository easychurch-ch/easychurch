<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\People\Models\Person;
use App\Modules\Rota\RotaPlanner;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Automatisches Einteilen als Entwurf: Vorgaben, Abwesenheit, Annehmen, Verwerfen, Zeitraum ändern. */
class RotaPlannerTest extends TestCase
{
    use DatabaseTransactions;

    private string $duty;

    private string $month;

    protected function setUp(): void
    {
        parent::setUp();
        // Weit in der Zukunft, damit nur die Termine dieses Tests im Zeitraum liegen
        $this->month = '2091-03';
        DB::table('rota_drafts')->delete();
        DB::table('rota_duties')->update(['people_needed' => 0]);
        $this->duty = (string) Str::uuid7();
        DB::table('rota_duties')->insert(['id' => $this->duty, 'name' => 'Auto '.Str::random(5), 'people_needed' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function admin(): User
    {
        $u = new User;
        $u->forceFill(['username' => 'pl-'.Str::random(8), 'name' => 'Planer', 'tier' => 'admin', 'level' => 'leadership', 'email_verified_at' => now()])->save();

        return $u;
    }

    private function person(?int $max = null): string
    {
        $id = Person::create(['first_name' => 'Plan', 'last_name' => 'P'.Str::random(6), 'status' => 'member'])->id;
        DB::table('rota_duty_people')->insert(['duty_id' => $this->duty, 'person_id' => $id, 'mode' => 'include']);
        if ($max !== null) {
            DB::table('rota_preferences')->insert(['duty_id' => $this->duty, 'person_id' => $id, 'max_per_month' => $max, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    private function event(string $date): string
    {
        $id = (string) Str::uuid7();
        DB::table('events_events')->insert(['id' => $id, 'title' => 'Gottesdienst', 'starts_at' => "$date 10:00:00", 'rota_enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('rota_event_duties')->insert(['event_id' => $id, 'duty_id' => $this->duty, 'mode' => 'add']);

        return $id;
    }

    private function proposals(): array
    {
        return DB::table('rota_draft_slots')->where('duty_id', $this->duty)->pluck('person_id', 'event_id')->all();
    }

    public function test_respects_preferences_absences_and_balances_load(): void
    {
        [$once, $paused, $free, $away] = [$this->person(1), $this->person(0), $this->person(), $this->person()];
        DB::table('finder_absences')->insert(['id' => (string) Str::uuid7(), 'person_id' => $away, 'person_name' => 'x', 'starts_on' => '2091-03-01', 'ends_on' => '2091-03-31', 'created_at' => now(), 'updated_at' => now()]);
        foreach (['2091-03-04', '2091-03-11', '2091-03-18', '2091-03-25'] as $d) {
            $this->event($d);
        }

        RotaPlanner::create('2091-03-01', '2091-04-01', null);
        $by = array_count_values($this->proposals());

        $this->assertSame(4, array_sum($by));
        $this->assertSame(1, $by[$once] ?? 0, 'höchstens einmal pro Monat');
        $this->assertSame(3, $by[$free] ?? 0);
        $this->assertArrayNotHasKey($paused, $by);
        $this->assertArrayNotHasKey($away, $by);
        $this->assertSame(0, DB::table('rota_slots')->where('duty_id', $this->duty)->count(), 'Entwurf steht noch nicht im Plan');
    }

    public function test_rotates_evenly_per_duty_and_never_twice_in_a_row(): void
    {
        [$a, $b, $c] = [$this->person(), $this->person(), $this->person()];
        // $a hat in einem anderen Dienst viele Einsätze: das zählt für diesen Dienst nicht
        $other = (string) Str::uuid7();
        DB::table('rota_duties')->insert(['id' => $other, 'name' => 'Andere '.Str::random(5), 'people_needed' => 0, 'created_at' => now(), 'updated_at' => now()]);
        foreach (['2091-01-07', '2091-01-14', '2091-01-21', '2091-01-28', '2091-02-04'] as $d) {
            $ev = (string) Str::uuid7();
            DB::table('events_events')->insert(['id' => $ev, 'title' => 'Früher', 'starts_at' => "$d 10:00:00", 'created_at' => now(), 'updated_at' => now()]);
            DB::table('rota_slots')->insert(['id' => (string) Str::uuid7(), 'event_id' => $ev, 'duty_id' => $other, 'person_id' => $a, 'assignee_name' => 'A', 'created_at' => now(), 'updated_at' => now()]);
        }
        $events = [];
        foreach (['2091-03-01', '2091-03-08', '2091-03-15', '2091-03-22', '2091-03-29', '2091-04-05'] as $d) {
            $events[] = $this->event($d);
        }

        RotaPlanner::create('2091-03-01', '2091-04-06', null);
        $plan = $this->proposals();
        $order = array_map(fn ($e) => $plan[$e] ?? null, $events);

        $this->assertSame([2, 2, 2], array_values(array_map(fn ($p) => count(array_keys($order, $p, true)), [$a, $b, $c])), 'alle gleich oft');
        for ($i = 1; $i < count($order); $i++) {
            $this->assertNotSame($order[$i - 1], $order[$i], 'nie zweimal hintereinander');
        }
    }

    public function test_absent_person_catches_up_so_everyone_ends_equal(): void
    {
        $people = [$this->person(), $this->person(), $this->person(), $away = $this->person()];
        DB::table('finder_absences')->insert(['id' => (string) Str::uuid7(), 'person_id' => $away, 'person_name' => 'x', 'starts_on' => '2091-03-01', 'ends_on' => '2091-03-20', 'created_at' => now(), 'updated_at' => now()]);
        $events = [];
        foreach (range(0, 11) as $i) {
            $events[] = $this->event(date('Y-m-d', strtotime("2091-03-01 +{$i} weeks")));
        }

        RotaPlanner::create('2091-03-01', '2091-06-01', null);
        $plan = $this->proposals();
        $order = array_map(fn ($e) => $plan[$e] ?? null, $events);

        $this->assertSame([3, 3, 3, 3], array_map(fn ($p) => count(array_keys($order, $p, true)), $people), 'am Schluss alle gleich oft');
        for ($i = 1; $i < count($order); $i++) {
            $this->assertNotSame($order[$i - 1], $order[$i], 'nie zweimal hintereinander');
        }
    }

    public function test_draft_can_be_resized_accepted_and_discarded(): void
    {
        $this->person();
        $this->person();
        $march = $this->event('2091-03-04');
        $april = $this->event('2091-04-08');
        $admin = $this->admin();
        $post = fn (string $url, int $span) => $this->actingAs($admin)->post($url, ['m' => $this->month, 'span' => $span, 'd' => [$this->duty]])->assertRedirect();

        $post('/rota/draft', 1);
        $this->assertSame([$march], array_keys($this->proposals()));
        $post('/rota/draft', 3);   // grösser: aufgefüllt
        $this->assertCount(2, $this->proposals());
        $post('/rota/draft', 1);   // kleiner: April fällt weg
        $this->assertSame([$march], array_keys($this->proposals()));
        $this->assertSame(1, DB::table('rota_drafts')->count());

        $this->actingAs($admin)->get('/rota?view=overview&m='.$this->month.'&span=1&d[]='.$this->duty)->assertOk()
            ->assertSee('Entwurf annehmen')->assertSee('ov-dot draft', false)->assertDontSee('Automatisch einteilen');

        $post('/rota/draft/accept', 1);
        $this->assertSame(1, DB::table('rota_slots')->where(['duty_id' => $this->duty, 'event_id' => $march])->count());
        $this->assertNull(RotaPlanner::draft());

        $post('/rota/draft', 3);
        $this->assertSame([$april], array_keys($this->proposals()), 'März ist besetzt');
        $this->actingAs($admin)->delete('/rota/draft', ['m' => $this->month, 'span' => 3])->assertRedirect();
        $this->assertSame(0, DB::table('rota_draft_slots')->count());
    }

    public function test_plans_only_the_selected_duties(): void
    {
        $first = $this->duty;
        $this->person();
        $second = (string) Str::uuid7();
        DB::table('rota_duties')->insert(['id' => $second, 'name' => 'Zweit '.Str::random(5), 'people_needed' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $member = Person::create(['first_name' => 'Zweit', 'last_name' => 'Z'.Str::random(6), 'status' => 'member'])->id;
        DB::table('rota_duty_people')->insert(['duty_id' => $second, 'person_id' => $member, 'mode' => 'include']);
        $event = $this->event('2091-03-04');
        DB::table('rota_event_duties')->insert(['event_id' => $event, 'duty_id' => $second, 'mode' => 'add']);
        $admin = $this->admin();
        $post = fn (array $sel) => $this->actingAs($admin)->post('/rota/draft', ['m' => $this->month, 'span' => 1] + $sel)->assertRedirect();
        $planned = fn () => DB::table('rota_draft_slots')->pluck('duty_id')->sort()->values()->all();
        $both = collect([$first, $second])->sort()->values()->all();

        $post(['d' => [$first]]);
        $this->assertSame([$first], $planned());
        $post(['d' => [$first, $second]]);   // Dienst dazu: wird aufgefüllt
        $this->assertSame($both, $planned());
        $post(['d' => [$second]]);   // der andere Dienst fällt weg
        $this->assertSame([$second], $planned());
        $this->actingAs($admin)->get('/rota?view=overview&span=1&m='.$this->month.'&d[]='.$second)->assertOk()->assertSee('Dienste:')->assertDontSee('Entwurf anpassen');
    }

    public function test_auto_planning_needs_one_to_five_duties(): void
    {
        $this->person();
        $this->event('2091-03-04');
        $admin = $this->admin();
        $hint = 'Wähle mindestens einen Dienst aus, maximal aber 5, um die Dienste automatisch zu planen.';

        // «Alle»: Knopf gesperrt mit Hinweis, und auch direkt abgeschickt entsteht kein Entwurf
        $this->actingAs($admin)->get('/rota?view=overview&span=1&m='.$this->month)->assertOk()
            ->assertSee($hint)->assertSee('disabled aria-disabled="true"', false);
        $this->actingAs($admin)->post('/rota/draft', ['m' => $this->month, 'span' => 1])->assertRedirect()->assertSessionHas('status', $hint);
        $six = array_map(fn () => (string) Str::uuid7(), range(1, 6));
        $this->actingAs($admin)->post('/rota/draft', ['m' => $this->month, 'span' => 1, 'd' => $six])->assertSessionHas('status', $hint);
        $this->assertNull(RotaPlanner::draft());

        // ein Dienst gewählt: Knopf aktiv
        $this->actingAs($admin)->get('/rota?view=overview&span=1&m='.$this->month.'&d[]='.$this->duty)->assertOk()
            ->assertSee('Automatisch einteilen')->assertDontSee('aria-disabled="true"', false);
    }

    public function test_person_saves_preference_and_others_cannot_plan(): void
    {
        $u = new User;
        $u->forceFill(['username' => 'pl-'.Str::random(8), 'name' => 'Mitglied', 'tier' => 'community', 'level' => 'member', 'email_verified_at' => now()])->save();
        $me = $this->person();
        DB::table('people_persons')->where('id', $me)->update(['user_id' => $u->id]);

        $this->actingAs($u)->post('/rota/consensus/preference', ['duty_id' => $this->duty, 'max_per_month' => '2'])->assertRedirect();
        $this->assertDatabaseHas('rota_preferences', ['duty_id' => $this->duty, 'person_id' => $me, 'max_per_month' => 2]);
        $this->actingAs($u)->get('/rota/consensus')->assertOk()->assertSee('höchstens 2× pro Monat');
        $this->actingAs($u)->post('/rota/consensus/preference', ['duty_id' => $this->duty, 'max_per_month' => ''])->assertRedirect();
        $this->assertDatabaseMissing('rota_preferences', ['duty_id' => $this->duty, 'person_id' => $me]);
        $this->actingAs($u)->post('/rota/draft', ['m' => $this->month, 'span' => 1])->assertForbidden();
    }
}
