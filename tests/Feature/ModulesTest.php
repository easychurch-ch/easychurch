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
        $req = ['date' => '2027-04-10', 'start' => '18:00', 'end' => '20:00', 'resources' => [$rid], 'contact_name' => 'Anna'];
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
        $this->post('/admin/resources', ['name' => 'Saal Test', 'color' => '#00aa00', 'owner_type' => 'person', 'person_id' => $pid])->assertSessionHasNoErrors();
        $id = DB::table('reservations_resources')->where('name', 'Saal Test')->value('id');
        DB::table('reservations_reservations')->insert(['id' => (string) Str::uuid7(), 'resource_id' => $id, 'starts_at' => '2027-01-01 10:00:00', 'ends_at' => '2027-01-01 11:00:00', 'created_at' => now(), 'updated_at' => now()]);
        $this->delete("/admin/resources/{$id}"); // hat Reservationen → nur deaktiviert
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
