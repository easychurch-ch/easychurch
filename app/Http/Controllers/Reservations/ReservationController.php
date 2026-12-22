<?php

namespace App\Http\Controllers\Reservations;

use App\Http\Controllers\Controller;
use App\Modules\Reservations\ReservationGroups;
use App\Modules\Reservations\ReservationsLists;
use App\Modules\Reservations\ReservationsRepo;
use App\Modules\Reservations\Rooms;
use App\Modules\Reservations\Units;
use App\Http\Controllers\ChatController;
use App\Models\User;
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
        $member = $request->user() && ! $request->user()->isVisitor();
        $who = $member && in_array($request->query('who'), ReservationGroups::WHO, true) ? $request->query('who') : null;
        $vars = ['view' => $view, 'month' => $month, 'who' => $who, 'canFilterWho' => $member, 'hasOwnGroups' => $member && ReservationGroups::hasOwn($request->user()),
            'resourceGroups' => ReservationsRepo::groups(), 'canManage' => Gate::allows('reservations.manage')];
        if ($view === 'week' || $view === 'plan') {
            $d = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('d')) ? dt($request->query('d')) : today();
            $vars['weekStart'] = $d->copy()->startOfWeek();
            $vars['items'] = ReservationsRepo::between($vars['weekStart'], $vars['weekStart']->copy()->addDays(7), $who);
        } elseif ($view === 'list') {
            $vars['items'] = ReservationsRepo::between($month, $month->copy()->addMonth(), $who);
        } else {
            $vars['gridStart'] = $month->copy()->startOfWeek();
            $vars['gridEnd'] = $month->copy()->endOfMonth()->endOfWeek()->addSecond()->startOfDay();
            $vars['items'] = ReservationsRepo::between($vars['gridStart'], $vars['gridEnd'], $who);
        }
        // Besucher sehen nur Objekt und Zeit, nicht Zweck, Gruppe und wer gebucht hat (ab Mitglied sichtbar)
        $visitor = (bool) auth()->user()?->isVisitor();
        $vars['items']->each(function ($r) use ($visitor, $vars) {
            $r->booker = $visitor ? null : (trim((string) $r->contact_name) ?: $r->created_by_name);
            if ($visitor) {
                $r->purpose = $r->usage_type = $r->for_name = null;
            }
            // Für jemand anderen eingetippt: Das Sekretariat sieht auch, von wem
            $r->entered_by = $vars['canManage'] && $r->booked_by_person_id ? $r->created_by_name : null;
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

        return view('reservations.form', ['resourceGroups' => ReservationsRepo::groups(), 'date' => $date, 'booker' => self::booker($request->user()), 'canBehalf' => Gate::allows('reservations.behalf'), 'forGroups' => ReservationGroups::options($request->user()), 'canManage' => Gate::allows('reservations.manage')]);
    }

    /**
     * «Gebucht von»: das angemeldete Konto oder, mit dem Recht reservations.behalf, eine andere Person. Als sensibel markierte Kontakte einer
     * anderen Person werden nicht übernommen.
     *
     * @return array{name: string, email: ?string, phone: ?string, person_id: ?string}
     */
    private static function booker(User $user, ?string $personId = null): array
    {
        $person = $personId ? DB::table('people_persons')->where('id', $personId)->whereNull('deleted_at')->first(['id', 'user_id', 'first_name', 'last_name']) : null;
        $other = $person && (int) $person->user_id !== (int) $user->id ? $person : null;
        $contact = fn (array $types) => DB::table('people_contacts as c')->join('people_persons as p', 'p.id', '=', 'c.person_id')->whereNull('p.deleted_at')
            ->when($other, fn ($q) => $q->where('p.id', $other->id)->where('c.sensitivity', '<>', 'sensitive'), fn ($q) => $q->where('p.user_id', $user->id))
            ->whereIn('c.type', $types)->orderByRaw("c.type = 'mobile' desc")->orderByDesc('c.preferred')->value('c.value');
        $phone = $contact(['mobile', 'phone']);

        return [
            'name' => $other ? trim("{$other->first_name} {$other->last_name}") : $user->name,
            'email' => $other ? $contact(['email']) : $user->email,
            'phone' => $phone ? mb_substr($phone, 0, 60) : null,
            'person_id' => $other?->id,
        ];
    }

    /**
     * Belegung zur gewählten Zeit für die Raumauswahl: Objekt-ID → {confirmed, times}. Nur Zeiten, nie wer oder wozu.
     * Bestätigte Reservationen sperren das Objekt und Buchungseinheiten mit einem gemeinsamen Raum, Anfragen sind nur ein Hinweis (gleiche Regel wie store()).
     */
    public function busy(Request $request): JsonResponse
    {
        $d = $request->validate(['date' => ['required', 'date_format:Y-m-d'], 'start' => ['required', 'date_format:H:i'], 'end' => ['required', 'date_format:H:i', 'after:start']]);
        $rows = DB::table('reservations_reservations')->whereIn('status', ['confirmed', 'pending'])
            ->where('starts_at', '<', "{$d['date']} {$d['end']}:00")->where('ends_at', '>', "{$d['date']} {$d['start']}:00")
            ->orderBy('starts_at')->get(['resource_id', 'status', 'starts_at', 'ends_at']);
        $overlaps = Units::overlaps();
        $rows = $rows->concat($rows->flatMap(fn ($r) => array_map(fn ($id) => (object) (['resource_id' => $id] + (array) $r), $overlaps[$r->resource_id] ?? [])))->sortBy('starts_at');

        return response()->json(['busy' => (object) $rows->groupBy('resource_id')->map(function ($all) use ($d) {
            $confirmed = $all->where('status', 'confirmed');
            $time = fn (string $at) => (substr($at, 0, 10) === $d['date'] ? '' : dt($at)->format('d.m. ')).dt($at)->format('H:i');

            return ['confirmed' => $confirmed->isNotEmpty(),
                'times' => ($confirmed->isNotEmpty() ? $confirmed : $all)->map(fn ($r) => $time($r->starts_at).'–'.$time($r->ends_at))->unique()->values()];
        })->all()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $allowed = array_merge(...array_map('array_keys', array_values(ReservationGroups::options($request->user()))));
        $d = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'start' => ['required', 'date_format:H:i'],
            'end' => ['required', 'date_format:H:i', 'after:start'],
            'resources' => ['required', 'array', 'min:1'],
            'resources.*' => [Rule::exists('reservations_resources', 'id')->where('is_active', true)],
            'usage_type' => ['required', Rule::in(ReservationsLists::USAGE)],
            'for_group' => ['nullable', 'exclude_if:usage_type,private', Rule::in($allowed)],
            'purpose' => ['nullable', 'string', 'max:255'],
            'booker_person_id' => ['nullable', 'uuid', Rule::exists('people_persons', 'id')->whereNull('deleted_at')->whereNot('status', 'anonymized')],
            'booker_name' => ['nullable', 'string', 'max:190'],
            'contact_phone' => ['nullable', 'string', 'max:60'],
        ], [
            'end.after' => 'Bitte Beginn und Ende angeben (Ende nach Beginn).',
            'resources.required' => 'Bitte mindestens einen Raum oder ein Material wählen.',
            'usage_type.required' => 'Bitte angeben, ob die Reservation für die Gemeinde oder privat ist.',
            'booker_person_id.exists' => 'Diese Person gibt es nicht mehr. Bitte wähle eine andere.',
            'for_group.in' => 'Diese Gruppe kannst du nicht wählen.',
        ]);
        $start = "{$d['date']} {$d['start']}:00";
        $end = "{$d['date']} {$d['end']}:00";
        $manage = Gate::allows('reservations.manage');
        // Name, E-Mail und Telefon kommen immer vom Konto oder von der gewählten Person; eine Nummer wird nur übernommen, wenn keine hinterlegt ist
        $behalf = Gate::allows('reservations.behalf');
        if ($behalf && empty($d['booker_person_id']) && trim((string) ($d['booker_name'] ?? '')) !== '' && trim($d['booker_name']) !== trim($request->user()->name)) {
            // Name getippt, aber keinen Treffer gewählt: nicht stillschweigend auf den eigenen Namen buchen
            return back()->withErrors(['booker_person_id' => 'Bitte wähle die Person unter «Gebucht von» aus den Vorschlägen.'])->withInput();
        }
        $booker = self::booker($request->user(), $behalf ? ($d['booker_person_id'] ?? null) : null);

        $overlaps = Units::overlaps();
        $name = fn (string $rid) => DB::table('reservations_resources')->where('id', $rid)->value('name');
        foreach ($d['resources'] as $rid) {
            if ($both = array_intersect($overlaps[$rid] ?? [], $d['resources'])) {
                return back()->withErrors(['resources' => "«{$name($rid)}» und «{$name(reset($both))}» haben einen Raum gemeinsam. Bitte nur eines davon wählen."])->withInput();
            }
            if ($clash = Units::clash($rid, $start, $end)) {
                return back()->withErrors(['resources' => $clash->resource_id === $rid ? "«{$clash->name}» ist zu dieser Zeit bereits reserviert."
                    : "«{$name($rid)}» ist zu dieser Zeit nicht frei: «{$clash->name}» ist reserviert und braucht denselben Raum."])->withInput();
            }
        }
        $ids = [];
        DB::transaction(function () use ($d, $booker, $start, $end, $manage, $request, &$ids) {
            foreach ($d['resources'] as $rid) {
                $ids[] = $id = (string) Str::uuid7();
                DB::table('reservations_reservations')->insert([
                    'id' => $id, 'resource_id' => $rid, 'starts_at' => $start, 'ends_at' => $end,
                    'usage_type' => $d['usage_type'], ...ReservationGroups::columns($d['for_group'] ?? null),
                    'purpose' => $d['purpose'] ?? null, 'contact_name' => mb_substr($booker['name'], 0, 190),
                    'contact_email' => $booker['email'], 'contact_phone' => $booker['phone'] ?? $d['contact_phone'] ?? null,
                    'status' => $manage ? 'confirmed' : 'pending', 'created_by' => $request->user()->id, 'booked_by_person_id' => $booker['person_id'], 'created_at' => now(), 'updated_at' => now(),
                ]);
                Audit::log('reservations_reservation', $id, 'created', ['starts_at' => ['from' => null, 'to' => $start], 'status' => ['from' => null, 'to' => $manage ? 'confirmed' : 'pending']]
                    + ($booker['person_id'] ? ['booked_by_person_id' => ['from' => null, 'to' => $booker['person_id']]] : []));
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
            $clash = Units::clash($r->resource_id, $r->starts_at, $r->ends_at, $r->id);
            if ($clash) {
                return back()->with('error', "Zu dieser Zeit ist «{$clash->name}» schon bestätigt reserviert.");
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
        abort_unless(Gate::allows('reservations.manage') || ($r->status === 'pending' && in_array((int) auth()->id(), [(int) $r->created_by, (int) ReservationsRepo::ownerId($r)], true)), 403);
        if ($r->status === 'confirmed') {
            Rooms::notify([$id], true);
        }
        DB::table('reservations_reservations')->where('id', $id)->delete();
        Audit::log('reservations_reservation', $id, 'deleted', ['starts_at' => ['from' => $r->starts_at, 'to' => null]]);

        return back()->with('status', 'Reservation gelöscht.');
    }
}
