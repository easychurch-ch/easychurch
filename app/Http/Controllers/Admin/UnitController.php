<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Reservations\ReservationsLists;
use App\Modules\Reservations\Rooms;
use App\Modules\Reservations\Units;
use App\Support\AdminAccess;
use App\Support\Audit;
use App\Support\Lists\ListQuery;
use App\Support\Lists\ListState;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Verwaltung der Buchungseinheiten (admin.units): was man reserviert, aus einem oder mehreren Räumen (Regeln in Units). */
class UnitController extends Controller
{
    public function index(Request $request): View
    {
        $edit = AdminAccess::view('reservations.resources', 'admin.units');
        $list = $this->query($request);

        return view('admin.units', ['list' => $list, 'result' => $list->page(), 'canEdit' => $edit, 'groups' => ResourceController::groups()]);
    }

    public function export(Request $request): StreamedResponse
    {
        AdminAccess::view('reservations.resources', 'admin.units');

        return $this->query($request)->export((string) $request->query('format', 'xlsx'), 'buchungseinheiten');
    }

    private function query(Request $request): ListQuery
    {
        $def = ReservationsLists::units();

        return new ListQuery($def, ListState::fromRequest($request, $def), $request->user());
    }

    /** ?room=… wählt einen Raum vor. */
    public function create(Request $request): View
    {
        Gate::authorize('reservations.resources');
        $rooms = Rooms::all();
        $room = $rooms->firstWhere('id', $request->query('room'));

        return view('admin.unit-form', ['unit' => null, 'name' => $room?->name, 'chosen' => $room ? [$room->id] : [], 'rooms' => $rooms, 'units' => Units::ofRooms(), 'groups' => ResourceController::groups(), 'used' => false]);
    }

    public function edit(string $id): View
    {
        Gate::authorize('reservations.resources');
        $unit = self::find($id);

        return view('admin.unit-form', ['unit' => $unit, 'name' => $unit->name, 'chosen' => DB::table('reservations_resource_rooms')->where('resource_id', $id)->pluck('room_id')->all(), 'rooms' => Rooms::all(), 'units' => Units::ofRooms(),
            'groups' => ResourceController::groups(), 'used' => DB::table('reservations_reservations')->where('resource_id', $id)->exists()]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('reservations.resources');
        [$v, $rooms] = self::values($request);
        $id = (string) Str::uuid7();
        DB::transaction(function () use ($v, $rooms, $id) {
            DB::table('reservations_resources')->insert($v + ['id' => $id, 'kind' => 'room', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
            Units::setRooms($id, $rooms);
            Audit::log('reservations_resource', $id, 'created', ['name' => ['from' => null, 'to' => $v['name']], 'rooms' => ['from' => null, 'to' => self::names($id)]]);
        });

        return redirect()->route('admin.units')->with('status', "Buchungseinheit «{$v['name']}» angelegt.");
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('reservations.resources');
        $old = self::find($id);
        [$v, $rooms] = self::values($request);
        $v['is_active'] = $request->boolean('is_active');
        DB::transaction(function () use ($v, $rooms, $id, $old) {
            $before = self::names($id);
            DB::table('reservations_resources')->where('id', $id)->update($v + ['updated_at' => now()]);
            Units::setRooms($id, $rooms);
            if ($diff = Audit::diff((array) $old + ['rooms' => $before], $v + ['rooms' => self::names($id)])) {
                Audit::log('reservations_resource', $id, 'updated', $diff);
            }
        });

        return redirect()->route('admin.units')->with('status', 'Gespeichert.');
    }

    public function destroy(string $id): RedirectResponse
    {
        Gate::authorize('reservations.resources');

        return redirect()->route('admin.units')->with('status', ResourceController::remove(self::find($id)));
    }

    /** Falsch vorbelegt: Das ist Material und kein Raum. */
    public function material(string $id): RedirectResponse
    {
        Gate::authorize('reservations.resources');
        $u = self::find($id);
        if (! DB::transaction(fn () => Units::toMaterial($id))) {
            return back()->with('error', "«{$u->name}» besteht aus mehreren Räumen, oder ihr Raum gehört noch zu einer anderen Buchungseinheit. Darum kann daraus kein Material werden.");
        }
        Audit::log('reservations_resource', $id, 'updated', ['kind' => ['from' => 'room', 'to' => 'material']]);

        return redirect()->route('rooms.show', $id)->with('status', "«{$u->name}» steht jetzt beim Material.");
    }

    private static function find(string $id): object
    {
        return DB::table('reservations_resources')->where('kind', 'room')->where('id', $id)->first() ?? abort(404);
    }

    private static function names(string $id): string
    {
        return (Units::roomsOf([$id])[$id] ?? collect())->pluck('name')->implode(', ');
    }

    /** @return array{0: array<string, mixed>, 1: list<string>} */
    private static function values(Request $request): array
    {
        $d = $request->validate(['rooms' => ['required', 'array', 'min:1'], 'rooms.*' => ['string', Rule::exists('reservations_rooms', 'id')], 'capacity' => ['nullable', 'integer', 'min:0', 'max:100000']],
            ['rooms.required' => 'Bitte mindestens einen Raum wählen.', 'rooms.*' => 'Diesen Raum gibt es nicht mehr.']);

        return [ResourceController::values($request) + ['capacity' => $d['capacity'] ?? null], array_values(array_unique($d['rooms']))];
    }
}
