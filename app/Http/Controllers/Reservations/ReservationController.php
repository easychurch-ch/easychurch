<?php

namespace App\Http\Controllers\Reservations;

use App\Http\Controllers\Controller;
use App\Modules\Reservations\ReservationsRepo;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Reservationen (wie Pages::reservations im Prototyp): Monat, Woche, Belegungsplan, Liste für alle;
 * erfassen für Angemeldete (Anfrage), mit reservations.manage direkt bestätigt; Bestätigen/Ablehnen.
 */
class ReservationController extends Controller
{
    public function index(Request $request): View
    {
        $view = in_array($request->query('view'), ['week', 'list', 'plan'], true) ? $request->query('view') : 'month';
        $month = month_from_query($request->query('m'));
        $vars = ['view' => $view, 'month' => $month, 'resourceGroups' => ReservationsRepo::groups(), 'canManage' => Gate::allows('reservations.manage')];
        if ($view === 'week' || $view === 'plan') {
            $d = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('d')) ? dt($request->query('d')) : today();
            $vars['weekStart'] = $d->copy()->startOfWeek();
            $vars['items'] = ReservationsRepo::between($vars['weekStart'], $vars['weekStart']->copy()->addDays(7));
        } elseif ($view === 'list') {
            $vars['items'] = ReservationsRepo::between($month, $month->copy()->addMonth());
        } else {
            $vars['gridStart'] = $month->copy()->startOfWeek();
            $vars['gridEnd'] = $month->copy()->endOfMonth()->endOfWeek()->addSecond()->startOfDay();
            $vars['items'] = ReservationsRepo::between($vars['gridStart'], $vars['gridEnd']);
        }
        // Besucher sehen nur Objekt und Zeit, nicht den Zweck
        if (auth()->user()?->isVisitor()) {
            $vars['items']->each(fn ($r) => $r->purpose = null);
        }

        return view('reservations.index', $vars);
    }

    public function create(Request $request): View
    {
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('date')) ? $request->query('date') : today()->format('Y-m-d');

        return view('reservations.form', ['resourceGroups' => ReservationsRepo::groups(), 'date' => $date, 'canManage' => Gate::allows('reservations.manage')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'start' => ['required', 'date_format:H:i'],
            'end' => ['required', 'date_format:H:i', 'after:start'],
            'resources' => ['required', 'array', 'min:1'],
            'resources.*' => [Rule::exists('reservations_resources', 'id')->where('is_active', true)],
            'purpose' => ['nullable', 'string', 'max:255'],
            'contact_name' => ['required', 'string', 'max:190'],
            'contact_email' => ['nullable', 'email', 'max:190'],
            'contact_phone' => ['nullable', 'string', 'max:60'],
        ], [
            'end.after' => 'Bitte Beginn und Ende angeben (Ende nach Beginn).',
            'resources.required' => 'Bitte mindestens einen Raum oder ein Material wählen.',
            'contact_name.required' => 'Bitte einen Namen angeben.',
        ]);
        $start = "{$d['date']} {$d['start']}:00";
        $end = "{$d['date']} {$d['end']}:00";
        $manage = Gate::allows('reservations.manage');

        foreach ($d['resources'] as $rid) {
            $clash = DB::table('reservations_reservations as r')->join('reservations_resources as s', 's.id', '=', 'r.resource_id')
                ->where('r.resource_id', $rid)->where('r.status', 'confirmed')->where('r.starts_at', '<', $end)->where('r.ends_at', '>', $start)->value('s.name');
            if ($clash) {
                return back()->withErrors(['resources' => "«{$clash}» ist zu dieser Zeit bereits reserviert."])->withInput();
            }
        }
        DB::transaction(function () use ($d, $start, $end, $manage, $request) {
            foreach ($d['resources'] as $rid) {
                $id = (string) Str::uuid7();
                DB::table('reservations_reservations')->insert([
                    'id' => $id, 'resource_id' => $rid, 'starts_at' => $start, 'ends_at' => $end,
                    'purpose' => $d['purpose'] ?? null, 'contact_name' => trim($d['contact_name']),
                    'contact_email' => $d['contact_email'] ?? null, 'contact_phone' => $d['contact_phone'] ?? null,
                    'status' => $manage ? 'confirmed' : 'pending', 'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
                ]);
                Audit::log('reservations_reservation', $id, 'created', ['starts_at' => ['from' => null, 'to' => $start], 'status' => ['from' => null, 'to' => $manage ? 'confirmed' : 'pending']]);
            }
        });

        return redirect()->route('reservations.index', ['m' => substr($d['date'], 0, 7)])
            ->with('status', $manage ? 'Reservation gespeichert.' : 'Anfrage gespeichert. Sie wird nach der Bestätigung im Kalender normal angezeigt.');
    }

    /** Anfrage bestätigen oder ablehnen (reservations.manage). */
    public function status(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('reservations.manage');
        $status = $request->validate(['status' => ['required', Rule::in(['confirmed', 'rejected'])]])['status'];
        $r = DB::table('reservations_reservations')->where('id', $id)->first() ?? abort(404);
        if ($status === 'confirmed') {
            $clash = DB::table('reservations_reservations')->where('resource_id', $r->resource_id)->where('id', '<>', $r->id)->where('status', 'confirmed')
                ->where('starts_at', '<', $r->ends_at)->where('ends_at', '>', $r->starts_at)->exists();
            if ($clash) {
                return back()->with('error', 'Zu dieser Zeit gibt es schon eine bestätigte Reservation für dieses Objekt.');
            }
        }
        DB::table('reservations_reservations')->where('id', $id)->update(['status' => $status, 'updated_at' => now()]);
        Audit::log('reservations_reservation', $id, $status === 'confirmed' ? 'approved' : 'rejected', ['status' => ['from' => $r->status, 'to' => $status]]);

        return back()->with('status', $status === 'confirmed' ? 'Reservation bestätigt.' : 'Reservation abgelehnt.');
    }

    public function destroy(string $id): RedirectResponse
    {
        $r = DB::table('reservations_reservations')->where('id', $id)->first() ?? abort(404);
        abort_unless(Gate::allows('reservations.manage') || ($r->status === 'pending' && $r->created_by === auth()->id()), 403);
        DB::table('reservations_reservations')->where('id', $id)->delete();
        Audit::log('reservations_reservation', $id, 'deleted', ['starts_at' => ['from' => $r->starts_at, 'to' => null]]);

        return back()->with('status', 'Reservation gelöscht.');
    }
}
