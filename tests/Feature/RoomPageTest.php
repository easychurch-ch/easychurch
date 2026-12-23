<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Reservations\RoomIcon;
use App\Modules\Reservations\Rooms;
use App\Modules\Reservations\Units;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Raumseite: Verantwortliche, Raumordnung und Pläne, E-Mails bei Buchungen. */
class RoomPageTest extends TestCase
{
    use DatabaseTransactions;

    private string $room;

    protected function setUp(): void
    {
        parent::setUp();
        Permissions::flush();
        $this->room = $this->resource('E12 Raumtest');
    }

    /** Buchungseinheit mit einem Raum; beide haben dieselbe ID. */
    private function resource(string $name): string
    {
        $id = (string) Str::uuid7();
        DB::table('reservations_resources')->insert(['id' => $id, 'name' => $name, 'color' => '#336699', 'created_at' => now(), 'updated_at' => now()]);
        Units::ensureRooms();

        return $id;
    }

    /** @return array{0: User, 1: string} Konto und verknüpfte Person */
    private function person(string $name, array $perms = [], array $more = []): array
    {
        $u = User::create($more + ['username' => 'r-'.Str::random(7), 'name' => $name, 'email' => Str::lower(Str::random(8)).'@example.test', 'tier' => 'staff']);
        if ($perms) {
            $role = (string) Str::uuid7();
            DB::table('core_roles')->insert(['id' => $role, 'name' => 'R '.Str::random(6), 'created_at' => now(), 'updated_at' => now()]);
            foreach ($perms as $p) {
                DB::table('core_role_permissions')->insert(['role_id' => $role, 'permission_key' => $p]);
            }
            DB::table('core_user_roles')->insert(['user_id' => $u->id, 'role_id' => $role]);
        }
        $pid = (string) Str::uuid7();
        DB::table('people_persons')->insert(['id' => $pid, 'first_name' => $name, 'last_name' => 'Raumtest', 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        Permissions::flush();

        return [$u, $pid];
    }

    private function booking(string $resource, string $status = 'pending', ?int $by = null): string
    {
        $id = (string) Str::uuid7();
        DB::table('reservations_reservations')->insert(['id' => $id, 'resource_id' => $resource, 'starts_at' => '2031-05-10 18:00:00', 'ends_at' => '2031-05-10 20:00:00', 'status' => $status,
            'purpose' => 'Jugendabend', 'contact_name' => 'Anna Bucherin', 'created_by' => $by, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    /** @return list<\Symfony\Component\Mime\Email> */
    private function mails(): array
    {
        return Mail::mailer('array')->getSymfonyTransport()->messages()->map(fn ($m) => $m->getOriginalMessage())->all();
    }

    public function test_seiten_ab_mitglied(): void
    {
        [$u] = $this->person('Mia', more: ['tier' => 'community', 'level' => 'member']);
        $this->actingAs($u)->get('/rooms')->assertOk()->assertSee('E12 Raumtest');
        $this->get("/rooms/{$this->room}")->assertOk()->assertSee('Erdgeschoss')->assertSee('Noch keine Raumordnung')->assertDontSee('hinzufügen');
        $this->get('/rooms/'.Str::uuid7())->assertNotFound();
        $this->actingAs(User::create(['username' => 'v-'.Str::random(7), 'name' => 'Besucher', 'tier' => 'community', 'level' => 'visitor']));
        $this->get('/rooms')->assertForbidden();
        $this->get("/rooms/{$this->room}")->assertForbidden();
    }

    private function own(string $room, array $owner): void
    {
        Rooms::setOwner($room, $owner);
    }

    private function team(string ...$persons): string
    {
        $gid = (string) Str::uuid7();
        DB::table('people_groups')->insert(['id' => $gid, 'name' => 'Technikteam '.Str::random(4), 'is_team' => true, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($persons as $p) {
            DB::table('people_group_members')->insert(['group_id' => $gid, 'person_id' => $p, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $gid;
    }

    public function test_verantwortliche_nur_mit_recht_person_stellvertretung_oder_gruppe(): void
    {
        [$admin, $adam] = $this->person('Adam', ['reservations.resources']);
        [$boss, $vera] = $this->person('Vera');
        $url = "/rooms/{$this->room}/owner";
        $this->actingAs($boss)->put($url, ['owner_type' => 'person', 'person_id' => $vera])->assertForbidden();
        $this->getJson('/rooms/people?q=Vera')->assertForbidden();
        $this->actingAs($admin)->getJson('/rooms/people?q=Vera Raumtest')->assertOk()->assertJsonFragment(['id' => $vera]);

        $this->put($url, ['owner_type' => 'person', 'person_id' => ''])->assertSessionHasErrors('person_id');
        $this->put($url, ['owner_type' => 'person', 'person_id' => $vera, 'deputy_id' => $vera])->assertSessionHasErrors('deputy_id');
        $this->put($url, ['owner_type' => 'person', 'person_id' => $vera, 'deputy_name' => 'Ada', 'deputy_id' => ''])->assertSessionHasErrors('deputy_id');
        $this->put($url, ['owner_type' => 'group', 'group_owner' => ''])->assertSessionHasErrors('group_owner');
        $this->assertNull(Rooms::owner($this->room));

        $this->put($url, ['owner_type' => 'person', 'person_id' => $vera, 'deputy_name' => 'Adam Raumtest', 'deputy_id' => $adam])->assertSessionHasNoErrors();
        $this->assertSame([$vera, $adam], Rooms::managers($this->room)->pluck('person_id')->all());
        $this->get("/rooms/{$this->room}")->assertOk()->assertSee('Stellvertretung');

        $this->put($url, ['owner_type' => 'group', 'person_id' => $vera, 'group_owner' => $this->team($vera, $adam)])->assertSessionHasNoErrors();
        $o = Rooms::owner($this->room);
        $this->assertNull($o->person_id);
        $this->assertStringStartsWith('Technikteam', $o->group);
        $this->assertCount(2, Rooms::managers($this->room));
        $this->assertTrue(Rooms::canEdit($boss, $this->room));
    }

    public function test_verwaltung_kacheln_liste_erfassen(): void
    {
        [$admin, $adam] = $this->person('Adam', ['reservations.resources']);
        DB::table('reservations_resources')->insert(['id' => $m = (string) Str::uuid7(), 'name' => 'Raumtest-Beamer', 'kind' => 'material', 'color' => '#336699', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($admin);
        $this->get('/admin/resources')->assertOk()->assertSee('E12 Raumtest')->assertDontSee('Raumtest-Beamer')->assertSee('Verantwortlich fehlt')->assertSee('Neuer Raum');
        $this->get('/admin/material')->assertOk()->assertSee('Raumtest-Beamer')->assertDontSee('E12 Raumtest')->assertSee('Neues Material');
        $this->get('/admin/resources/list?q=Raumtest')->assertOk()->assertSee('E12 Raumtest')->assertSee('Erdgeschoss');
        $this->get('/admin/material/list?q=Raumtest')->assertOk()->assertSee('Raumtest-Beamer');
        $this->get('/admin/resources/list/export?format=csv')->assertOk();

        $missing = Rooms::withoutOwner('room');
        $new = ['name' => 'O77 Raumtest', 'color' => '#00aa00', 'capacity' => 12];
        $this->get('/admin/resources/new')->assertOk();
        $this->post('/admin/resources', $new)->assertSessionHasErrors('person_id');   // ohne Verantwortliche geht es nicht
        $this->assertFalse(DB::table('reservations_rooms')->where('name', 'O77 Raumtest')->exists());
        $this->post('/admin/resources', $new + ['owner_type' => 'person', 'person_id' => $adam])->assertSessionHasNoErrors();
        $r = DB::table('reservations_rooms')->where('name', 'O77 Raumtest')->first();
        $this->assertSame(12, (int) $r->capacity);
        $this->assertFalse(DB::table('reservations_resource_rooms')->where('room_id', $r->id)->exists());   // nicht buchbar, trotzdem mit Verantwortlichen
        $this->assertSame($missing, Rooms::withoutOwner('room'));
        $this->post('/admin/material', ['name' => 'Raumtest-Bus', 'color' => '#00aa00', 'owner_type' => 'person', 'person_id' => $adam])->assertSessionHasNoErrors();
        $this->assertSame('material', DB::table('reservations_resources')->where('name', 'Raumtest-Bus')->value('kind'));

        $this->put("/admin/resources/{$r->id}", ['name' => 'O78 Raumtest'])->assertSessionHasNoErrors();
        $this->assertSame('O78 Raumtest', DB::table('reservations_rooms')->where('id', $r->id)->value('name'));
        $this->put("/admin/material/{$m}", ['name' => 'Raumtest-Beamer', 'color' => '#00aa00'])->assertSessionHasNoErrors();
        $this->assertSame(0, (int) DB::table('reservations_resources')->where('id', $m)->value('is_active'));
        $this->delete("/admin/resources/{$r->id}");
        $this->assertFalse(DB::table('reservations_resource_owners')->where('resource_id', $r->id)->exists());

        [$other] = $this->person('Otto');
        $this->actingAs($other)->post('/admin/resources', $new + ['owner_type' => 'person', 'person_id' => $adam])->assertForbidden();
        $this->put("/admin/material/{$m}", ['name' => 'x', 'color' => '#00aa00', 'kind' => 'room'])->assertForbidden();
        $this->delete("/admin/material/{$m}")->assertForbidden();
        $this->delete("/admin/resources/{$this->room}")->assertForbidden();
    }

    public function test_dateien_durch_verantwortliche(): void
    {
        [$boss, $pid] = $this->person('Vera');
        [$other] = $this->person('Otto');
        $this->own($this->room, ['person_id' => $pid]);
        $pdf = fn () => UploadedFile::fake()->createWithContent('Raumordnung Saal.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF");

        $this->actingAs($other)->post("/rooms/{$this->room}/files", ['kind' => 'rules', 'files' => [$pdf()]])->assertForbidden();
        $this->put("/rooms/{$this->room}", ['description' => 'x'])->assertForbidden();

        $this->actingAs($boss)->post("/rooms/{$this->room}/files", ['kind' => 'rules', 'files' => [$pdf(), UploadedFile::fake()->image('Stühle.png', 2400, 1200)]])->assertSessionHasNoErrors();
        $this->post("/rooms/{$this->room}/files", ['kind' => 'plan', 'files' => [UploadedFile::fake()->createWithContent('boese.pdf', '<html><script>alert(1)</script></html>')]]);
        $this->assertArrayNotHasKey('plan', Rooms::files($this->room)->all());   // kein PDF, trotz Namen
        $this->put("/rooms/{$this->room}", ['description' => 'Mit Bühne'])->assertSessionHasNoErrors();

        $files = Rooms::files($this->room)['rules'];
        $this->assertEqualsCanonicalizing(['Raumordnung Saal', 'Stühle'], $files->pluck('title')->all());
        $this->assertContains($this->room, Rooms::withRules());
        $this->actingAs($other)->get("/rooms/{$this->room}")->assertSee('Raumordnung Saal')->assertSee('Mit Bühne');
        $photo = $files->firstWhere('mime', 'image/jpeg');
        $size = getimagesizefromstring($this->get("/rooms/{$this->room}/files/{$photo->id}")->assertOk()->assertHeader('Content-Type', 'image/jpeg')->getContent());
        $this->assertSame([1800, 900], [$size[0], $size[1]]);
        $this->get('/rooms/'.$this->resource('Anderer')."/files/{$photo->id}")->assertNotFound();
        $this->delete("/rooms/{$this->room}/files/{$photo->id}")->assertForbidden();
        $this->actingAs($boss)->delete("/rooms/{$this->room}/files/{$photo->id}");
        $this->assertCount(1, Rooms::files($this->room)['rules']);
    }

    public function test_email_bei_gueltiger_buchung_und_absage(): void
    {
        [$office] = $this->person('Sekretariat', ['reservations.manage']);
        [$boss, $pid] = $this->person('Vera');
        [, $quiet] = $this->person('Leise');
        $this->own($this->room, ['group_id' => $this->team($pid, $quiet)]);
        Rooms::setNotify($this->room, $quiet, false);
        $id = $this->booking($this->room);

        $this->actingAs($office)->put("/reservations/{$id}/status", ['status' => 'confirmed']);
        $this->assertCount(1, $this->mails());
        $mail = $this->mails()[0];
        $this->assertSame($boss->email, $mail->getTo()[0]->getAddress());
        foreach (['E12 Raumtest', 'Jugendabend', 'Anna Bucherin', '18:00 bis 20:00'] as $text) {
            $this->assertStringContainsString($text, $mail->getTextBody());
        }
        $this->put("/reservations/{$id}/status", ['status' => 'confirmed']);   // nochmals bestätigen meldet nichts
        $this->assertCount(1, $this->mails());
        $this->delete("/reservations/{$id}");
        $this->assertCount(2, $this->mails());
        $this->assertStringContainsString('fällt weg', $this->mails()[1]->getTextBody());

        // Anfragen, eigene Buchungen und ausgeschaltete Meldungen: keine E-Mail
        $this->put('/reservations/'.$this->booking($this->room).'/status', ['status' => 'rejected']);
        $this->put('/reservations/'.$this->booking($this->room, by: $boss->id).'/status', ['status' => 'confirmed']);
        $this->assertCount(2, $this->mails());
    }

    public function test_fuer_andere_gebucht_zaehlt_die_buchende_person(): void
    {
        [$office] = $this->person('Sekretariat', ['reservations.manage', 'reservations.behalf']);
        [$boss, $pid] = $this->person('Vera');
        [$typist] = $this->person('Tippt');
        $this->own($this->room, ['person_id' => $pid]);

        // Vera hat gebucht (eingetragen von jemand anderem): keine E-Mail zur eigenen Buchung
        $own = $this->booking($this->room, by: $typist->id);
        DB::table('reservations_reservations')->where('id', $own)->update(['booked_by_person_id' => $pid]);
        $this->actingAs($office)->put("/reservations/{$own}/status", ['status' => 'confirmed']);
        $this->assertCount(0, $this->mails());
        DB::table('reservations_reservations')->where('id', $own)->delete();   // Zeit wieder frei

        // Vera hat für jemand anderen eingetragen: Bestätigt das Sekretariat, bekommt sie die E-Mail
        [, $guest] = $this->person('Gast');
        $other = $this->booking($this->room, by: $boss->id);
        DB::table('reservations_reservations')->where('id', $other)->update(['booked_by_person_id' => $guest]);
        $this->put("/reservations/{$other}/status", ['status' => 'confirmed']);
        $this->assertCount(1, $this->mails());

        // Der ganze Weg über das Formular
        $this->post('/reservations', ['date' => '2031-06-10', 'start' => '18:00', 'end' => '20:00', 'resources' => [$this->room], 'usage_type' => 'church', 'booker_name' => 'Gast', 'booker_person_id' => $guest])->assertSessionHasNoErrors();
        $this->assertCount(2, $this->mails());
        $this->assertStringContainsString('Gebucht von: Gast Raumtest', $this->mails()[1]->getTextBody());
    }

    public function test_mehrere_raeume_eine_email(): void
    {
        [, $pid] = $this->person('Vera');
        $b = $this->resource('E13 Raumtest');
        foreach ([$this->room, $b] as $r) {
            $this->own($r, ['person_id' => $pid]);
        }
        Rooms::notify([$this->booking($this->room, 'confirmed'), $this->booking($b, 'confirmed')]);
        $this->assertCount(1, $this->mails());
        $this->assertStringContainsString('E12 Raumtest, E13 Raumtest', $this->mails()[0]->getTextBody());
    }

    public function test_meldung_schaltet_nur_die_eigene_person(): void
    {
        [$boss, $pid] = $this->person('Vera');
        [$other] = $this->person('Otto');
        $this->own($this->room, ['person_id' => $pid]);
        $this->actingAs($other)->put("/rooms/{$this->room}/notify", [])->assertForbidden();
        $this->actingAs($boss)->get("/rooms/{$this->room}")->assertSee('Mir eine E-Mail schicken');
        $this->put("/rooms/{$this->room}/notify", []);
        $this->assertFalse((bool) Rooms::managers($this->room)[0]->notify);
        $this->put("/rooms/{$this->room}/notify", ['notify' => 1]);
        $this->assertTrue((bool) Rooms::managers($this->room)[0]->notify);
    }

    private const SVG = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100" onload="alert(1)"><script>alert(2)</script><defs><path d="M9 9"/></defs>'
        .'<polygon points="1,2 3,4 5,6" fill="url(#x)" onclick="alert(3)" fill-opacity=".28"/><path d="M0 0L9 9" fill="none" stroke="#f00" stroke-width="5" style="background:url(//boese)"/><image href="//boese"/></svg>';

    public function test_raumsymbol_nur_formen_auf_kachel_und_raumseite(): void
    {
        [$admin] = $this->person('Adam', ['reservations.resources']);
        [$other] = $this->person('Otto');
        $svg = fn (string $text = self::SVG) => UploadedFile::fake()->createWithContent('E12.svg', $text);
        $this->actingAs($other)->post("/rooms/{$this->room}/icon", ['icon' => $svg()])->assertForbidden();
        $this->actingAs($admin)->get("/rooms/{$this->room}")->assertOk()->assertDontSee('room-badge')->assertSee('Symbol hochladen');
        foreach (['<html></html>', '<svg viewBox="0 0 9 9"><text>x</text></svg>', '<!DOCTYPE svg [<!ENTITY a "b">]>'.self::SVG, '<svg viewBox="0 0 0 0"><path d="M0 0"/></svg>', 'kein xml'] as $bad) {
            $this->post("/rooms/{$this->room}/icon", ['icon' => $svg($bad)])->assertSessionHasErrors('icon');
        }
        $this->post("/rooms/{$this->room}/icon", ['icon' => $svg()])->assertSessionHasNoErrors();
        $this->post("/rooms/{$this->room}/icon", ['icon' => $svg()])->assertSessionHasNoErrors();   // ersetzt das bisherige

        $this->assertCount(1, Rooms::files($this->room)['icon']);
        $icon = RoomIcon::for([$this->room])[$this->room];
        $this->assertSame('<svg class="room-icon" viewBox="0 0 100 100" fill="currentColor" aria-hidden="true"><polygon points="1,2 3,4 5,6" fill-opacity=".28"/><path d="M0 0L9 9" stroke-width="5" fill="none" stroke="currentColor"/></svg>', $icon);
        $this->get("/rooms/{$this->room}")->assertOk()->assertSee('room-badge')->assertSee($icon, false);
        $this->get('/admin/resources')->assertOk()->assertSee($icon, false);
        $id = Rooms::files($this->room)['icon'][0]->id;
        $this->get("/rooms/{$this->room}/files/{$id}")->assertNotFound();   // nie als eigene Datei ausliefern
        $this->delete("/rooms/{$this->room}/files/{$id}");
        $this->assertSame([], RoomIcon::for([$this->room]));
    }

    public function test_plaene_und_symbole_fuer_mehrere_raeume(): void
    {
        $this->assertSame(['u4a', 'u4a', 'o1', 'e12', null, null], array_map([RoomIcon::class, 'number'], ['U04a Küche', 'U4a.svg', 'O01', 'E12 Saal.png', 'Saal 3', 'Plan']));
        [$admin] = $this->person('Adam', ['reservations.resources']);
        [$other] = $this->person('Otto');
        $a = $this->resource('U971a Raumtest');
        $b = $this->resource('U0972 Raumtest');
        $files = fn () => ['files' => [UploadedFile::fake()->createWithContent('U971a.svg', self::SVG), UploadedFile::fake()->image('U0971a Plan.png', 60, 40), UploadedFile::fake()->image('U972 Plan.jpg', 60, 40)]];
        $this->actingAs($other)->post('/admin/resources/plans', $files())->assertForbidden();
        $this->actingAs($admin)->post('/admin/resources/plans', $files())->assertSessionHasNoErrors()->assertSessionHas('status', '3 Dateien zugeordnet.');
        $this->post('/admin/resources/plans', $files())->assertSessionHasNoErrors();   // nochmals: ersetzt statt verdoppelt
        $this->assertSame(['U0971a Plan'], Rooms::files($a)['plan']->pluck('title')->all());
        $this->assertCount(1, Rooms::files($a)['icon']);
        $this->assertCount(1, Rooms::files($b)['plan']);

        DB::table('reservations_rooms')->insert(['id' => (string) Str::uuid7(), 'name' => 'U972 Doppelt', 'created_at' => now(), 'updated_at' => now()]);
        $this->post('/admin/resources/plans', ['files' => [UploadedFile::fake()->image('U972.png', 9, 9), UploadedFile::fake()->image('Plan.png', 9, 9), UploadedFile::fake()->createWithContent('U971a.svg', 'x')]])->assertSessionHasErrors('files')->assertSessionMissing('status');
        $this->assertCount(1, Rooms::files($b)['plan']);
    }
}
