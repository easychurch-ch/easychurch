<?php

namespace App\Http\Controllers;

use App\Support\Audit;
use App\Support\ChatAccess;
use App\Support\ChatRefs;
use App\Support\ChatText;
use App\Support\Impersonation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Chat mit Kanälen (wie Microsoft Teams). Lesen und Schreiben: Recht chat.use. Kanäle einrichten und fremde Beiträge löschen:
 * chat.manage (standardmässig nur der Administrator). Kanaltypen: chat (Unterhaltung, aktualisiert sich alle paar Sekunden),
 * ideas und tickets (siehe ChatItemController). In allen Typen kann man Personen mit @Name erwähnen.
 */
class ChatController extends Controller
{
    public const TYPES = ['chat' => 'Unterhaltung', 'ideas' => 'Ideen (Abstimmen, Kommentieren)', 'tickets' => 'Support-Tickets'];

    private const LIMIT = 200;

    /** Adressen, die kein Kanal haben darf (Routen unter /chat). */
    private const RESERVED = ['mentions', 'refs', 'channels', 'messages', 'items', 'categories', 'privat'];

    public function index(): RedirectResponse|View
    {
        if (! Gate::allows('chat.use')) {
            return redirect()->route('chat.private.index');   // Besucher: nur ihre privaten Unterhaltungen
        }
        $first = DB::table('chat_channels')->orderBy('sort_order')->orderBy('name')->first();

        return $first ? redirect()->route('chat.show', $first->slug) : $this->render(null);
    }

    public function show(Request $request, string $slug): View
    {
        Gate::authorize('chat.use');

        return $this->render(DB::table('chat_channels')->where('slug', $slug)->first() ?? abort(404), $request);
    }

    /** Beiträge als JSON (für die laufende Aktualisierung). */
    public function messages(string $slug): JsonResponse
    {
        Gate::authorize('chat.use');
        $channel = DB::table('chat_channels')->where('slug', $slug)->where('type', 'chat')->first() ?? abort(404);

        return response()->json(['messages' => $this->load($channel->id)]);
    }

    /** Personen für @-Erwähnungen: Name beginnt oder enthält den Suchtext; keine Besucher, keine gesperrten Konten. */
    public function mentions(Request $request): JsonResponse
    {
        Gate::authorize('chat.use');
        $q = trim((string) $request->query('q', ''));
        $rows = DB::table('users')->whereNull('locked_at')->where(fn ($w) => $w->where('level', '<>', 'visitor')->orWhere('tier', 'admin'))
            ->when($q !== '', fn ($w) => $w->where('name', 'like', '%'.str_replace(['%', '_'], ['\\%', '\\_'], $q).'%'))
            ->orderByRaw('name like ? desc', [str_replace(['%', '_'], ['\\%', '\\_'], $q).'%'])->orderBy('name')->limit(8)->get(['id', 'name'])
            ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'avatar' => (string) \App\Support\Avatar::html($u->id, $u->name, 22)]);

        return response()->json($rows);
    }

    /** Teams, Gruppen, Räume und Material für Verweise mit # (nur was die Person selbst sieht). */
    public function refs(Request $request): JsonResponse
    {
        Gate::authorize('chat.use');

        return response()->json(ChatRefs::search($request->user(), trim((string) $request->query('q', ''))));
    }

    public function post(Request $request, string $slug): RedirectResponse|JsonResponse
    {
        Gate::authorize('chat.use');
        self::refuseImpersonation();
        $channel = DB::table('chat_channels')->where('slug', $slug)->where('type', 'chat')->first() ?? abort(404);
        $data = $request->validate(['body' => ['required', 'string', 'max:4000'], 'mentions' => ['nullable', 'array', 'max:20'], 'mentions.*' => ['integer'], 'refs' => ['nullable', 'array', 'max:20'], 'refs.*' => ['string', 'max:60']]);
        $body = trim($data['body']);
        if ($body === '') {
            abort(422, 'Der Beitrag ist leer.');
        }
        $id = (string) Str::uuid7();
        DB::table('chat_messages')->insert(['id' => $id, 'channel_id' => $channel->id, 'user_id' => $request->user()->id, 'body' => $body, 'refs' => ChatRefs::encode(ChatRefs::clean($request->user(), $body, $data['refs'] ?? [])), 'created_at' => now(), 'updated_at' => now()]);
        ChatText::saveMentions($id, $body, $data['mentions'] ?? []);

        return $request->wantsJson() ? response()->json(['messages' => $this->load($channel->id)]) : redirect()->route('chat.show', $slug);
    }

    public function destroyMessage(Request $request, string $id): RedirectResponse|JsonResponse
    {
        Gate::authorize('chat.use');
        $m = DB::table('chat_messages as m')->join('chat_channels as c', 'c.id', '=', 'm.channel_id')->where('m.id', $id)->first(['m.id', 'm.user_id', 'm.parent_id', 'm.title', 'c.slug', 'c.name', 'c.type', 'c.id as channel_id']) ?? abort(404);
        $own = (int) $m->user_id === (int) $request->user()->id;
        if (! $own && ! Gate::allows('chat.manage')) {
            abort(403);
        }
        DB::table('chat_messages')->where('id', $id)->delete();   // Kommentare, Stimmen und Erwähnungen fallen mit
        if (! $own) {
            Audit::log('chat_message', $id, 'deleted', ['channel' => ['from' => $m->name, 'to' => null], 'author_id' => ['from' => $m->user_id, 'to' => null]]);
        }
        if ($request->wantsJson()) {
            return response()->json(['messages' => $this->load($m->channel_id)]);
        }
        $back = $m->parent_id ? route('chat.items.show', $m->parent_id) : route('chat.show', $m->slug);

        return redirect($m->parent_id && $m->type === 'ideas' ? route('chat.show', $m->slug).'#i-'.$m->parent_id : $back);
    }

    public function storeChannel(Request $request): RedirectResponse
    {
        Gate::authorize('chat.manage');
        $data = $request->validate(['name' => ['required', 'string', 'max:80'], 'description' => ['nullable', 'string', 'max:255'], 'type' => ['nullable', 'in:'.implode(',', array_keys(self::TYPES))]]);
        $type = $data['type'] ?? 'chat';
        $slug = $this->uniqueSlug($data['name']);
        $id = (string) Str::uuid7();
        DB::table('chat_channels')->insert([
            'id' => $id, 'name' => $data['name'], 'slug' => $slug, 'type' => $type, 'description' => ($data['description'] ?? null) ?: null,
            'sort_order' => (int) DB::table('chat_channels')->max('sort_order') + 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($type === 'tickets') {
            DB::table('chat_categories')->insert(['id' => (string) Str::uuid7(), 'channel_id' => $id, 'name' => 'easychurch', 'is_default' => true, 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
        Audit::log('chat_channel', $id, 'created', ['name' => ['from' => null, 'to' => $data['name']], 'type' => ['from' => null, 'to' => $type]]);

        return redirect()->route('admin.support')->with('status', 'Kanal «'.$data['name'].'» angelegt.');
    }

    public function updateChannel(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('chat.manage');
        $channel = DB::table('chat_channels')->where('id', $id)->first() ?? abort(404);
        $data = $request->validate(['name' => ['required', 'string', 'max:80'], 'description' => ['nullable', 'string', 'max:255']]);
        DB::table('chat_channels')->where('id', $id)->update(['name' => $data['name'], 'description' => ($data['description'] ?? null) ?: null, 'updated_at' => now()]);   // Adresse (slug) bleibt
        if ($channel->name !== $data['name']) {
            Audit::log('chat_channel', $id, 'renamed', ['name' => ['from' => $channel->name, 'to' => $data['name']]]);
        }

        return redirect()->route('admin.support')->with('status', 'Kanal gespeichert.');
    }

    public function destroyChannel(string $id): RedirectResponse
    {
        Gate::authorize('chat.manage');
        $channel = DB::table('chat_channels')->where('id', $id)->first() ?? abort(404);
        $count = DB::table('chat_messages')->where('channel_id', $id)->count();
        DB::table('chat_channels')->where('id', $id)->delete();   // Beiträge fallen mit (Fremdschlüssel)
        Audit::log('chat_channel', $id, 'deleted', ['name' => ['from' => $channel->name, 'to' => null], 'messages' => ['from' => $count, 'to' => 0]]);

        return redirect()->route('admin.support')->with('status', 'Kanal «'.$channel->name.'» mit '.$count.' Beiträgen gelöscht.');
    }

    /** Mit angenommener Identität schreibt, stimmt und kommentiert der Administrator nicht im Namen anderer. */
    public static function refuseImpersonation(): void
    {
        if (Impersonation::impersonatorId()) {
            abort(403, 'Mit angenommener Identität schreibst du nicht im Namen anderer.');
        }
    }

    private function render(?object $channel, ?Request $request = null): View
    {
        $channels = DB::table('chat_channels')->orderBy('sort_order')->orderBy('name')->get();
        $data = ['channels' => $channels, 'channel' => $channel, 'manage' => Gate::allows('chat.manage'), 'types' => self::TYPES, 'messages' => [], 'canChat' => true, 'canStart' => \App\Support\PrivateChat::canStart(auth()->user()),
            'private' => null, 'privateThreads' => \App\Support\PrivateChat::ready() ? \App\Support\PrivateChat::threadsFor(auth()->user()) : collect()];
        if ($channel && $channel->type === 'chat') {
            $data['messages'] = $this->load($channel->id);
        } elseif ($channel) {
            $data += app(ChatItemController::class)->viewData($channel, $request ?? request());
        }

        return view('chat.index', $data);
    }

    /** Die letzten Beiträge einer Unterhaltung, älteste zuerst. @return list<array<string, mixed>> */
    private function load(string $channelId): array
    {
        $me = (int) auth()->id();
        $manage = Gate::allows('chat.manage');
        $rows = DB::table('chat_messages as m')->leftJoin('users as u', 'u.id', '=', 'm.user_id')->where('m.channel_id', $channelId)->whereNull('m.parent_id')
            ->orderByDesc('m.created_at')->orderByDesc('m.id')->limit(self::LIMIT)->get(['m.id', 'm.body', 'm.refs', 'm.created_at', 'm.user_id', 'u.name']);
        $links = ChatRefs::links(auth()->user(), $rows->pluck('refs', 'id'));
        $mentions = DB::table('chat_mentions as c')->join('users as u', 'u.id', '=', 'c.user_id')->whereIn('c.message_id', $rows->pluck('id'))->get(['c.message_id', 'u.name'])->groupBy('message_id');

        return $rows->reverse()->values()->map(fn ($r) => [
            'id' => $r->id, 'name' => $r->name ?: 'Gelöschtes Konto', 'avatar' => (string) \App\Support\Avatar::html($r->user_id, $r->name ?: '?', 32), 'body' => $r->body, 'mine' => (int) $r->user_id === $me,
            'mentions' => ($mentions[$r->id] ?? collect())->pluck('name')->all(), 'links' => $links[$r->id] ?? [],
            'can_delete' => (int) $r->user_id === $me || $manage, 'time' => dt($r->created_at)->format('d.m.Y H:i'), 'day' => dt($r->created_at)->translatedFormat('l, j. F Y'),
        ])->all();
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'kanal';
        if (in_array($base, self::RESERVED, true)) {
            $base .= '-kanal';
        }
        $slug = $base;
        for ($i = 2; DB::table('chat_channels')->where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }
}
