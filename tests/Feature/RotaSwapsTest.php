<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Rota\RotaSwaps;
use App\Support\Permissions;
use App\Support\RotaAccess;
use App\Support\Todos;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Dienstbörse: Ersatz suchen, übernehmen, abtauschen, Mails. */
class RotaSwapsTest extends TestCase
{
    use DatabaseTransactions;

    private string $duty;

    private string $group;

    private string $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->reset();
        $now = ['created_at' => now(), 'updated_at' => now()];
        [$this->duty, $this->group, $this->team] = [(string) Str::uuid7(), (string) Str::uuid7(), (string) Str::uuid7()];
        DB::table('people_groups')->insert(['id' => $this->team, 'name' => 'Team '.Str::random(4), 'is_team' => true] + $now);
        DB::table('rota_duties')->insert(['id' => $this->duty, 'name' => 'Kaffee', 'allow_consensus' => true] + $now);
        DB::table('rota_duty_groups')->insert(['duty_id' => $this->duty, 'group_id' => $this->team]);
        DB::table('events_groups')->insert(['id' => $this->group, 'name' => 'EG'.Str::random(4), 'has_rota' => true] + $now);
        DB::table('rota_duty_event_groups')->insert(['duty_id' => $this->duty, 'event_group_id' => $this->group]);
    }

    private function reset(): void
    {
        Permissions::flush();
        RotaAccess::flush();
        Todos::flush();
    }

    /** @return array{0: ?User, 1: string} */
    private function person(string $first, bool $account = true): array
    {
        $u = $account ? User::create(['username' => 'sw-'.Str::random(8), 'name' => $first, 'email' => strtolower($first).Str::random(5).'@example.org', 'tier' => 'staff', 'level' => 'staff']) : null;
        $p = (string) Str::uuid7();
        DB::table('people_persons')->insert(['id' => $p, 'user_id' => $u?->id, 'first_name' => $first, 'last_name' => 'Tausch', 'status' => 'member', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('people_group_members')->insert(['group_id' => $this->team, 'person_id' => $p, 'role' => 'member', 'created_at' => now(), 'updated_at' => now()]);

        return [$u, $p];
    }

    private function event(int $days): string
    {
        $id = (string) Str::uuid7();
        $at = today()->addDays($days)->setTime(9, 30);
        DB::table('events_events')->insert(['id' => $id, 'group_id' => $this->group, 'title' => 'Gottesdienst', 'starts_at' => $at, 'ends_at' => $at->copy()->addHour(), 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function slot(string $event, string $person): string
    {
        $id = (string) Str::uuid7();
        DB::table('rota_slots')->insert(['id' => $id, 'event_id' => $event, 'duty_id' => $this->duty, 'person_id' => $person, 'assignee_name' => 'x', 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function as(User $u): static
    {
        $this->reset();

        return $this->actingAs($u);
    }

    private function holder(string $slot): ?string
    {
        return DB::table('rota_slots')->where('id', $slot)->value('person_id');
    }

    /** @return list<array{to: string, subject: string, text: string}> seit dem letzten Aufruf verschickte Mails */
    private function mails(): array
    {
        $t = Mail::mailer()->getSymfonyTransport();
        $out = $t->messages()->map(fn ($m) => ['to' => $m->getOriginalMessage()->getTo()[0]->getAddress(), 'subject' => $m->getOriginalMessage()->getSubject(), 'text' => $m->getOriginalMessage()->getTextBody()])->all();
        $t->flush();

        return $out;
    }

    public function test_fragt_nur_verfuegbare_und_wer_zuerst_uebernimmt_steht_im_plan(): void
    {
        [$anna, $pAnna] = $this->person('Anna');
        [$ben, $pBen] = $this->person('Ben');
        [$cleo, $pCleo] = $this->person('Cleo');
        [, $pAway] = $this->person('Weg');
        [, $pNo] = $this->person('Nein');
        [, $pPause] = $this->person('Pause');
        [, $pBusy] = $this->person('Besetzt');
        [, $pNone] = $this->person('Kontolos', false);
        $event = $this->event(10);
        $slot = $this->slot($event, $pAnna);
        $this->slot($event, $pBusy);
        $day = today()->addDays(10)->format('Y-m-d');
        DB::table('finder_absences')->insert(['id' => (string) Str::uuid7(), 'person_id' => $pAway, 'person_name' => 'Weg Tausch', 'starts_on' => $day, 'ends_on' => $day, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('rota_consensus')->insert(['event_id' => $event, 'duty_id' => $this->duty, 'person_id' => $pNo, 'answer' => 'no', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('rota_preferences')->insert(['duty_id' => $this->duty, 'person_id' => $pPause, 'max_per_month' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $this->as($anna)->get('/rota?view=mine')->assertOk()->assertSee("/rota/swaps/new/{$slot}", false);
        $this->get("/rota/swaps/new/{$slot}")->assertOk()->assertSee('2 Personen werden angefragt')->assertSee('Kontolos Tausch');
        $this->post("/rota/swaps/new/{$slot}", ['note' => 'Ich muss arbeiten.'])->assertRedirect('/rota/swaps')->assertSessionHas('status');
        $swap = DB::table('rota_swaps')->where('slot_id', $slot)->value('id');
        $this->assertEqualsCanonicalizing([$pBen, $pCleo], DB::table('rota_swap_people')->where('swap_id', $swap)->pluck('person_id')->all());
        $this->assertSame($pAnna, $this->holder($slot), 'bis zur Übernahme bleibt die Einteilung');

        $mails = $this->mails();
        $this->assertEqualsCanonicalizing([$ben->email, $cleo->email], array_column($mails, 'to'));
        $this->assertStringContainsString('kann ich leider nicht', $mails[0]['text']);
        $this->assertStringContainsString('Ich muss arbeiten.', $mails[0]['text']);
        $this->assertStringContainsString(route('rota.swaps'), $mails[0]['text']);

        // zweite Anfrage für denselben Dienst geht nicht
        $this->as($anna)->post("/rota/swaps/new/{$slot}")->assertSessionHas('error');
        $this->assertSame([], $this->mails());

        // Zahl im Menü, dann übernehmen
        $this->as($ben)->get('/rota/swaps')->assertOk()->assertSee('1 Dienst im Team sucht Ersatz')->assertSee('Übernehmen')->assertSee('badge-orange', false);
        $this->post("/rota/swaps/{$swap}/take")->assertSessionHas('status');
        $this->assertSame($pBen, $this->holder($slot));
        $this->assertSame('Ben Tausch', DB::table('rota_slots')->where('id', $slot)->value('assignee_name'));

        // Erledigt-Mail an alle Angefragten und die anfragende Person
        $mails = $this->mails();
        $this->assertEqualsCanonicalizing([$anna->email, $ben->email, $cleo->email], array_column($mails, 'to'));
        $this->assertStringContainsString('Ben Tausch übernimmt', $mails[0]['text']);
        $this->assertStringContainsString('erledigt', $mails[0]['text']);

        // zu spät: Plan bleibt
        $this->as($cleo)->post("/rota/swaps/{$swap}/take")->assertSessionHas('error');
        $this->assertSame($pBen, $this->holder($slot));
        $this->assertSame(0, RotaSwaps::pendingCount($cleo));
        $this->get('/rota/swaps')->assertOk()->assertSee('übernommen');
    }

    public function test_abtauschen_nur_an_freigegebenen_terminen(): void
    {
        [$anna, $pAnna] = $this->person('Anna');
        [$ben, $pBen] = $this->person('Ben');
        $slot = $this->slot($this->event(10), $pAnna);
        [$e1, $e2, $e3] = [$this->event(17), $this->event(24), $this->event(31)];
        [$s1, $s2, $s3] = [$this->slot($e1, $pBen), $this->slot($e2, $pBen), $this->slot($e3, $pBen)];
        // am 31. Tag ist Anna abwesend: gar nicht wählbar
        $day = today()->addDays(31)->format('Y-m-d');
        DB::table('finder_absences')->insert(['id' => (string) Str::uuid7(), 'person_id' => $pAnna, 'person_name' => 'Anna Tausch', 'starts_on' => $day, 'ends_on' => $day, 'created_at' => now(), 'updated_at' => now()]);
        $this->as($anna)->get("/rota/swaps/new/{$slot}")->assertOk()->assertSee($e1)->assertSee($e2)->assertDontSee($e3);
        $this->post("/rota/swaps/new/{$slot}", ['swap' => 1, 'events' => [$e1, $e3]])->assertSessionHas('status');
        $swap = DB::table('rota_swaps')->where('slot_id', $slot)->value('id');
        $this->mails();

        $this->as($ben)->get('/rota/swaps')->assertOk()->assertSee($s1)->assertDontSee($s2)->assertDontSee($s3);
        $this->post("/rota/swaps/{$swap}/take", ['swap' => 1])->assertSessionHasErrors('offer');
        $this->post("/rota/swaps/{$swap}/take", ['swap' => 1, 'offer' => $s2])->assertSessionHas('error');
        $this->assertSame($pAnna, $this->holder($slot), 'nicht freigegeben: nichts geändert');

        $this->post("/rota/swaps/{$swap}/take", ['swap' => 1, 'offer' => $s1])->assertSessionHas('status');
        $this->assertSame([$pBen, $pAnna, $pBen], [$this->holder($slot), $this->holder($s1), $this->holder($s2)]);
        $this->assertSame('swapped', DB::table('rota_swaps')->where('id', $swap)->value('status'));
        $this->assertStringContainsString('Dafür übernimmt Anna Tausch', $this->mails()[0]['text']);
    }

    public function test_angebot_ohne_kreuz_ist_nur_uebernehmen(): void
    {
        [$anna, $pAnna] = $this->person('Anna');
        [$ben, $pBen] = $this->person('Ben');
        $slot = $this->slot($this->event(10), $pAnna);
        $e1 = $this->event(17);
        $s1 = $this->slot($e1, $pBen);
        $this->as($anna)->post("/rota/swaps/new/{$slot}", ['swap' => 1, 'events' => [$e1]]);
        $swap = DB::table('rota_swaps')->where('slot_id', $slot)->value('id');
        $this->as($ben)->post("/rota/swaps/{$swap}/take", ['offer' => $s1])->assertSessionHas('status');   // Auswahl ist im Formular immer vorhanden
        $this->assertSame([$pBen, $pBen], [$this->holder($slot), $this->holder($s1)]);
    }

    public function test_absagen_zurueckziehen_und_fremde(): void
    {
        [$anna, $pAnna] = $this->person('Anna');
        [$ben, $pBen] = $this->person('Ben');
        $event = $this->event(10);
        $slot = $this->slot($event, $pAnna);
        $this->as($ben)->get("/rota/swaps/new/{$slot}")->assertNotFound();   // fremder Dienst
        $this->as($anna)->post("/rota/swaps/new/{$slot}");
        $swap = DB::table('rota_swaps')->where('slot_id', $slot)->value('id');
        [$dora] = $this->person('Dora');   // kam erst nachher ins Team: nicht angefragt
        $this->as($dora)->post("/rota/swaps/{$swap}/take")->assertNotFound();
        $this->delete("/rota/swaps/{$swap}")->assertNotFound();
        $this->mails();

        $this->as($ben)->post("/rota/swaps/{$swap}/decline")->assertRedirect('/rota/swaps');
        $this->assertSame(0, RotaSwaps::pendingCount($ben));
        $this->assertSame(1, RotaSwaps::deadCount($anna));
        $mails = $this->mails();
        $this->assertSame([$anna->email], array_column($mails, 'to'));
        $this->assertStringContainsString('Kein Ersatz', $mails[0]['subject']);
        $this->as($ben)->get('/rota/swaps')->assertSee('Doch übernehmen');

        $this->as($anna)->delete("/rota/swaps/{$swap}")->assertSessionHas('status');
        $this->as($ben)->post("/rota/swaps/{$swap}/take")->assertSessionHas('error');
        $this->assertSame($pAnna, $this->holder($slot));
        $this->assertSame([], $this->mails());
    }

    public function test_anfrage_verfaellt_wenn_die_planung_umteilt(): void
    {
        [$anna, $pAnna] = $this->person('Anna');
        [$ben, $pBen] = $this->person('Ben');
        $slot = $this->slot($this->event(10), $pAnna);
        $this->as($anna)->post("/rota/swaps/new/{$slot}");
        $swap = DB::table('rota_swaps')->where('slot_id', $slot)->value('id');
        DB::table('rota_slots')->where('id', $slot)->delete();
        $this->assertSame(0, RotaSwaps::pendingCount($ben));
        $this->as($ben)->post("/rota/swaps/{$swap}/take")->assertSessionHas('error');
        $this->assertFalse(DB::table('rota_slots')->where('person_id', $pBen)->exists());
    }

    public function test_doppelter_dienst_am_selben_tag_wird_verhindert(): void
    {
        [$anna, $pAnna] = $this->person('Anna');
        [$ben, $pBen] = $this->person('Ben');
        $event = $this->event(10);
        $slot = $this->slot($event, $pAnna);
        $this->as($anna)->post("/rota/swaps/new/{$slot}");
        $this->slot($event, $pBen);   // inzwischen von der Planung eingeteilt
        $swap = DB::table('rota_swaps')->where('slot_id', $slot)->value('id');
        $this->as($ben)->post("/rota/swaps/{$swap}/take")->assertSessionHas('error');
        $this->assertSame($pAnna, $this->holder($slot));
    }
}
