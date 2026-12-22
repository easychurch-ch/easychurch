<?php

namespace App\Http\Controllers\Reservations;

use App\Http\Controllers\Controller;
use App\Modules\Reservations\ReservationsRepo;
use App\Modules\Reservations\Rooms;
use App\Http\Controllers\ChatController;
use App\Support\Audit;
use App\Support\PrivateChat;
use Illuminate\Http\JsonResponse;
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
        // Besucher sehen nur Objekt und Zeit, nicht Zweck und wer gebucht hat (ab Mitglied sichtbar)
        $visitor = (bool) auth()->user()?->isVisitor();
        $vars['items']->each(function ($r) use ($visitor, $vars) {
            $r->booker = $visitor ? null : (trim((string) $r->contact_name) ?: $r->created_by_name);
            if ($visitor) {
                $r->purpose = null;
            }
            if (! $vars['canManage']) {   // Kontaktangaben nur für das Sekretariat
                unset($r->contact_email, $r->contact_phone, $r->notes);
            }
        });
        $vars['canInquire'] = PrivateChat::ready();

        return view('reservations.index', $vars);
    }

    public function create(Request $request): View
    {
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('date')) ? $request->query('date') : today()->format('Y-m-d');

        return view('reservations.form', ['resourceGroups' => ReservationsRepo::groups(), 'date' => $date, 'canManage' => Gate::allows('reservations.manage')]);
    }

    /**
     * Belegung zur gewählten Zeit für die Raumauswahl: Objekt-ID → {confirmed, times}. Nur Zeiten, nie wer oder wozu.
     * Bestätigte Reservationen sperren das Objekt, Anfragen sind nur ein Hinweis (gleiche Regel wie store()).
     */
    public function busy(Request $request): JsonResponse
    {
        $d = $request->validate(['date' => ['required', 'date_format:Y-m-d'], 'start' => ['required', 'date_format:H:i'], 'end' => ['required', 'date_format:H:i', 'after:start']]);
        $rows = DB::table('reservations_reservations')->whereIn('status', ['confirmed', 'pending'])
            ->where('starts_at', '<', "{$d['date']} {$d['end']}:00")->where('ends_at', '>', "{$d['date']} {$d['start']}:00")
            ->orderBy('starts_at')->get(['resource_id', 'status', 'starts_at', 'ends_at']);

        return response()->json(['busy' => (object) $rows->groupBy('resource_id')->map(function ($all) use ($d) {
            $confirmed = $all->where('status', 'confirmed');
            $time = fn (string $at) => (substr($at, 0, 10) === $d['date'] ? '' : dt($at)->format('d.m. ')).dt($at)->format('H:i');

            return ['confirmed' => $confirmed->isNotEmpty(),
                'times' => ($confirmed->isNotEmpty() ? $confirmed : $all)->map(fn ($r) => $time($r->starts_at).'–'.$time($r->ends_at))->unique()->values()];
        })->all()]);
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
        $ids = [];
        DB::transaction(function () use ($d, $start, $end, $manage, $request, &$ids) {
            foreach ($d['resources'] as $rid) {
                $ids[] = $id = (string) Str::uuid7();
                DB::table('reservations_reservations')->insert([
                    'id' => $id, 'resource_id' => $rid, 'starts_at' => $start, 'ends_at' => $end,
                    'purpose' => $d['purpose'] ?? null, 'contact_name' => trim($d['contact_name']),
                    'contact_email' => $d['contact_email'] ?? null, 'contact_phone' => $d['contact_phone'] ?? null,
                    'status' => $manage ? 'confirmed' : 'pending', 'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
                ]);
                Audit::log('reservations_reservation', $id, 'created', ['starts_at' => ['from' => null, 'to' => $start], 'status' => ['from' => null, 'to' => $manage ? 'confirmed' : 'pending']]);
            }
        });
        if ($manage) {
            Rooms::notify($ids);
        }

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
        if ($r->status !== $status && ($status === 'confirmed' || $r->status === 'confirmed')) {
            Rooms::notify([$id], $status !== 'confirmed');
        }

        return back()->with('status', $status === 'confirmed' ? 'Reservation bestätigt.' : 'Reservation abgelehnt.');
    }

    /**
     * Rückfrage zu einer Reservation (Couvert): startet eine private Unterhaltung im Austausch mit der Person, die reserviert hat;
     * gibt es kein Konto dazu, geht sie ans Sekretariat. Auch Besucher dürfen fragen. Die Empfänger bekommen ein Sammelmail.
     */
    public function inquiry(Request $request, string $id): RedirectResponse
    {
        ChatController::refuseImpersonation();
        $body = trim($request->validate(['body' => ['required', 'string', 'max:2000']], ['body.required' => 'Bitte deine Frage eingeben.'])['body']);
        $r = DB::table('reservations_reservations as r')->join('reservations_resources as s', 's.id', '=', 'r.resource_id')
            ->where('r.id', $id)->where('r.status', '<>', 'rejected')->first(['r.*', 's.name as resource_name']) ?? abort(404);
        if ($body === '') {
            return back()->withErrors(['body' => 'Bitte deine Frage eingeben.']);
        }
        [$recipients, $label] = PrivateChat::reservationRecipients($r, $request->user());
        if (! $recipients) {
            return back()->with('error', 'Es gibt niemanden, der die Rückfrage beantworten kann. Bitte melde dich beim Sekretariat.');
        }
        $subject = 'Rückfrage: '.$r->resource_name.', '.EC_WEEKDAYS_SHORT[dt($r->starts_at)->dayOfWeek].' '.dt($r->starts_at)->format('d.m.Y H:i').'–'.dt($r->ends_at)->format('H:i');
        $thread = PrivateChat::start($request->user(), $subject, $recipients, $body, $r->id);
        $to = $request->user()->isVisitor() && $label !== 'Sekretariat' ? 'die Person, die reserviert hat' : $label;

        return redirect()->route('chat.private.show', $thread)->with('status', "Rückfrage an {$to} gesendet. Die Antwort erscheint hier; die Glocke oben rechts zeigt neue Nachrichten.");
    }

    public function destroy(string $id): RedirectResponse
    {
        $r = DB::table('reservations_reservations')->where('id', $id)->first() ?? abort(404);
        abort_unless(Gate::allows('reservations.manage') || ($r->status === 'pending' && $r->created_by === auth()->id()), 403);
        if ($r->status === 'confirmed') {
            Rooms::notify([$id], true);
        }
        DB::table('reservations_reservations')->where('id', $id)->delete();
        Audit::log('reservations_reservation', $id, 'deleted', ['starts_at' => ['from' => $r->starts_at, 'to' => null]]);

        return back()->with('status', 'Reservation gelöscht.');
    }
}
