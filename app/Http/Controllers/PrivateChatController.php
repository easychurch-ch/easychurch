<?php

namespace App\Http\Controllers;

use App\Support\PrivateChat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Private Unterhaltungen im Austausch («Privat»): nur Beteiligte, auch Besucher ohne Recht chat.use.
 * Neue Unterhaltungen entstehen über Rückfragen (z. B. Reservationen → Couvert), nicht frei.
 */
class PrivateChatController extends Controller
{
    public function index(Request $request): RedirectResponse|View
    {
        $threads = PrivateChat::threadsFor($request->user());
        $first = $threads->firstWhere('unread', true) ?? $threads->first();

        return $first ? redirect()->route('chat.private.show', $first->id) : $this->render($request, null, $threads);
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

    private function render(Request $request, ?object $thread, $threads): View
    {
        $canChat = Gate::allows('chat.use');
        $data = [
            'channels' => $canChat ? DB::table('chat_channels')->orderBy('sort_order')->orderBy('name')->get() : collect(),
            'channel' => null, 'private' => $thread, 'privateThreads' => $threads, 'manage' => Gate::allows('chat.manage'), 'messages' => [], 'canChat' => $canChat,
        ];
        if ($thread) {
            $data['messages'] = PrivateChat::messages($thread->id, $request->user()->id);
            $data['others'] = DB::table('chat_private_members as b')->join('users as u', 'u.id', '=', 'b.user_id')->where('b.thread_id', $thread->id)
                ->where('b.user_id', '<>', $request->user()->id)->orderBy('u.name')->pluck('u.name')->all();
            $data['reservation'] = $thread->reservation_id ? DB::table('reservations_reservations')->where('id', $thread->reservation_id)->first(['id', 'starts_at']) : null;
        }

        return view('chat.index', $data);
    }
}
