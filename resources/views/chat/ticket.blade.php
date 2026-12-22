@extends('layouts.app')

@section('title', '#'.$t->number.' '.$t->title)

@section('content')
    @php use App\Support\ChatText; @endphp
    <a class="back" href="{{ route('chat.show', $t->slug) }}">← {{ $t->channel_name }}</a>
    <div class="page-head">
        <div>
            <h1><span class="ticket-no">#{{ $t->number }}</span> {{ $t->title }}</h1>
            <p class="muted">{{ \App\Support\Avatar::html($t->user_id, $t->author ?: '?', 22, 'av-cell') }}{{ $t->category }} · eröffnet von {{ $t->author ?: 'Gelöschtes Konto' }} am {{ dt($t->created_at)->format('d.m.Y H:i') }}</p>
        </div>
        <span class="idea-status ticket-{{ $t->status }}" @if ($t->status_note) title="{{ $t->status_note }}" @endif>{{ $ticketStatus[$t->status] ?? $t->status }}@if ($t->status_note) <span aria-hidden="true">ⓘ</span>@endif</span>
    </div>

    <section class="card pad">
        <div class="chat-text">{!! ChatText::html($t->body, $mentions, $links) !!}</div>
    </section>

    @if ($canModerate)
        <section class="card pad" style="margin-top:12px">
            <form method="post" action="{{ route('chat.items.status', $t->id) }}" class="idea-status-form">
                @csrf @method('PUT')
                <select name="status" aria-label="Status">@foreach ($ticketStatus as $k => $label)<option value="{{ $k }}" @selected($t->status === $k)>{{ $label }}</option>@endforeach</select>
                <select name="category_id" aria-label="Kategorie">@foreach ($categories as $c)<option value="{{ $c->id }}" @selected($t->category_id === $c->id)>{{ $c->name }}</option>@endforeach</select>
                <input type="text" name="status_note" maxlength="255" value="{{ $t->status_note }}" placeholder="Kommentar zum Status (erscheint als Tooltip)">
                <button class="btn btn-dark">Speichern</button>
            </form>
            @if ($statusBy)<div class="muted small" style="margin-top:6px">Zuletzt geändert von {{ $statusBy }} am {{ dt($t->status_at)->format('d.m.Y H:i') }}</div>@endif
        </section>
    @endif

    <section class="card pad" style="margin-top:12px">
        <h2 class="chat-h">Verlauf</h2>
        @forelse ($comments as $c)
            <div class="idea-comment" id="c-{{ $c['id'] }}" style="font-size:inherit">
                {{ \App\Support\Avatar::html($c['user_id'], $c['author'] ?: '?', 26, 'av-cell') }}<b>{{ $c['author'] ?: 'Gelöschtes Konto' }}</b> <span class="muted small">{{ dt($c['created_at'])->format('d.m.Y H:i') }}</span>
                @if ($c['can_delete'])
                    <form method="post" action="{{ route('chat.messages.destroy', $c['id']) }}" class="inline" onsubmit="return confirm('Diesen Kommentar löschen?')">@csrf @method('DELETE') <button class="chat-del" title="Kommentar löschen" style="opacity:1">×</button></form>
                @endif
                <div class="chat-text">{!! ChatText::html($c['body'], $c['mentions'], $c['links']) !!}</div>
            </div>
        @empty
            <p class="muted small">Noch keine Kommentare.</p>
        @endforelse
        <form method="post" action="{{ route('chat.items.comment', $t->id) }}" class="idea-comment-form">
            @csrf
            <span class="chat-input"><textarea name="body" rows="3" maxlength="2000" required data-mention placeholder="Kommentar schreiben (mit @ erwähnst du eine Person, mit # verlinkst du Gruppen und Räume)"></textarea></span>
            <button class="btn btn-dark">Senden</button>
        </form>
    </section>
    @include('chat._mentions')
@endsection
