<?php

namespace App\Support;

use App\Support\Lists\Column;
use App\Support\Lists\ListDefinition;
use Illuminate\Support\Facades\DB;

/** Liste der Support-Tickets (Standard aller Listen: Suche, Filter, Sortierung, Spalten, Ansichten). Jede Person sieht nur, was sie sehen darf. */
class ChatLists
{
    public static function tickets(string $channelId): ListDefinition
    {
        $categories = DB::table('chat_categories')->where('channel_id', $channelId)->orderBy('sort_order')->orderBy('name')->pluck('name')->all();

        return new ListDefinition(
            id: 'chat.tickets',
            permission: ['chat.use'],
            source: fn () => DB::table('chat_messages as m')->leftJoin('users as u', 'u.id', '=', 'm.user_id')->leftJoin('chat_categories as c', 'c.id', '=', 'm.category_id'),
            idSql: 'm.id',
            defaultSort: 'created',
            defaultDir: 'desc',
            base: function ($q) use ($channelId) {
                $q->where('m.channel_id', $channelId)->whereNull('m.parent_id')->whereNotNull('m.title');
                ChatAccess::visibleTickets($q, auth()->user());
            },
            search: fn ($q, $t) => $q->where(fn ($w) => $w->where('m.title', 'like', "%{$t}%")->orWhere('m.body', 'like', "%{$t}%")->orWhere('u.name', 'like', "%{$t}%")->orWhere('m.number', 'like', '%'.ltrim($t, '#').'%')),
            rowUrl: fn ($row) => route('chat.items.show', $row->__id),
            columns: [
                new Column('number', 'chat.columns.number', 'text', "concat('#', m.number)"),
                new Column('title', 'chat.columns.title', 'text', 'm.title'),
                new Column('status', 'chat.columns.status', 'select', 'm.status', ['values' => array_keys(\App\Http\Controllers\ChatItemController::TICKET_STATUS), 'labelPrefix' => 'chat.ticket.status']),
                new Column('category', 'Kategorie', 'select', 'c.name', ['values' => $categories, 'labelPrefix' => ''], raw: true),
                new Column('author', 'chat.columns.author', 'text', 'u.name'),
                new Column('comments', 'chat.columns.comments', 'number', '(select count(*) from chat_messages k where k.parent_id = m.id)'),
                new Column('created', 'chat.columns.created', 'timestamp', 'm.created_at'),
                new Column('updated', 'chat.columns.updated', 'timestamp', 'm.updated_at', defaultVisible: false),
            ],
        );
    }
}
