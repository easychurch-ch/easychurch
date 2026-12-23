<?php

namespace App\Http\Controllers\Reservations;

use App\Http\Controllers\Admin\ResourceController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\People\GroupController;
use App\Modules\Reservations\ReservationsRepo;
use App\Modules\Reservations\RoomIcon;
use App\Modules\Reservations\Rooms;
use App\Modules\Reservations\Units;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Räume als Haus und Seite pro Raum bzw. Material: Verantwortliche, Raumordnung, Pläne (Regeln in Rooms). Ab Stufe Mitglied, nicht für Besucher. */
class RoomController extends Controller
{
    public function index(): View
    {
        $busy = DB::table('reservations_reservations')->where('status', 'confirmed')->where('starts_at', '<=', now())->where('ends_at', '>', now())
            ->groupBy('resource_id')->selectRaw('resource_id, max(ends_at) as until')->pluck('until', 'resource_id');
        $units = Units::ofRooms();
        $rooms = Rooms::all()->each(function ($r) use ($units, $busy) {
            $r->kind = 'room';
            $own = $units[$r->id] ?? collect();
            $r->color = $own->first()->color ?? Rooms::NEUTRAL;
            $r->bookable = $own->contains('is_active', 1);
            $r->until = $own->map(fn ($u) => $busy[$u->id] ?? null)->max();
        });
        $material = ReservationsRepo::groups()->each(fn ($g) => $g->items = $g->items->where('kind', 'material')->values());

        return view('reservations.rooms', ['resourceGroups' => $material->push((object) ['name' => 'Räume', 'items' => $rooms])]);
    }

    public function show(Request $request, string $id): View|RedirectResponse
    {
        $room = self::room($id);
        if (! $room) {   // Buchungseinheit (z. B. Verweis aus einem Chat): zu ihrem ersten Raum
            $first = (Units::roomsOf([$id])[$id] ?? collect())->first() ?? abort(404);

            return redirect()->route('rooms.show', $first->id);
        }
        $user = $request->user();
        $isRoom = $room->kind === 'room';
        $units = $isRoom ? (Units::ofRooms()[$id] ?? collect()) : collect();
        $parts = $isRoom ? Units::roomsOf($units->pluck('id')->all()) : collect();
        $units->each(fn ($u) => $u->others = $parts[$u->id]->where('id', '<>', $id)->values());

        return view('reservations.room', [
            'room' => $room, 'isRoom' => $isRoom, 'units' => $units, 'icon' => $isRoom ? (RoomIcon::for([$id])[$id] ?? null) : null,
            'owner' => Rooms::owner($id), 'managers' => $managers = Rooms::managers($id), 'files' => Rooms::files($id),
            'me' => $managers->firstWhere('user_id', $user->id), 'canEdit' => Rooms::canEdit($user, $id), 'canAssign' => Gate::allows('reservations.resources'),
            'groups' => ResourceController::groups(), 'teams' => ResourceController::teams(), 'used' => ! $isRoom && DB::table('reservations_reservations')->where('resource_id', $id)->exists(),
            'next' => DB::table('reservations_reservations as r')->join('reservations_resources as s', 's.id', '=', 'r.resource_id')->leftJoin('users as u', 'u.id', '=', 'r.created_by')
                ->whereIn('r.resource_id', $isRoom ? $units->pluck('id') : [$id])->where('r.status', '<>', 'rejected')
                ->where('r.ends_at', '>=', now())->orderBy('r.starts_at')->limit(8)->get(['r.id', 'r.starts_at', 'r.ends_at', 'r.purpose', 'r.status', 'r.contact_name', 'u.name as account', 's.name as unit']),
        ]);
    }

    /** Beschreibung (auch durch Verantwortliche). */
    public function update(Request $request, string $id): RedirectResponse
    {
        $room = $this->editable($request, $id);
        $text = trim((string) $request->validate(['description' => ['nullable', 'string', 'max:1000']])['description']) ?: null;
        DB::table($room->kind === 'room' ? 'reservations_rooms' : 'reservations_resources')->where('id', $id)->update(['description' => $text, 'updated_at' => now()]);
        if ($diff = Audit::diff(['description' => $room->description], ['description' => $text])) {
            Audit::log(Rooms::entity($id), $id, 'updated', $diff);
        }

        return $this->done($id, 'Beschreibung gespeichert.');
    }

    public function addFiles(Request $request, string $id): RedirectResponse
    {
        $this->editable($request, $id);
        $d = $request->validate([
            'kind' => ['required', Rule::in(array_keys(Rooms::KINDS))], 'title' => ['nullable', 'string', 'max:160'],
            'files' => ['required', 'array', 'min:1', 'max:20'],
            'files.*' => ['file', 'mimetypes:application/pdf,image/jpeg,image/png,image/webp', 'max:'.(Rooms::MAX_MB * 1024)],
        ], [
            'files.required' => 'Bitte eine Datei auswählen.', 'files.*.uploaded' => 'Die Datei ist für diesen Server zu gross. Bitte eine kleinere wählen.',
            'files.*.max' => 'Die Datei ist zu gross (höchstens '.Rooms::MAX_MB.' MB).', 'files.*.mimetypes' => 'Bitte ein PDF oder ein Bild (JPG, PNG, WebP) wählen.',
        ]);
        $bad = [];
        foreach ($request->file('files') as $file) {
            if (! Rooms::addFile($id, $d['kind'], $file, $d['title'] ?? null, $request->user())) {
                $bad[] = $file->getClientOriginalName();
            }
        }

        return $bad ? redirect()->route('rooms.show', $id)->withErrors(['files' => 'Diese Datei lässt sich nicht verarbeiten: '.implode(', ', $bad)]) : $this->done($id, 'Gespeichert.');
    }

    /** Raumsymbol hochladen, ein bisheriges wird ersetzt. */
    public function icon(Request $request, string $id): RedirectResponse
    {
        abort_unless($this->editable($request, $id)->kind === 'room', 404);
        $request->validate(['icon' => ['required', 'file', 'max:'.RoomIcon::MAX_KB]], ['icon.required' => 'Bitte eine Datei auswählen.', 'icon.*' => 'Das Symbol ist zu gross (höchstens '.RoomIcon::MAX_KB.' KB).']);

        return RoomIcon::store($id, $request->file('icon'), $request->user()) ? $this->done($id, 'Raumsymbol gespeichert.')
            : redirect()->route('rooms.show', $id)->withErrors(['icon' => 'Dieses Symbol lässt sich nicht verwenden. Bitte eine SVG-Datei mit gezeichneten Formen wählen.']);
    }

    public function file(string $id, string $file): Response
    {
        $f = DB::table('reservations_resource_files')->where('id', $file)->where('resource_id', $id)->whereIn('kind', array_keys(Rooms::KINDS))->first() ?? abort(404);
        $name = (Str::slug($f->title) ?: 'datei').($f->mime === 'application/pdf' ? '.pdf' : '.jpg');

        // Der Inhalt zu einer ID ändert sich nie
        return response(base64_decode($f->content))->header('Content-Type', $f->mime)->header('Content-Disposition', 'inline; filename="'.$name.'"')
            ->header('Cache-Control', 'private, max-age=86400')->header('X-Content-Type-Options', 'nosniff');
    }

    public function deleteFile(Request $request, string $id, string $file): RedirectResponse
    {
        $this->editable($request, $id);
        $f = DB::table('reservations_resource_files')->where('id', $file)->where('resource_id', $id)->first(['id', 'kind', 'title']) ?? abort(404);
        DB::table('reservations_resource_files')->where('id', $f->id)->delete();
        Audit::log(Rooms::entity($id), $id, 'file_removed', [$f->kind => ['from' => $f->title, 'to' => null]]);

        return $this->done($id, "«{$f->title}» entfernt.");
    }

    /** Namenssuche für das Eintragen: eigenes Recht, weil nicht jeder Raum-Administrator Personen ansehen darf. */
    public function people(Request $request): JsonResponse
    {
        Gate::authorize('reservations.resources');

        return app(GroupController::class)->lookup($request);
    }

    /** Verantwortliche ändern. */
    public function owner(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('reservations.resources');
        self::room($id) ?? abort(404);
        Rooms::setOwner($id, ResourceController::owner($request));

        return $this->done($id, 'Verantwortliche gespeichert.');
    }

    /** Eigene E-Mails bei Buchungen ein- oder ausschalten: nur für sich selber. */
    public function notify(Request $request, string $id): RedirectResponse
    {
        $me = Rooms::managers($id)->firstWhere('user_id', $request->user()->id) ?? abort(403);
        $on = $request->boolean('notify');
        Rooms::setNotify($id, $me->person_id, $on);

        return $this->done($id, $on ? 'Du bekommst eine E-Mail bei Buchungen.' : 'Du bekommst dazu keine E-Mails mehr.');
    }

    /** Raum oder Material mit kind, is_active und group_name; null bei einer Buchungseinheit. */
    private static function room(string $id): ?object
    {
        if ($r = DB::table('reservations_rooms')->where('id', $id)->first()) {
            return (object) ((array) $r + ['kind' => 'room', 'is_active' => true, 'group_name' => null]);
        }

        return DB::table('reservations_resources as s')->leftJoin('reservations_groups as g', 'g.id', '=', 's.group_id')->where('s.id', $id)->where('s.kind', 'material')->first(['s.*', 'g.name as group_name']);
    }

    private function editable(Request $request, string $id): object
    {
        abort_unless(Rooms::canEdit($request->user(), $id), 403);

        return self::room($id) ?? abort(404);
    }

    private function done(string $id, string $status): RedirectResponse
    {
        return redirect()->route('rooms.show', $id)->with('status', $status);
    }
}
