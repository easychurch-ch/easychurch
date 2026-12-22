<?php

namespace App\Http\Controllers;

use App\Support\Audit;
use App\Support\ChatAccess;
use App\Support\ChatLists;
use App\Support\ChatRefs;
use App\Support\ChatText;
use App\Support\TicketNumber;
use App\Support\Lists\ListQuery;
use App\Support\Lists\ListState;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Chat-Kanäle mit Struktur: Ideen (Daumen hoch/runter, Kommentare, Status vom Administrator mit Tooltip-Kommentar) und
 * Support-Tickets (Kategorien mit Moderator-Gruppe, Board und Liste). Erwähnungen (@Name) wie überall im Chat.
 */
class ChatItemController extends Controller
{
    public const IDEA_STATUS = ['acknowledged' => 'Erkannt', 'planned' => 'Eingeplant', 'done' => 'Umgesetzt', 'rejected' => 'Abgelehnt'];

    public const TICKET_STATUS = ['open' => 'Offen', 'in_progress' => 'In Arbeit', 'waiting' => 'Rückfrage', 'done' => 'Erledigt'];

    /** Daten für die Kanalseite (Ideen oder Ticket-Board). */
    public function viewData(object $channel, Request $request): array
    {
        $user = $request->user();
        if ($channel->type === 'ideas') {
            return ['ideas' => $this->ideas($channel, $user, $request->query('sort') === 'new' ? 'new' : 'top'), 'sort' => $request->query('sort') === 'new' ? 'new' : 'top', 'ideaStatus' => self::IDEA_STATUS];
        }
        $categories = DB::table('chat_categories as c')->leftJoin('people_groups as g', 'g.id', '=', 'c.moderator_group_id')->where('c.channel_id', $channel->id)->orderBy('c.sort_order')->orderBy('c.name')->get(['c.*', 'g.name as group_name']);
        $q = $this->ticketQuery($channel->id, $user);
        $tickets = $q->orderByDesc('m.created_at')->get(['m.id', 'm.number', 'm.title', 'm.status', 'm.created_at', 'm.user_id', 'm.category_id', 'u.name as author', 'c.name as category',
            DB::raw('(select count(*) from chat_messages k where k.parent_id = m.id) as comments')])->groupBy('status');

        return [
            'tickets' => $tickets, 'ticketStatus' => self::TICKET_STATUS, 'categories' => $categories,
            'moderated' => ChatAccess::manager($user) ? $categories->pluck('id')->all() : ChatAccess::moderatedCategories($user),
        ];
    }

    public function store(Request $request, string $slug): RedirectResponse
    {
        Gate::authorize('chat.use');
        ChatController::refuseImpersonation();
        $channel = DB::table('chat_channels')->where('slug', $slug)->whereIn('type', ['ideas', 'tickets'])->first() ?? abort(404);
        $rules = ['title' => ['required', 'string', 'max:150'], 'mentions' => ['nullable', 'array', 'max:20'], 'mentions.*' => ['integer'], 'refs' => ['nullable', 'array', 'max:20'], 'refs.*' => ['string', 'max:60']];
        $rules['body'] = $channel->type === 'tickets' ? ['required', 'string', 'max:4000'] : ['nullable', 'string', 'max:4000'];
        if ($channel->type === 'tickets') {
            $rules['category_id'] = ['required', 'string'];
        }
        $data = $request->validate($rules);
        $category = null;
        if ($channel->type === 'tickets') {
            $category = DB::table('chat_categories')->where('id', $data['category_id'])->where('channel_id', $channel->id)->value('id') ?? abort(422, 'Kategorie unbekannt.');
        }
        $id = (string) Str::uuid7();
        $number = $channel->type === 'tickets' ? TicketNumber::next((int) now()->format('Y')) : null;
        DB::table('chat_messages')->insert([
            'id' => $id, 'number' => $number, 'channel_id' => $channel->id, 'user_id' => $request->user()->id, 'title' => trim($data['title']), 'body' => trim((string) ($data['body'] ?? '')),
            'refs' => ChatRefs::encode(ChatRefs::clean($request->user(), (string) ($data['body'] ?? ''), $data['refs'] ?? [])),
            'status' => $channel->type === 'tickets' ? 'open' : null, 'category_id' => $category, 'created_at' => now(), 'updated_at' => now(),
        ]);
        ChatText::saveMentions($id, (string) ($data['body'] ?? '').' '.$data['title'], $data['mentions'] ?? []);

        return $channel->type === 'tickets' ? redirect()->route('chat.items.show', $id)->with('status', "Ticket #{$number} eröffnet.") : redirect()->to(route('chat.show', $slug).'?sort=new#i-'.$id)->with('status', 'Idee gespeichert.');
    }

    /** Ticket mit Verlauf. */
    public function show(Request $request, string $id): View
    {
        Gate::authorize('chat.use');
        $t = DB::table('chat_messages as m')->join('chat_channels as ch', 'ch.id', '=', 'm.channel_id')->leftJoin('users as u', 'u.id', '=', 'm.user_id')->leftJoin('chat_categories as c', 'c.id', '=', 'm.category_id')
            ->where('m.id', $id)->where('ch.type', 'tickets')->whereNull('m.parent_id')->first(['m.*', 'u.name as author', 'c.name as category', 'ch.slug', 'ch.name as channel_name']) ?? abort(404);
        abort_unless(ChatAccess::canSeeTicket($request->user(), $t), 403);

        return view('chat.ticket', [
            't' => $t, 'comments' => $this->comments($id), 'ticketStatus' => self::TICKET_STATUS, 'mentions' => ChatText::names($id), 'links' => ChatRefs::links($request->user(), [$id => $t->refs])[$id] ?? [],
            'canModerate' => ChatAccess::moderates($request->user(), $t->category_id),
            'categories' => DB::table('chat_categories')->where('channel_id', $t->channel_id)->orderBy('sort_order')->get(['id', 'name']),
            'statusBy' => $t->status_by ? DB::table('users')->where('id', $t->status_by)->value('name') : null,
        ]);
    }

    /** Ticket-Liste mit Filtern und Sortierung (Standard aller Listen). */
    public function list(Request $request, string $slug): View
    {
        Gate::authorize('chat.use');
        $channel = DB::table('chat_channels')->where('slug', $slug)->where('type', 'tickets')->first() ?? abort(404);
        $list = new ListQuery(ChatLists::tickets($channel->id), ListState::fromRequest($request, ChatLists::tickets($channel->id)), $request->user());

        return view('chat.tickets-list', ['channel' => $channel, 'list' => $list, 'result' => $list->page(), 'action' => route('chat.tickets.list', $slug)]);
    }

    public function comment(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('chat.use');
        ChatController::refuseImpersonation();
        $item = $this->item($id, $request);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000'], 'mentions' => ['nullable', 'array', 'max:20'], 'mentions.*' => ['integer'], 'refs' => ['nullable', 'array', 'max:20'], 'refs.*' => ['string', 'max:60']]);
        $cid = (string) Str::uuid7();
        DB::table('chat_messages')->insert(['id' => $cid, 'channel_id' => $item->channel_id, 'parent_id' => $id, 'user_id' => $request->user()->id, 'body' => trim($data['body']), 'refs' => ChatRefs::encode(ChatRefs::clean($request->user(), $data['body'], $data['refs'] ?? [])), 'created_at' => now(), 'updated_at' => now()]);
        ChatText::saveMentions($cid, $data['body'], $data['mentions'] ?? []);
        DB::table('chat_messages')->where('id', $id)->update(['updated_at' => now()]);

        return $item->type === 'tickets' ? redirect()->route('chat.items.show', $id)->withFragment('c-'.$cid) : redirect()->to(route('chat.show', $item->slug).'#i-'.$id);
    }

    public function vote(Request $request, string $id): RedirectResponse|JsonResponse
    {
        Gate::authorize('chat.use');
        ChatController::refuseImpersonation();
        $item = $this->item($id, $request);
        abort_unless($item->type === 'ideas' && $item->parent_id === null, 404);
        $value = (int) $request->validate(['value' => ['required', 'in:1,-1']])['value'];
        $me = $request->user()->id;
        $current = DB::table('chat_votes')->where(['message_id' => $id, 'user_id' => $me])->value('value');
        if ($current !== null && (int) $current === $value) {
            DB::table('chat_votes')->where(['message_id' => $id, 'user_id' => $me])->delete();   // gleiche Stimme noch einmal = zurücknehmen
        } else {
            DB::table('chat_votes')->updateOrInsert(['message_id' => $id, 'user_id' => $me], ['value' => $value, 'created_at' => now(), 'updated_at' => now()]);
        }
        $sort = $request->query('sort') === 'new' ? '?sort=new' : '';

        return $request->wantsJson() ? response()->json($this->score($id, $me)) : redirect()->to(route('chat.show', $item->slug).$sort.'#i-'.$id);
    }

    /** Idee: Status setzen (Administrator). Ticket: Status und Kategorie (Moderatoren). */
    public function status(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('chat.use');
        ChatController::refuseImpersonation();
        $item = $this->item($id, $request);
        abort_unless($item->parent_id === null, 404);
        if ($item->type === 'ideas') {
            abort_unless(ChatAccess::manager($request->user()), 403);
            $data = $request->validate(['status' => ['nullable', 'in:'.implode(',', array_keys(self::IDEA_STATUS))], 'status_note' => ['nullable', 'string', 'max:255']]);
            $new = ($data['status'] ?? null) ?: null;
            $update = ['status' => $new, 'status_note' => $new ? (($data['status_note'] ?? null) ?: null) : null, 'status_by' => $new ? $request->user()->id : null, 'status_at' => $new ? now() : null];
        } else {
            abort_unless(ChatAccess::moderates($request->user(), $item->category_id), 403);
            $data = $request->validate(['status' => ['required', 'in:'.implode(',', array_keys(self::TICKET_STATUS))], 'status_note' => ['nullable', 'string', 'max:255'], 'category_id' => ['nullable', 'string']]);
            $new = $data['status'];
            $update = ['status' => $new, 'status_note' => ($data['status_note'] ?? null) ?: null, 'status_by' => $request->user()->id, 'status_at' => now()];
            if (! empty($data['category_id']) && $data['category_id'] !== $item->category_id) {
                abort_unless(DB::table('chat_categories')->where('id', $data['category_id'])->where('channel_id', $item->channel_id)->exists(), 422);
                abort_unless(ChatAccess::manager($request->user()) || in_array($data['category_id'], ChatAccess::moderatedCategories($request->user()), true), 403);
                $update['category_id'] = $data['category_id'];
            }
        }
        if ($item->status !== $new) {
            Audit::log('chat_'.($item->type === 'ideas' ? 'idea' : 'ticket'), $id, 'status_changed', ['status' => ['from' => $item->status, 'to' => $new]]);
        }
        DB::table('chat_messages')->where('id', $id)->update($update + ['updated_at' => now()]);

        return $item->type === 'tickets' ? redirect()->route('chat.items.show', $id)->with('status', 'Gespeichert.') : redirect()->to(route('chat.show', $item->slug).'#i-'.$id);
    }

    /** Board: Karte in eine andere Spalte ziehen (nur Moderatoren, JSON). */
    public function move(Request $request, string $id): JsonResponse
    {
        Gate::authorize('chat.use');
        ChatController::refuseImpersonation();
        $item = $this->item($id, $request);
        abort_unless($item->type === 'tickets' && ChatAccess::moderates($request->user(), $item->category_id), 403);
        $status = $request->validate(['status' => ['required', 'in:'.implode(',', array_keys(self::TICKET_STATUS))]])['status'];
        if ($item->status !== $status) {
            Audit::log('chat_ticket', $id, 'status_changed', ['status' => ['from' => $item->status, 'to' => $status]]);
            DB::table('chat_messages')->where('id', $id)->update(['status' => $status, 'status_by' => $request->user()->id, 'status_at' => now(), 'updated_at' => now()]);
        }

        return response()->json(['ok' => true]);
    }

    /** Administration: Kanäle, bei Ticket-Kanälen mit Kategorien und Moderatoren. */
    public function categories(): View
    {
        Gate::authorize('chat.manage');
        $channels = DB::table('chat_channels')->orderBy('sort_order')->orderBy('name')->get();

        return view('admin.support', [
            'channels' => $channels,
            'types' => ChatController::TYPES,
            'categories' => DB::table('chat_categories')->orderBy('sort_order')->orderBy('name')->get()->groupBy('channel_id'),
            'groups' => DB::table('people_groups')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function storeCategory(Request $request, string $slug): RedirectResponse
    {
        Gate::authorize('chat.manage');
        $channel = DB::table('chat_channels')->where('slug', $slug)->where('type', 'tickets')->first() ?? abort(404);
        $data = $request->validate(['name' => ['required', 'string', 'max:80'], 'moderator_group_id' => ['nullable', 'exists:people_groups,id']]);
        $id = (string) Str::uuid7();
        DB::table('chat_categories')->insert(['id' => $id, 'channel_id' => $channel->id, 'name' => $data['name'], 'moderator_group_id' => ($data['moderator_group_id'] ?? null) ?: null,
            'sort_order' => (int) DB::table('chat_categories')->where('channel_id', $channel->id)->max('sort_order') + 1, 'created_at' => now(), 'updated_at' => now()]);
        Audit::log('chat_category', $id, 'created', ['name' => ['from' => null, 'to' => $data['name']]]);

        return redirect()->route('admin.support')->with('status', 'Kategorie «'.$data['name'].'» angelegt.');
    }

    public function updateCategory(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('chat.manage');
        $c = DB::table('chat_categories as c')->join('chat_channels as ch', 'ch.id', '=', 'c.channel_id')->where('c.id', $id)->first(['c.*', 'ch.slug']) ?? abort(404);
        $data = $request->validate(['name' => ['required', 'string', 'max:80'], 'moderator_group_id' => ['nullable', 'exists:people_groups,id']]);
        DB::table('chat_categories')->where('id', $id)->update(['name' => $data['name'], 'moderator_group_id' => ($data['moderator_group_id'] ?? null) ?: null, 'updated_at' => now()]);
        Audit::log('chat_category', $id, 'updated', ['name' => ['from' => $c->name, 'to' => $data['name']], 'moderator_group_id' => ['from' => $c->moderator_group_id, 'to' => ($data['moderator_group_id'] ?? null) ?: null]]);

        return redirect()->route('admin.support')->with('status', 'Kategorie gespeichert.');
    }

    public function destroyCategory(string $id): RedirectResponse
    {
        Gate::authorize('chat.manage');
        $c = DB::table('chat_categories as c')->join('chat_channels as ch', 'ch.id', '=', 'c.channel_id')->where('c.id', $id)->first(['c.*', 'ch.slug']) ?? abort(404);
        if ($c->is_default) {
            return redirect()->route('admin.support')->with('error', 'Die Standardkategorie bleibt.');
        }
        $default = DB::table('chat_categories')->where('channel_id', $c->channel_id)->where('is_default', true)->value('id');
        DB::table('chat_messages')->where('category_id', $id)->update(['category_id' => $default]);   // Tickets wandern in die Standardkategorie
        DB::table('chat_categories')->where('id', $id)->delete();
        Audit::log('chat_category', $id, 'deleted', ['name' => ['from' => $c->name, 'to' => null]]);

        return redirect()->route('admin.support')->with('status', 'Kategorie «'.$c->name.'» gelöscht, ihre Tickets liegen jetzt in der Standardkategorie.');
    }

    /** @return object{id: string, channel_id: string, parent_id: ?string, status: ?string, category_id: ?string, user_id: int, type: string, slug: string} */
    private function item(string $id, Request $request): object
    {
        $item = DB::table('chat_messages as m')->join('chat_channels as ch', 'ch.id', '=', 'm.channel_id')->where('m.id', $id)->first(['m.*', 'ch.type', 'ch.slug']) ?? abort(404);
        abort_unless(in_array($item->type, ['ideas', 'tickets'], true), 404);
        if ($item->type === 'tickets') {
            $root = $item->parent_id ? DB::table('chat_messages')->where('id', $item->parent_id)->first() : $item;
            abort_unless($root && ChatAccess::canSeeTicket($request->user(), $root), 403);
        }

        return $item;
    }

    private function ticketQuery(string $channelId, $user)
    {
        $q = DB::table('chat_messages as m')->leftJoin('users as u', 'u.id', '=', 'm.user_id')->leftJoin('chat_categories as c', 'c.id', '=', 'm.category_id')
            ->where('m.channel_id', $channelId)->whereNull('m.parent_id')->whereNotNull('m.title');
        ChatAccess::visibleTickets($q, $user);

        return $q;
    }

    /** @return array{up: int, down: int, mine: int} */
    private function score(string $id, int $me): array
    {
        $v = DB::table('chat_votes')->where('message_id', $id);

        return ['up' => (clone $v)->where('value', 1)->count(), 'down' => (clone $v)->where('value', -1)->count(), 'mine' => (int) (clone $v)->where('user_id', $me)->value('value')];
    }

    /** Ideen mit Stimmen, Kommentaren und Erwähnungen. @return list<array<string, mixed>> */
    private function ideas(object $channel, $user, string $sort): array
    {
        $rows = DB::table('chat_messages as m')->leftJoin('users as u', 'u.id', '=', 'm.user_id')->leftJoin('users as s', 's.id', '=', 'm.status_by')
            ->where('m.channel_id', $channel->id)->whereNull('m.parent_id')->whereNotNull('m.title')
            ->selectRaw('m.id, m.title, m.body, m.refs, m.status, m.status_note, m.status_at, m.created_at, m.user_id, u.name as author, s.name as status_by_name,
                (select count(*) from chat_votes v where v.message_id = m.id and v.value = 1) as up,
                (select count(*) from chat_votes v where v.message_id = m.id and v.value = -1) as down,
                (select v.value from chat_votes v where v.message_id = m.id and v.user_id = ?) as mine', [$user->id])
            ->when($sort === 'new', fn ($q) => $q->orderByDesc('m.created_at'), fn ($q) => $q->orderByRaw('(up - down) desc')->orderByDesc('m.created_at'))->get();
        $comments = DB::table('chat_messages as m')->leftJoin('users as u', 'u.id', '=', 'm.user_id')->whereIn('m.parent_id', $rows->pluck('id'))->orderBy('m.created_at')->get(['m.id', 'm.parent_id', 'm.body', 'm.refs', 'm.user_id', 'm.created_at', 'u.name as author'])->groupBy('parent_id');
        $names = DB::table('chat_mentions as c')->join('users as u', 'u.id', '=', 'c.user_id')->whereIn('c.message_id', $rows->pluck('id')->merge($comments->flatten()->pluck('id')))->get(['c.message_id', 'u.name'])->groupBy('message_id');
        $links = ChatRefs::links($user, $rows->concat($comments->flatten())->pluck('refs', 'id'));

        return $rows->map(fn ($r) => (array) $r + [
            'mentions' => ($names[$r->id] ?? collect())->pluck('name')->all(), 'links' => $links[$r->id] ?? [],
            'comments' => ($comments[$r->id] ?? collect())->map(fn ($c) => (array) $c + ['links' => $links[$c->id] ?? [], 'mentions' => ($names[$c->id] ?? collect())->pluck('name')->all(), 'can_delete' => (int) $c->user_id === (int) $user->id || ChatAccess::manager($user)])->all(),
            'can_delete' => (int) $r->user_id === (int) $user->id || ChatAccess::manager($user),
        ])->all();
    }

    /** @return list<array<string, mixed>> */
    private function comments(string $id): array
    {
        $user = auth()->user();
        $rows = DB::table('chat_messages as m')->leftJoin('users as u', 'u.id', '=', 'm.user_id')->where('m.parent_id', $id)->orderBy('m.created_at')->get(['m.id', 'm.body', 'm.refs', 'm.user_id', 'm.created_at', 'u.name as author']);
        $links = ChatRefs::links($user, $rows->pluck('refs', 'id'));
        $names = DB::table('chat_mentions as c')->join('users as u', 'u.id', '=', 'c.user_id')->whereIn('c.message_id', $rows->pluck('id'))->get(['c.message_id', 'u.name'])->groupBy('message_id');

        return $rows->map(fn ($c) => (array) $c + ['links' => $links[$c->id] ?? [], 'mentions' => ($names[$c->id] ?? collect())->pluck('name')->all(), 'can_delete' => (int) $c->user_id === (int) $user->id || ChatAccess::manager($user)])->all();
    }
}
