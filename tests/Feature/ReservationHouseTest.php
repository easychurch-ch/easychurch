<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Reservations\House;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Raumauswahl als Haus: Stockwerke, getrennte Infrastruktur, Belegung zur gewählten Zeit. */
class ReservationHouseTest extends TestCase
{
    use DatabaseTransactions;

    private function user(array $more = []): User
    {
        return User::create($more + ['username' => 'h-'.Str::random(7), 'name' => 'Haus Muster', 'tier' => 'staff']);
    }

    private function resource(string $name, ?string $group = null, ?string $floor = null, string $kind = 'room'): string
    {
        $id = (string) Str::uuid7();
        DB::table('reservations_resources')->insert(['id' => $id, 'name' => $name, 'group_id' => $group, 'floor' => $floor, 'kind' => $kind, 'color' => '#336699', 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function group(string $name): string
    {
        $id = (string) Str::uuid7();
        DB::table('reservations_groups')->insert(['id' => $id, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private static function item(string $name, ?string $floor = null, string $kind = 'room'): object
    {
        return (object) ['name' => $name, 'floor' => $floor, 'kind' => $kind];
    }

    public function test_geschoss_aus_raumnummer_und_bezeichnung(): void
    {
        foreach (['U01 Lager' => 'Untergeschoss', 'E12 Saal' => 'Erdgeschoss', 'o 3 Büro' => 'Obergeschoss', 'E-4' => 'Erdgeschoss', 'Estrich' => null, 'Obergaden' => null, 'Büro E12' => null] as $name => $floor) {
            $this->assertSame($floor, House::fromName($name), $name);
        }
        foreach (['Untergeschoss' => -1, '2. UG' => -2, 'Keller' => -1, 'Erdgeschoss' => 0, 'EG' => 0, 'Obergeschoss' => 1, '2. Obergeschoss' => 2, '3. Stock' => 3, 'Dachgeschoss' => 100, 'Nebengebäude' => null] as $floor => $level) {
            $this->assertSame($level, House::level($floor), $floor);
        }
        $this->assertSame('Dachgeschoss', House::floor(self::item('O5 Atelier', 'Dachgeschoss')));   // Erfasstes gilt vor dem Namen
    }

    public function test_haus_sortiert_stockwerke_und_trennt_infrastruktur(): void
    {
        $s = House::split(collect([
            (object) ['name' => 'Räume', 'items' => collect([self::item('U1 Keller'), self::item('O1 Büro'), self::item('E1 Saal'), self::item('E2 Foyer'), self::item('Garten'), self::item('Pavillon', 'Nebengebäude')])],
            (object) ['name' => 'Infrastruktur', 'items' => collect([self::item('Beamer', 'Erdgeschoss', 'material'), self::item('U2 Boxen', null, 'material')])],
        ]));
        $this->assertSame(['Obergeschoss', 'Erdgeschoss', 'Untergeschoss'], $s['floors']->pluck('name')->all());
        $this->assertSame(['E1 Saal', 'E2 Foyer'], $s['floors'][1]->items->pluck('name')->all());
        $this->assertSame(['Nebengebäude', 'Ohne Stockwerk', 'Infrastruktur'], $s['others']->pluck('name')->all());
        $this->assertCount(2, $s['others'][2]->items);
    }

    public function test_formular_zeigt_jeden_raum_genau_einmal(): void
    {
        $rooms = $this->group('Haustest-Räume');
        $ids = [$this->resource('O11 Haustest', $rooms), $this->resource('E12 Haustest', $rooms), $this->resource('U13 Haustest', $rooms), $this->resource('Haustest-Beamer', $this->group('Haustest-Technik'), null, 'material')];
        $html = $this->actingAs($this->user())->get('/reservations/new')->assertOk()
            ->assertSeeInOrder(['Räume', 'O11 Haustest', 'E12 Haustest', 'house-ground', 'U13 Haustest', 'Haustest-Technik', 'Haustest-Beamer'], false)->getContent();
        foreach ($ids as $id) {
            $this->assertSame(1, substr_count($html, 'value="'.$id.'"'));
        }
    }

    public function test_belegung_zeigt_nur_zeiten(): void
    {
        [$a, $b, $c] = [$this->resource('E1 A'), $this->resource('E2 B'), $this->resource('E3 C')];
        $add = fn (string $rid, string $status, string $from, string $to) => DB::table('reservations_reservations')->insert(['id' => (string) Str::uuid7(), 'resource_id' => $rid, 'status' => $status,
            'starts_at' => "2031-05-10 {$from}:00", 'ends_at' => "2031-05-10 {$to}:00", 'purpose' => 'Geheimer Zweck', 'contact_name' => 'Anna Geheim', 'created_at' => now(), 'updated_at' => now()]);
        $add($a, 'confirmed', '18:00', '20:00');
        $add($a, 'pending', '19:00', '21:00');
        $add($b, 'pending', '19:00', '21:00');
        $add($c, 'rejected', '19:00', '21:00');
        $add($c, 'confirmed', '17:00', '19:30');   // endet genau zu Beginn: frei

        $res = $this->actingAs($this->user())->getJson('/reservations/busy?date=2031-05-10&start=19:30&end=22:00')->assertOk()->assertDontSee('Geheim');
        $this->assertSame(['confirmed' => true, 'times' => ['18:00–20:00']], $res->json("busy.{$a}"));
        $this->assertSame(['confirmed' => false, 'times' => ['19:00–21:00']], $res->json("busy.{$b}"));
        $this->assertNull($res->json("busy.{$c}"));

        $this->getJson('/reservations/busy?date=2031-05-10&start=20:00&end=19:00')->assertUnprocessable();
        $this->actingAs($this->user(['tier' => 'community', 'level' => 'visitor']))->getJson('/reservations/busy?date=2031-05-10&start=19:30&end=22:00')->assertForbidden();
    }
}
