<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Avatar;
use App\Support\PrivateChat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Private Unterhaltungen im Austausch («Privat»): nur Beteiligte, auch Besucher ohne Recht chat.use.
 * Neue Unterhaltungen entstehen über Rückfragen (Reservationen → Couvert, auch Besucher) oder frei über «Neuer Chat» (Recht chat.use).
 */
class PrivateChatController extends Controller
{
    public function index(Request $request): RedirectResponse|View
    {
        $threads = PrivateChat::threadsFor($request->user());
        $first = $threads->firstWhere('unread', true) ?? $threads->first();

        return $first ? redirect()->route('chat.private.show', $first->id) : $this->render($request, null, $threads);
    }

    /** Neuer Chat: Personen wählen, erste Nachricht schreiben. */
    public function create(Request $request): View
    {
        abort_unless(PrivateChat::canStart($request->user()), 403);
        $old = array_filter((array) $request->old('recipients', []), 'is_numeric');   // nach einem Eingabefehler die Auswahl behalten

        return $this->render($request, null, PrivateChat::threadsFor($request->user()), [
            'composing' => true,
            'picked' => $old ? $this->people(PrivateChat::contacts($request->user())->whereKey($old)->orderBy('name')->get(['id', 'name'])) : [],
        ]);
    }

    /** Personensuche für «Neuer Chat». */
    public function contacts(Request $request): JsonResponse
    {
        abort_unless(PrivateChat::canStart($request->user()), 403);
        $q = addcslashes(trim((string) $request->query('q', '')), '%_\\');

        return response()->json($this->people(PrivateChat::contacts($request->user())->where('name', 'like', "%{$q}%")
            ->orderByRaw('name like ? desc', ["{$q}%"])->orderBy('name')->limit(10)->get(['id', 'name'])));
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless(PrivateChat::canStart($user), 403);
        ChatController::refuseImpersonation();
        $data = $request->validate([
            'recipients' => ['required', 'array', 'max:'.PrivateChat::MAX_RECIPIENTS], 'recipients.*' => ['integer'],
            'subject' => ['nullable', 'string', 'max:150'], 'body' => ['required', 'string', 'max:4000'],
        ], ['recipients.required' => 'Wähle mindestens eine Person aus.', 'recipients.max' => 'Du kannst höchstens '.PrivateChat::MAX_RECIPIENTS.' Personen auswählen.', 'body.required' => 'Schreib eine erste Nachricht.']);
        $ids = array_values(array_unique(array_map('intval', $data['recipients'])));
        $found = PrivateChat::contacts($user)->whereKey($ids)->pluck('id')->map(fn ($v) => (int) $v)->all();
        if (count($found) !== count($ids)) {
            throw ValidationException::withMessages(['recipients' => 'Eine ausgewählte Person kann nicht angeschrieben werden. Bitte wähle neu.']);
        }
        $subject = trim((string) ($data['subject'] ?? ''));
        $body = trim($data['body']);
        $id = $subject === '' && count($found) === 1 ? PrivateChat::direct($user->id, $found[0]) : null;
        if ($id) {
            PrivateChat::reply($id, $user, $body);   // mit dieser Person gibt es schon einen Chat
        } else {
            $id = PrivateChat::start($user, $subject, $found, $body);
        }

        return redirect()->route('chat.private.show', $id);
    }

    public function show(Request $request, string $id): View
    {
        $thread = $this->thread($request, $id);
        PrivateChat::markRead($id, $request->user()->id);

        return $this->render($request, $thread, PrivateChat::threadsFor($request->user()));
    }

    /** Nachrichten als JSON (laufende Aktualisierung); gilt als gelesen. */
    public function messages(Request $request, string $id): JsonResponse
    {
        $this->thread($request, $id);
        PrivateChat::markRead($id, $request->user()->id);

        return response()->json(['messages' => PrivateChat::messages($id, $request->user()->id)]);
    }

    public function post(Request $request, string $id): RedirectResponse|JsonResponse
    {
        $this->thread($request, $id);
        ChatController::refuseImpersonation();
        $body = trim($request->validate(['body' => ['required', 'string', 'max:4000']])['body']);
        if ($body === '') {
            abort(422, 'Die Nachricht ist leer.');
        }
        PrivateChat::reply($id, $request->user(), $body);

        return $request->wantsJson() ? response()->json(['messages' => PrivateChat::messages($id, $request->user()->id)]) : redirect()->route('chat.private.show', $id);
    }

    /** Als erledigt markieren oder wieder öffnen (alle Beteiligten). */
    public function status(Request $request, string $id): RedirectResponse
    {
        $this->thread($request, $id);
        $status = $request->validate(['status' => ['required', 'in:open,done']])['status'];
        DB::table('chat_private_threads')->where('id', $id)->update(['status' => $status, 'done_at' => $status === 'done' ? now() : null]);

        return redirect()->route('chat.private.show', $id)->with('status', $status === 'done' ? 'Als erledigt markiert.' : 'Wieder geöffnet.');
    }

    private function thread(Request $request, string $id): object
    {
        $t = DB::table('chat_private_threads')->where('id', $id)->first() ?? abort(404);
        abort_unless(PrivateChat::isMember($id, $request->user()->id), 404);   // fremde Unterhaltungen gibt es nicht – auch nicht für die Administration

        return $t;
    }

    /** @return list<array{id: int, name: string, avatar: string}> */
    private function people(Collection $users): array
    {
        return $users->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'avatar' => (string) Avatar::html($u->id, $u->name, 22)])->values()->all();
    }

    private function render(Request $request, ?object $thread, Collection $threads, array $extra = []): View
    {
        $canChat = Gate::allows('chat.use');
        $data = $extra + [
            'channels' => $canChat ? DB::table('chat_channels')->orderBy('sort_order')->orderBy('name')->get() : collect(),
            'channel' => null, 'private' => $thread, 'privateThreads' => $threads, 'manage' => Gate::allows('chat.manage'), 'messages' => [], 'canChat' => $canChat,
            'canStart' => PrivateChat::canStart($request->user()), 'privateHome' => true, 'composing' => false,
        ];
        if ($thread) {
            $data['messages'] = PrivateChat::messages($thread->id, $request->user()->id);
            $data['others'] = DB::table('chat_private_members as b')->join('users as u', 'u.id', '=', 'b.user_id')->where('b.thread_id', $thread->id)
                ->where('b.user_id', '<>', $request->user()->id)->orderBy('u.name')->pluck('u.name')->all();
            $data['title'] = PrivateChat::title($thread->subject, $data['others']);
            $data['reservation'] = $thread->reservation_id ? DB::table('reservations_reservations')->where('id', $thread->reservation_id)->first(['id', 'starts_at']) : null;
        }

        return view('chat.index', $data);
    }
}
