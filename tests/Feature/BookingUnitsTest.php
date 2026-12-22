<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Reservations\Rooms;
use App\Modules\Reservations\Units;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Räume und Buchungseinheiten: Aufteilen bestehender Einträge, gemeinsame Räume, Verantwortliche je Raum. */
class BookingUnitsTest extends TestCase
{
    use DatabaseTransactions;

    private function unit(string $name, array $more = []): string
    {
        $id = (string) Str::uuid7();
        DB::table('reservations_resources')->insert($more + ['id' => $id, 'name' => $name, 'color' => '#336699', 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function room(string $name): string
    {
        DB::table('reservations_rooms')->insert(['id' => $id = (string) Str::uuid7(), 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    /** @return array<string, string> Name → ID */
    private function rooms(string $unit): array
    {
        return (Units::roomsOf([$unit])[$unit] ?? collect())->pluck('id', 'name')->all();
    }

    private function user(array $perms = []): User
    {
        $u = User::create(['username' => 'b-'.Str::random(8), 'name' => 'Einheit Muster', 'email' => Str::lower(Str::random(8)).'@example.test', 'tier' => 'staff']);
        $role = (string) Str::uuid7();
        DB::table('core_roles')->insert(['id' => $role, 'name' => 'R '.Str::random(6), 'created_at' => now(), 'updated_at' => now()]);
        foreach ($perms as $p) {
            DB::table('core_role_permissions')->insert(['role_id' => $role, 'permission_key' => $p]);
        }
        DB::table('core_user_roles')->insert(['user_id' => $u->id, 'role_id' => $role]);
        Permissions::flush();

        return $u;
    }

    private function person(User $u): string
    {
        DB::table('people_persons')->insert(['id' => $id = (string) Str::uuid7(), 'first_name' => 'Per', 'last_name' => Str::random(5), 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function mails(): array
    {
        return Mail::mailer('array')->getSymfonyTransport()->messages()->map(fn ($m) => $m->getOriginalMessage())->all();
    }

    public function test_raeume_aus_dem_namen(): void
    {
        foreach ([
            'E02 Technik Raum' => ['E02 Technik Raum'], 'Garten' => ['Garten'], 'O06 Sitzungsraum und Büro' => ['O06 Sitzungsraum und Büro'],
            'E1a Grosser Saal und E1b Foyer' => ['E1a Grosser Saal', 'E1b Foyer'],
            'O01+4 Cafeteria/Küche' => ['O01?', 'O04?'], 'O02+3 Kleinkindergottesdienst' => ['O02?', 'O03?'], 'U01 + U02 Lager' => ['U01?', 'U02?'], 'E1a+b Saal' => ['E1a?', 'E1b?'],
        ] as $name => $rooms) {
            $this->assertSame($rooms, array_map(fn ($p) => $p['name'].($p['sure'] ? '' : '?'), Units::splitName($name)), $name);
        }
    }

    public function test_bestehende_eintraege_werden_aufgeteilt(): void
    {
        [$pair, $kitchen, $saal] = [$this->unit('O81+4 Cafeteria/Küche', ['description' => 'Schlüssel im Büro']), $this->unit('O84 Küche', ['capacity' => 8]), $this->unit('E8a Saal und E8b Foyer', ['capacity' => 300])];
        $anna = $this->person($this->user());
        DB::table('reservations_rooms')->whereIn('name', ['O04'])->delete();
        Rooms::setOwner($pair, ['person_id' => $anna]);   // Stand 0.16.0: Angaben hängen an der Einheit
        Units::ensureRooms();

        $this->assertSame(['O04', 'O81'], array_keys($this->rooms($pair)));
        $this->assertSame($pair, $this->rooms($pair)['O81']);   // alte Links bleiben gültig
        $this->assertSame('O81+4 Cafeteria/Küche', DB::table('reservations_rooms')->where('id', $pair)->value('name_from'));
        foreach ($this->rooms($pair) as $id) {
            $this->assertSame($anna, Rooms::owner($id)?->person_id);
            $this->assertSame('Schlüssel im Büro', DB::table('reservations_rooms')->where('id', $id)->value('description'));
        }
        $this->assertSame([8, null], [(int) DB::table('reservations_rooms')->where('id', $kitchen)->value('capacity'), DB::table('reservations_rooms')->where('id', $this->rooms($saal)['E8a Saal'])->value('capacity')]);
        $this->assertSame('Erdgeschoss', DB::table('reservations_resources')->where('id', $saal)->value('floor'));

        $before = DB::table('reservations_rooms')->count();
        Units::ensureRooms();
        $this->assertSame($before, DB::table('reservations_rooms')->count());

        // Gleiche Raumnummer: derselbe Raum
        $again = $this->unit('O084 und O085 Fest');
        Units::ensureRooms();
        $this->assertContains($kitchen, $this->rooms($again));
    }

    public function test_gemeinsamer_raum_sperrt_beide_einheiten(): void
    {
        [$a, $b, $c] = [$this->room('E91 Saal'), $this->room('E92 Foyer'), $this->room('E93 Küche')];
        [$both, $foyer, $kitchen] = [$this->unit('E91+92 Test'), $this->unit('E92 Test'), $this->unit('E93 Test')];
        foreach ([[$both, [$a, $b]], [$foyer, [$b]], [$kitchen, [$c]]] as [$u, $rooms]) {
            Units::setRooms($u, $rooms);
        }
        $this->actingAs($this->user(['reservations.manage']));
        $post = fn (array $units, string $start = '18:00') => $this->post('/reservations', ['date' => '2031-05-10', 'start' => $start, 'end' => '20:00', 'resources' => $units, 'usage_type' => 'church']);
        $post([$both, $foyer])->assertSessionHasErrors('resources');
        $post([$both])->assertSessionHasNoErrors();
        $post([$foyer], '19:00')->assertSessionHasErrors(['resources' => '«E92 Test» ist zu dieser Zeit nicht frei: «E91+92 Test» ist reserviert und braucht denselben Raum.']);
        $post([$kitchen])->assertSessionHasNoErrors();

        $busy = $this->getJson('/reservations/busy?date=2031-05-10&start=19:00&end=21:00')->assertOk();
        $this->assertSame(['confirmed' => true, 'times' => ['18:00–20:00']], $busy->json("busy.{$foyer}"));
        $this->assertTrue($busy->json("busy.{$both}.confirmed"));

        // Anfrage auf das Foyer lässt sich nicht bestätigen
        $id = (string) Str::uuid7();
        DB::table('reservations_reservations')->insert(['id' => $id, 'resource_id' => $foyer, 'status' => 'pending', 'starts_at' => '2031-05-10 19:00:00', 'ends_at' => '2031-05-10 21:00:00', 'created_at' => now(), 'updated_at' => now()]);
        $this->put("/reservations/{$id}/status", ['status' => 'confirmed'])->assertSessionHas('error');
        $this->assertSame('pending', DB::table('reservations_reservations')->where('id', $id)->value('status'));
    }

    public function test_email_an_die_verantwortlichen_aller_raeume(): void
    {
        [$a, $b] = [$this->room('E91 Saal'), $this->room('E92 Foyer')];
        Units::setRooms($unit = $this->unit('E91+92 Test'), [$a, $b]);
        [$vera, $otto] = [$this->user(), $this->user()];
        Rooms::setOwner($a, ['person_id' => $v = $this->person($vera)]);
        Rooms::setOwner($b, ['person_id' => $this->person($otto), 'deputy_id' => $v]);
        $this->actingAs($this->user(['reservations.manage']))->post('/reservations', ['date' => '2031-05-10', 'start' => '18:00', 'end' => '20:00', 'resources' => [$unit], 'usage_type' => 'church'])->assertSessionHasNoErrors();
        $this->assertCount(2, $this->mails());   // Vera ist für beide Räume zuständig und bekommt trotzdem nur eine
        $text = collect($this->mails())->keyBy(fn ($m) => $m->getTo()[0]->getAddress())->map(fn ($m) => $m->getTextBody());
        $this->assertStringContainsString("E91+92 Test\n", $text[$vera->email]);
        $this->assertStringContainsString('E92 Foyer: '.route('rooms.show', $b), $text[$vera->email]);
        $this->assertStringNotContainsString('E91 Saal', $text[$otto->email]);
    }

    public function test_verwalten_und_anzeigen(): void
    {
        [$a, $b] = [$this->room('E91 Saal'), $this->room('E92 Foyer')];
        $boiler = $this->room('U93 Heizung');
        $this->actingAs($this->user(['reservations.resources']));
        $new = ['name' => 'E91+92 Test', 'color' => '#00aa00'];
        $this->get("/admin/units/new?room={$a}")->assertOk()->assertSee('value="E91 Saal"', false);
        $this->post('/admin/units', $new)->assertSessionHasErrors('rooms');
        $this->post('/admin/units', $new + ['rooms' => [$a, $b]])->assertSessionHasNoErrors();
        $unit = DB::table('reservations_resources')->where('name', 'E91+92 Test')->value('id');
        $this->get('/admin/units?q=E91')->assertOk()->assertSee('E91 Saal, E92 Foyer');
        $this->get('/admin/units/export?format=csv')->assertOk();

        $this->get("/rooms/{$unit}")->assertRedirect(route('rooms.show', $a));   // Einheit ohne eigene Seite: zum ersten Raum
        $this->get("/rooms/{$a}")->assertOk()->assertSee('nur zusammen mit')->assertSee('E92 Foyer');
        $this->get("/rooms/{$boiler}")->assertOk()->assertSee('Dieser Raum lässt sich nicht buchen')->assertDontSee('Diesen Raum buchen');
        $this->get('/rooms')->assertOk()->assertSee('U93 Heizung');
        $this->get('/reservations/new')->assertOk()->assertSee('E91+92 Test')->assertSee('data-parts="'.$a.' '.$b.'"', false)->assertDontSee('U93 Heizung');

        $this->delete("/admin/resources/{$a}")->assertSessionHas('error');   // steckt in einer Buchungseinheit
        $this->assertDatabaseHas('reservations_rooms', ['id' => $a]);
        $this->post("/admin/units/{$unit}/material")->assertSessionHas('error');
        $this->put("/admin/units/{$unit}", $new + ['rooms' => [$b], 'is_active' => 1])->assertSessionHasNoErrors();
        $this->delete("/admin/resources/{$a}")->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('reservations_rooms', ['id' => $a]);
        $this->delete("/admin/units/{$unit}");
        $this->assertDatabaseMissing('reservations_resources', ['id' => $unit]);
        $this->assertDatabaseHas('reservations_rooms', ['id' => $b]);
    }
}
