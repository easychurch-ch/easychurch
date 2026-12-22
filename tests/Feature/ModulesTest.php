<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Termine, Reservationen, Dienstplan, Terminfinder, Portal. Jeder Test wird zurückgerollt. */
class ModulesTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Permissions::flush();
    }

    private function user(string $tier = 'staff', array $perms = []): User
    {
        $u = User::create(['username' => 'm-'.Str::random(7), 'name' => 'Max Muster '.Str::random(3), 'tier' => $tier]);
        if ($perms) {
            $role = (string) Str::uuid7();
            DB::table('core_roles')->insert(['id' => $role, 'name' => 'R '.Str::random(6), 'created_at' => now(), 'updated_at' => now()]);
            foreach ($perms as $p) {
                DB::table('core_role_permissions')->insert(['role_id' => $role, 'permission_key' => $p]);
            }
            DB::table('core_user_roles')->insert(['user_id' => $u->id, 'role_id' => $role]);
        }
        Permissions::flush();

        return $u;
    }

    private function event(array $v = []): string
    {
        $id = (string) Str::uuid7();
        DB::table('events_events')->insert($v + ['id' => $id, 'title' => 'Testanlass '.Str::random(4), 'starts_at' => now()->addDay()->setTime(10, 0), 'ends_at' => now()->addDay()->setTime(11, 0), 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    public function test_portal_und_oeffentliche_seiten_fuer_gaeste(): void
    {
        // Anonym: nur die Anmeldung
        foreach (['/', '/events', '/reservations', '/rota', '/overview', '/events.ics', '/finder', '/info/x'] as $u) {
            $this->get($u)->assertRedirect('/login');
        }
        $this->enableSso();
        $this->get('/login')->assertOk();
        // Besucher: öffentlicher Kalender und Raumreservierung, sonst nichts
        $v = User::create(['username' => 'v-'.Str::random(7), 'name' => 'Besucher', 'tier' => 'community', 'level' => 'visitor']);
        $this->actingAs($v)->get('/')->assertOk()->assertSee('Termine')->assertSee('Reservationen')->assertDontSee('Dienstplan')->assertDontSee('Alle Personen')->assertSee('Personen');
        foreach (['/events', '/events?view=month', '/reservations', '/reservations?view=plan', '/events.ics', '/account'] as $u) {
            $this->get($u)->assertOk();
        }
        foreach (['/rota', '/overview', '/finder', '/reservations/new', '/events/list', '/info/x', '/people/groups'] as $u) {
            $this->get($u)->assertForbidden();
        }
        $this->get('/people')->assertRedirect(route('persons.search'));   // Besucher: nur die Suche
        // Mitglied (verknüpft): dazu Übersicht und Dienstplan
        $this->actingAs($this->user('community'));
        foreach (['/', '/overview', '/rota', '/finder'] as $u) {
            $this->get($u)->assertOk();
        }
    }

    public function test_besucher_sehen_nur_publizierte_termine(): void
    {
        $this->event(['title' => 'GeheimerAnlass', 'is_published' => false]);
        $this->event(['title' => 'OeffentlicherAnlass', 'is_published' => true]);
        $m = now()->addDay()->format('Y-m');
        $v = User::create(['username' => 'v-'.Str::random(7), 'name' => 'Besucher', 'tier' => 'community', 'level' => 'visitor']);
        $this->actingAs($v)->get("/events?m={$m}")->assertSee('OeffentlicherAnlass')->assertDontSee('GeheimerAnlass');
        $this->get('/events.ics')->assertSee('OeffentlicherAnlass')->assertDontSee('GeheimerAnlass');
        $this->actingAs($this->user())->get("/events?m={$m}")->assertSee('GeheimerAnlass');
    }

    public function test_termin_erfassen_nur_mit_recht(): void
    {
        $data = ['title' => 'Neuer Termin XY', 'date' => '2027-03-05', 'start' => '19:00', 'end' => '21:00', 'is_published' => 1];
        $this->actingAs($this->user())->post('/events', $data)->assertForbidden();
        $this->actingAs($this->user('staff', ['events.write']))->post('/events', $data)->assertRedirect();
        $this->assertSame('2027-03-05 19:00:00', DB::table('events_events')->where('title', 'Neuer Termin XY')->value('starts_at'));
        $this->post('/events', $data + ['title' => 'Falsch', 'end_date' => '2027-03-01'])->assertSessionHasErrors('end_date');
    }

    public function test_reservation_anfrage_bestaetigen_und_kollision(): void
    {
        $rid = (string) Str::uuid7();
        DB::table('reservations_resources')->insert(['id' => $rid, 'name' => 'Testsaal', 'color' => '#336699', 'created_at' => now(), 'updated_at' => now()]);
        $req = ['date' => '2027-04-10', 'start' => '18:00', 'end' => '20:00', 'resources' => [$rid], 'usage_type' => 'church', 'contact_name' => 'Anna'];
        $this->actingAs($this->user())->post('/reservations', $req)->assertRedirect();
        $r = DB::table('reservations_reservations')->where('resource_id', $rid)->first();
        $this->assertSame('pending', $r->status);
        // Anfrage allein blockiert nichts; Bestätigen nur mit Recht
        $this->put("/reservations/{$r->id}/status", ['status' => 'confirmed'])->assertForbidden();
        $this->actingAs($this->user('staff', ['reservations.manage']))->put("/reservations/{$r->id}/status", ['status' => 'confirmed']);
        $this->assertSame('confirmed', DB::table('reservations_reservations')->where('id', $r->id)->value('status'));
        // Zweite Reservation zur selben Zeit wird abgelehnt
        $this->actingAs($this->user())->post('/reservations', ['start' => '19:00', 'end' => '21:00'] + $req)->assertSessionHasErrors('resources');
        $this->post('/reservations', ['start' => '20:00', 'end' => '21:00'] + $req)->assertSessionHasNoErrors();
        $this->post('/reservations', ['end' => '17:00'] + $req)->assertSessionHasErrors('end');
    }

    public function test_reservation_fuer_gemeinde_gruppe_oder_privat(): void
    {
        $now = ['created_at' => now(), 'updated_at' => now()];
        [$rid, $own, $other, $small, $pid] = array_map(fn () => (string) Str::uuid7(), range(1, 5));
        DB::table('reservations_resources')->insert(['id' => $rid, 'name' => 'Testsaal', 'color' => '#336699'] + $now);
        DB::table('people_groups')->insert([['id' => $own, 'name' => 'Eigenes Team XY', 'is_team' => true] + $now, ['id' => $other, 'name' => 'Fremde Gruppe XY', 'is_team' => false] + $now]);
        DB::table('people_small_groups')->insert(['id' => $small, 'name' => 'Hauskreis XY'] + $now);
        $u = $this->user();
        DB::table('people_persons')->insert(['id' => $pid, 'first_name' => 'Max', 'last_name' => 'Muster', 'user_id' => $u->id] + $now);
        DB::table('people_group_members')->insert(['group_id' => $own, 'person_id' => $pid] + $now);
        DB::table('people_small_group_members')->insert(['small_group_id' => $small, 'person_id' => $pid] + $now);
        $save = fn (array $v) => $this->post('/reservations', $v + ['date' => '2027-04-10', 'start' => '18:00', 'end' => '20:00', 'resources' => [$rid], 'contact_name' => 'Max', 'usage_type' => 'church']);
        $last = fn (string $purpose) => DB::table('reservations_reservations')->where('resource_id', $rid)->where('purpose', $purpose)->first();

        // Ohne Recht nur die eigenen Gruppen, Teams und Kleingruppen
        $this->actingAs($u)->get('/reservations/new')->assertOk()->assertSee('Eigenes Team XY')->assertSee('Hauskreis XY')->assertDontSee('Fremde Gruppe XY');
        $save(['for_group' => "group:{$own}", 'purpose' => 'A'])->assertSessionHasNoErrors();
        $this->assertSame(['church', $own, null], [$last('A')->usage_type, $last('A')->for_group_id, $last('A')->for_small_group_id]);
        $save(['for_group' => "small:{$small}", 'purpose' => 'B'])->assertSessionHasNoErrors();
        $this->assertSame([null, $small], [$last('B')->for_group_id, $last('B')->for_small_group_id]);
        $save(['for_group' => "group:{$other}", 'purpose' => 'C'])->assertSessionHasErrors('for_group');
        // «Gebucht von» kommt vom Konto, nicht aus dem Formular
        DB::table('people_contacts')->insert(['id' => (string) Str::uuid7(), 'person_id' => $pid, 'type' => 'mobile', 'value' => '079 000 00 00'] + $now);
        $save(['contact_name' => 'Jemand anders', 'contact_phone' => '111', 'purpose' => 'F'])->assertSessionHasNoErrors();
        $this->assertSame([$u->name, '079 000 00 00', $u->id], [$last('F')->contact_name, $last('F')->contact_phone, (int) $last('F')->created_by]);
        // Privat: Gruppe wird nicht gespeichert; Angabe ist Pflicht
        $save(['usage_type' => 'private', 'for_group' => "group:{$own}", 'purpose' => 'D'])->assertSessionHasNoErrors();
        $this->assertSame(['private', null], [$last('D')->usage_type, $last('D')->for_group_id]);
        $save(['usage_type' => '', 'purpose' => 'E'])->assertSessionHasErrors('usage_type');

        // Anzeige ab Mitglied, nicht für Besucher; Liste mit den neuen Spalten
        $u->forceFill(['level' => 'member'])->save();
        $this->actingAs($u)->get('/reservations?view=week&d=2027-04-10')->assertSee('Eigenes Team XY')->assertSee('· Privat');
        $this->get('/reservations/list')->assertOk()->assertSee('Hauskreis XY')->assertSee('Gemeinde');
        $visitor = $this->user();
        $visitor->forceFill(['level' => 'visitor'])->save();
        $this->actingAs($visitor)->get('/reservations?view=week&d=2027-04-10')->assertOk()->assertDontSee('Eigenes Team XY')->assertDontSee('· Privat');

        // «Meine» und «Meine Gruppen»: eigene Buchungen bzw. Buchungen anderer für die eigenen Gruppen
        $res = fn (string $purpose, array $v) => DB::table('reservations_reservations')->insert($v + ['id' => (string) Str::uuid7(), 'resource_id' => $rid, 'starts_at' => '2027-04-10 08:00:00', 'ends_at' => '2027-04-10 09:00:00', 'purpose' => $purpose, 'status' => 'confirmed'] + $now);
        $u->forceFill(['email' => 'max.xy@example.test', 'email_verified_at' => now()])->save();
        $res('Von anderen fürs Team', ['for_group_id' => $own, 'created_by' => $visitor->id]);
        $res('Von anderen sonst', ['for_group_id' => $other, 'created_by' => $visitor->id]);
        $res('Aus kOOL von mir', ['contact_email' => 'max.xy@example.test']);
        $this->actingAs($u);
        foreach (['/reservations?view=week&d=2027-04-10&who=%s', '/reservations?view=list&m=2027-04&who=%s', '/reservations/list?f[mine]=%s'] as $url) {
            $this->get(sprintf($url, 'me'))->assertOk()->assertSee('Aus kOOL von mir')->assertDontSee('Von anderen');
            $this->get(sprintf($url, 'groups'))->assertOk()->assertSee('Von anderen fürs Team')->assertDontSee('Von anderen sonst')->assertDontSee('Aus kOOL von mir');
            $this->get(sprintf($url, ''))->assertOk()->assertSee('Von anderen sonst')->assertSee('Aus kOOL von mir');
        }
        $this->get('/reservations?view=plan&d=2027-04-10&who=me')->assertOk()->assertSee('who=me', false);

        // Wer Reservationen verwaltet, wählt aus allen
        $this->actingAs($this->user('staff', ['reservations.manage']))->get('/reservations/new')->assertSee('Fremde Gruppe XY')->assertSee('Hauskreis XY');
    }

    public function test_reservation_fuer_andere_person_buchen(): void
    {
        $now = ['created_at' => now(), 'updated_at' => now()];
        [$rid, $pid, $noAccount] = array_map(fn () => (string) Str::uuid7(), range(1, 3));
        DB::table('reservations_resources')->insert(['id' => $rid, 'name' => 'Testsaal', 'color' => '#336699'] + $now);
        $vera = $this->user();
        $vera->forceFill(['level' => 'member'])->save();
        DB::table('people_persons')->insert(['id' => $pid, 'first_name' => 'Vera', 'last_name' => 'Vertreten', 'user_id' => $vera->id] + $now);
        DB::table('people_persons')->insert(['id' => $noAccount, 'first_name' => 'Otto', 'last_name' => 'Ohnekonto'] + $now);
        DB::table('people_contacts')->insert([
            ['id' => (string) Str::uuid7(), 'person_id' => $pid, 'type' => 'email', 'value' => 'vera@example.test', 'sensitivity' => 'internal'] + $now,
            ['id' => (string) Str::uuid7(), 'person_id' => $pid, 'type' => 'mobile', 'value' => '079 111 11 11', 'sensitivity' => 'sensitive'] + $now,
        ]);
        $save = fn (array $v) => $this->post('/reservations', $v + ['date' => '2027-04-10', 'start' => '18:00', 'end' => '20:00', 'resources' => [$rid], 'usage_type' => 'church']);
        $last = fn (string $purpose) => DB::table('reservations_reservations')->where('resource_id', $rid)->where('purpose', $purpose)->first();

        // Ohne Recht: keine Auswahl, eine mitgeschickte Person zählt nicht
        $plain = $this->user();
        $plain->forceFill(['level' => 'leader'])->save();
        $this->actingAs($plain)->get('/reservations/new')->assertOk()->assertDontSee('booker_person_id', false);
        $this->get('/reservations/people?q=Vera')->assertForbidden();
        $save(['booker_person_id' => $pid, 'purpose' => 'A'])->assertSessionHasNoErrors();
        $this->assertSame([$plain->name, null], [$last('A')->contact_name, $last('A')->booked_by_person_id]);

        // Standard ab Gemeindeleitung, sonst als einzelnes Recht
        foreach (['leadership', 'employee'] as $level) {
            $u = $this->user();
            $u->forceFill(['level' => $level])->save();
            Permissions::flush();
            $this->actingAs($u)->get('/reservations/new')->assertSee('booker_person_id', false);
        }
        $infra = $this->user('staff', ['reservations.behalf']);
        $this->actingAs($infra)->getJson('/reservations/people?q=Vertreten')->assertOk()->assertJsonFragment(['id' => $pid]);
        $save(['booker_name' => 'Vera Vertr', 'purpose' => 'B'])->assertSessionHasErrors('booker_person_id');
        $save(['booker_name' => $infra->name, 'purpose' => 'C'])->assertSessionHasNoErrors();
        $this->assertNull($last('C')->booked_by_person_id);
        $save(['booker_name' => 'Vera Vertreten', 'booker_person_id' => $pid, 'contact_phone' => '', 'purpose' => 'Für Vera'])->assertSessionHasNoErrors();
        $r = $last('Für Vera');
        $this->assertSame(['Vera Vertreten', 'vera@example.test', null, $pid, $infra->id], [$r->contact_name, $r->contact_email, $r->contact_phone, $r->booked_by_person_id, (int) $r->created_by]);

        // Gehört Vera, nicht der Person, die sie eingetippt hat; Rückfragen gehen an Vera
        $week = '/reservations?view=week&d=2027-04-10&who=me';
        $this->get($week)->assertDontSee('Für Vera');
        $this->actingAs($vera)->get($week)->assertSee('Für Vera')->assertDontSee('Eingetragen von');
        $this->assertSame([[$vera->id], $vera->name], \App\Support\PrivateChat::reservationRecipients($r, $infra));
        $this->actingAs($this->user('staff', ['reservations.manage']))->get('/reservations?view=week&d=2027-04-10')->assertSee('Eingetragen von: '.$infra->name);
        $this->actingAs($vera)->delete("/reservations/{$r->id}")->assertRedirect();
        $this->assertNull($last('Für Vera'));

        // Person ohne Konto: Rückfragen gehen ans Sekretariat
        $this->actingAs($infra);
        $save(['booker_name' => 'Otto Ohnekonto', 'booker_person_id' => $noAccount, 'purpose' => 'Für Otto'])->assertSessionHasNoErrors();
        $this->assertSame('Sekretariat', \App\Support\PrivateChat::reservationRecipients($last('Für Otto'), $vera)[1]);
    }

    public function test_dienstplan_einteilen_und_meine_dienste(): void
    {
        $gid = (string) Str::uuid7();
        DB::table('events_groups')->insert(['id' => $gid, 'name' => 'GD', 'has_rota' => true, 'created_at' => now(), 'updated_at' => now()]);
        $eid = $this->event(['group_id' => $gid, 'starts_at' => now()->addDays(3)->setTime(9, 45)]);
        $tid = (string) Str::uuid7();
        DB::table('rota_duties')->insert(['id' => $tid, 'name' => 'Technik', 'created_at' => now(), 'updated_at' => now()]);
        $me = $this->user('staff', ['rota.write']);
        $this->actingAs($this->user())->post('/rota/assign', ['event_id' => $eid, 'duty_id' => $tid, 'name' => 'X'])->assertForbidden();
        $this->actingAs($me)->post('/rota/assign', ['event_id' => $eid, 'duty_id' => $tid, 'name' => $me->name]);
        $this->post('/rota/assign', ['event_id' => $eid, 'duty_id' => $tid, 'name' => $me->name]); // doppelt
        $this->assertSame(1, DB::table('rota_slots')->where('event_id', $eid)->count());
        $m = now()->addDays(3)->format('Y-m');
        $this->get("/rota?view=mine")->assertSee('Technik');
        // Mitglieder: Namen gekürzt; ab «Mitarbeiter» (rota.names) und mit rota.write voll
        auth()->logout();
        $this->flushSession();
        $this->actingAs($this->user('community'))->get("/rota?m={$m}")->assertSee(\App\Modules\Rota\RotaRepo::short($me->name))->assertDontSee(">{$me->name}<", false);
        $this->actingAs($this->user())->get("/rota?m={$m}")->assertSee($me->name);
        $this->actingAs($me)->get("/rota?view=edit&m={$m}")->assertSee($me->name);
    }

    public function test_terminfinder_umfrage_abstimmen_abschliessen(): void
    {
        $u = $this->user();
        $this->actingAs($u)->post('/finder', ['title' => 'Sitzung', 'opt_date' => ['2027-05-01'], 'opt_time' => ['19:00']])->assertSessionHasErrors('title'); // nur 1 Vorschlag
        $this->post('/finder', ['title' => 'Sitzung', 'opt_date' => ['2027-05-01', '2027-05-02'], 'opt_time' => ['19:00', '20:00']])->assertRedirect();
        $poll = DB::table('finder_polls')->where('title', 'Sitzung')->latest('created_at')->first();
        $opts = DB::table('finder_options')->where('poll_id', $poll->id)->orderBy('starts_at')->pluck('id');
        $this->assertCount(2, $opts);
        $this->post("/finder/{$poll->id}/vote", ['answer' => [$opts[0] => 'yes', $opts[1] => 'maybe']])->assertRedirect();
        $this->get("/finder?poll={$poll->id}")->assertOk()->assertSee('Sitzung');
        // Fremde dürfen nicht abschliessen
        $this->actingAs($this->user())->post("/finder/{$poll->id}/close", [])->assertForbidden();
        $this->actingAs($u)->post("/finder/{$poll->id}/close", ['option_id' => $opts[0], 'create_event' => 1]);
        $this->assertSame('closed', DB::table('finder_polls')->where('id', $poll->id)->value('status'));
        $this->assertSame('2027-05-01 19:00:00', DB::table('events_events')->where('title', 'Sitzung')->value('starts_at'));
        $this->post('/finder/absences', ['starts_on' => '2027-06-01', 'ends_on' => '2027-05-01'])->assertSessionHasErrors('ends_on');
        $this->post('/finder/absences', ['starts_on' => '2027-06-01', 'ends_on' => '2027-06-10', 'reason' => 'Ferien'])->assertRedirect();
    }

    public function test_verwaltung_termingruppen_und_raeume(): void
    {
        $this->actingAs($this->user())->get('/admin/event-groups')->assertForbidden();   // Mitarbeiter: Systemadministration erst ab «Angestellte»
        $emp = $this->user();
        $emp->forceFill(['level' => 'employee'])->save();
        $this->actingAs($emp)->get('/admin/event-groups')->assertOk()->assertSee('Nur ansehen');   // Angestellte sehen, ändern nur mit Recht
        $this->post('/admin/event-groups', ['name' => 'Nein', 'color' => '#ff0000'])->assertForbidden();
        $this->actingAs($this->user('staff', ['events.groups', 'reservations.resources']));
        $this->post('/admin/event-groups', ['name' => 'Jugend', 'color' => '#ff0000', 'is_public' => 1])->assertRedirect();
        $this->assertTrue(DB::table('events_groups')->where('name', 'Jugend')->exists());
        $this->post('/admin/event-groups', ['name' => 'X', 'color' => 'rot'])->assertSessionHasErrors('color');
        // Grundfarbe bleibt gespeichert, angezeigt werden die berechneten Töne
        $this->post('/admin/event-groups', ['name' => 'Blass', 'color' => '#eee0e0'])->assertRedirect();
        $this->assertSame('#eee0e0', DB::table('events_groups')->where('name', 'Blass')->value('color'));
        $tones = \App\Support\ColorTone::for('#eee0e0');
        $this->get('/admin/event-groups')->assertOk()->assertSee('value="#eee0e0"', false)->assertSee($tones['light'])->assertSee($tones['dark']);
        $this->getJson('/admin/event-groups/tones?color=%23eee0e0')->assertOk()->assertExactJson($tones);
        $this->getJson('/admin/event-groups/tones?color=rot')->assertUnprocessable();
        $this->get('/events')->assertOk()->assertSee(\App\Support\ColorTone::css('#eee0e0'), false)->assertDontSee('--c: #eee0e0', false);
        DB::table('people_persons')->insert(['id' => $pid = (string) Str::uuid7(), 'first_name' => 'Saal', 'last_name' => 'Wart', 'created_at' => now(), 'updated_at' => now()]);
        $this->post('/admin/resources', ['name' => 'Saal Test', 'color' => '#00aa00', 'owner_type' => 'person', 'person_id' => $pid, 'bookable' => 1])->assertSessionHasNoErrors();
        $id = DB::table('reservations_resources')->where('name', 'Saal Test')->value('id');
        DB::table('reservations_reservations')->insert(['id' => (string) Str::uuid7(), 'resource_id' => $id, 'starts_at' => '2027-01-01 10:00:00', 'ends_at' => '2027-01-01 11:00:00', 'created_at' => now(), 'updated_at' => now()]);
        $this->delete("/admin/units/{$id}"); // hat Reservationen → nur deaktiviert
        $this->assertSame(0, (int) DB::table('reservations_resources')->where('id', $id)->value('is_active'));
    }

    public function test_publizieren_vorgabe_pro_termingruppe(): void
    {
        $gid = (string) Str::uuid7();
        DB::table('events_groups')->insert(['id' => $gid, 'name' => 'Webgruppe', 'publish_default' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->user('staff', ['events.write']));
        // Das Formular trägt die Vorgabe der Gruppe (der Haken folgt ihr beim Wechsel der Gruppe)
        $this->get('/events/new')->assertSee('data-publish="1"', false);
        // Am Termin übersteuerbar: Gruppe sagt ja, Termin ohne Haken bleibt unpubliziert – und umgekehrt
        $this->post('/events', ['title' => 'Ohne Haken QZ', 'date' => '2027-03-05', 'group_id' => $gid])->assertRedirect();
        $this->assertSame(0, (int) DB::table('events_events')->where('title', 'Ohne Haken QZ')->value('is_published'));
        $this->post('/events', ['title' => 'Mit Haken QZ', 'date' => '2027-03-05', 'group_id' => $gid, 'is_published' => 1]);
        $this->assertSame(1, (int) DB::table('events_events')->where('title', 'Mit Haken QZ')->value('is_published'));
        // Vorgabe in der Gruppe ausschalten
        $this->actingAs($this->user('staff', ['events.groups']))->post('/admin/event-groups', ['id' => $gid, 'name' => 'Webgruppe', 'color' => '#112233']);
        $this->assertSame(0, (int) DB::table('events_groups')->where('id', $gid)->value('publish_default'));
    }

    public function test_infoseiten_registrierung_und_benutzer_anlegen(): void
    {
        $this->actingAs($this->user())->get('/admin/news')->assertForbidden();
        $admin = $this->user('admin');
        $this->actingAs($admin)->post('/admin/news', ['title' => 'Test-News QZ', 'body_html' => '<p onclick="x()">Hallo</p><script>alert(1)</script><a href="javascript:evil()">l</a>', 'is_visible' => 1])->assertRedirect();
        $body = DB::table('portal_news')->where('title', 'Test-News QZ')->value('body_html');
        $this->assertStringNotContainsString('script', $body);
        $this->assertStringNotContainsString('onclick', $body);
        $this->assertStringNotContainsString('javascript:', $body);
        $this->get('/')->assertSee('Test-News QZ');

        // Registrierung: erst ausgeschaltet, dann eingeschaltet
        \App\Support\Settings::set('auth', 'registration_open', false);
        \Illuminate\Support\Facades\Auth::logout();   // das Formular ist nur für Besucher ohne Konto
        $this->post('/register', ['first_name' => 'R', 'last_name' => 'Eg', 'email' => 'reg@example.ch'])->assertNotFound();
        $this->actingAs($admin)->put('/admin/auth', ['password_min' => 10, 'sso_provider' => 'none', 'registration_open' => 1, 'oidc_client_secret' => 'geheim-123'])->assertRedirect();
        \App\Support\Settings::flush();
        \Illuminate\Support\Facades\Auth::logout();
        $this->post('/register', ['first_name' => 'Reg', 'last_name' => 'Istrant', 'email' => 'reg@example.ch', 'username' => 'regi'])->assertRedirect('/register');
        $this->actingAs($admin);
        $reg = DB::table('core_registrations')->where('email', 'reg@example.ch')->first();
        $this->post("/admin/registrations/{$reg->id}/approve", ['tier' => 'community'])->assertSessionHas('status');
        $u = User::where('username', 'regi')->firstOrFail();
        $this->assertSame('community', $u->tier);
        $this->assertNotNull($u->password);
        // Secret nie im Klartext, im Protokoll nur ***
        $this->assertStringNotContainsString('geheim-123', (string) DB::table('core_settings')->where('key', 'oidc_client_secret')->value('value'));
        $this->assertStringNotContainsString('geheim-123', (string) DB::table('core_audit_log')->pluck('diff')->implode(''));

        // Benutzer werden nicht von Hand angelegt: Konten entstehen bei der ersten Anmeldung (SSO)
        $this->post('/admin/users', ['username' => 'neuer.mensch', 'name' => 'Neuer Mensch', 'password' => 'langes-passwort-1', 'tier' => 'staff'])->assertStatus(405);
    }
}
