@extends('layouts.app')

@section('title', 'Austausch')

@section('content')
    <div class="page-head">
        <div>
            <h1>Austausch</h1>
            <p class="muted">Kanäle für Rückmeldungen, Ideen und Hilfe. Mit @ erwähnst du eine Person, mit # verlinkst du Gruppen und Räume. Unter «Privat» schreibst du einzelnen oder mehreren Personen direkt.</p>
        </div>
    </div>

    <div class="chat">
        <aside class="chat-channels card pad" aria-label="Kanäle">
            @if ($canChat ?? true)
                <h2 class="chat-h">Kanäle</h2>
                @forelse ($channels as $c)
                    <a class="chat-channel{{ $channel && $channel->id === $c->id ? ' active' : '' }}" href="{{ route('chat.show', $c->slug) }}"><span class="chat-hash">{{ ['ideas' => '💡', 'tickets' => '🎫'][$c->type] ?? '#' }}</span> {{ $c->name }}</a>
                @empty
                    <p class="muted small">Noch keine Kanäle.</p>
                @endforelse
            @endif

            @if (\App\Support\PrivateChat::ready())
                <h2 class="chat-h{{ ($canChat ?? true) ? ' sep' : '' }}">Privat <x-help topic="chat-private" /></h2>
                @if ($canStart ?? false)
                    <a class="btn btn-light btn-sm chat-new-btn{{ ($composing ?? false) ? ' active' : '' }}" href="{{ route('chat.private.create') }}">{!! \App\Support\Icon::svg('plus', 14) !!}Neuer Chat</a>
                @endif
                @php [$archivedThreads, $activeThreads] = $privateThreads->partition(fn ($t) => $t->archived_at !== null); @endphp
                @forelse ($activeThreads as $t)
                    @include('chat._private_item')
                @empty
                    <p class="muted small">{{ $archivedThreads->isNotEmpty() ? 'Keine offenen Chats.' : (($canStart ?? false) ? 'Noch keine privaten Chats.' : 'Noch keine privaten Unterhaltungen. Eine Rückfrage startest du zum Beispiel bei einer Reservation mit dem Couvert.') }}</p>
                @endforelse
                @if ($archivedThreads->isNotEmpty())
                    <details class="chat-archive" @if (! empty($private) && $archived) open @endif>
                        <summary>Archiv ({{ $archivedThreads->count() }})</summary>
                        @foreach ($archivedThreads as $t)
                            @include('chat._private_item')
                        @endforeach
                    </details>
                @endif
            @endif

            @if ($errors->any())
                <div class="flash flash-err" role="alert">{{ $errors->first() }}</div>
            @endif
        </aside>

        <section class="chat-main card">
            @if ($composing ?? false)
                @include('chat._new')
            @elseif (! empty($private))
                <header class="chat-head">
                    <div>
                        <h2 class="chat-title"><span class="chat-hash">{!! \App\Support\Icon::svg('mail', 16) !!}</span> {{ $title }}</h2>
                        <div class="muted small">Privat mit {{ implode(', ', $others) ?: 'niemandem' }}@if ($reservation) · <a href="{{ route('reservations.index', ['view' => 'week', 'd' => substr($reservation->starts_at, 0, 10)]) }}">Reservation im Kalender</a>@endif</div>
                        <div class="muted small">Gestartet am {{ dt($private->created_at)->format('d.m.Y') }}</div>
                    </div>
                    <div class="chat-tools">
                        <button type="button" class="btn btn-light btn-sm" id="chat-rename-btn" aria-expanded="false" aria-controls="chat-rename">{!! \App\Support\Icon::svg('edit', 14) !!}Umbenennen</button>
                        <form method="post" action="{{ route('chat.private.archive', $private->id) }}">
                            @csrf @method('put')
                            <input type="hidden" name="archived" value="{{ $archived ? 0 : 1 }}"><button class="btn btn-light btn-sm">{!! \App\Support\Icon::svg('archive', 14) !!}{{ $archived ? 'Aus dem Archiv holen' : 'Archivieren' }}</button>
                        </form>
                    </div>
                </header>
                <form class="chat-rename" id="chat-rename" method="post" action="{{ route('chat.private.rename', $private->id) }}" hidden>
                    @csrf @method('put')
                    <label for="chat-name">Name des Chats</label>
                    <input type="text" name="subject" id="chat-name" maxlength="150" value="{{ $private->subject }}" placeholder="{{ $title }}">
                    <button class="btn btn-dark btn-sm">Speichern</button>
                    <button type="button" class="btn btn-light btn-sm" id="chat-rename-cancel">Abbrechen</button>
                    <span class="muted small">Der Name gilt für alle Beteiligten.</span>
                </form>
                <script>
                    (function () {
                        var f = document.getElementById('chat-rename'), b = document.getElementById('chat-rename-btn'), i = document.getElementById('chat-name');
                        function show(on) { f.hidden = !on; b.setAttribute('aria-expanded', on ? 'true' : 'false'); if (on) { i.focus(); i.select(); } else { b.focus(); } }
                        b.addEventListener('click', function () { show(f.hidden); });
                        document.getElementById('chat-rename-cancel').addEventListener('click', function () { show(false); });
                        i.addEventListener('keydown', function (e) { if (e.key === 'Escape') { show(false); } });
                    })();
                </script>
                @include('chat._chat', ['chatPost' => route('chat.private.post', $private->id), 'chatPoll' => route('chat.private.messages', $private->id), 'chatPlaceholder' => ($canStart ?? false) ? 'Nachricht schreiben (@ holt Personen dazu, # verlinkt Gruppen und Räume, Enter sendet)' : 'Nachricht schreiben (Enter sendet, Umschalt+Enter macht eine neue Zeile)', 'chatMentions' => route('chat.private.mentions', $private->id)])
            @elseif (! ($canChat ?? true))
                <div class="pad"><p class="muted">Hier erscheinen Rückfragen, die du gestellt oder bekommen hast.</p></div>
            @elseif ($privateHome ?? false)
                <div class="pad"><p class="muted">{{ $privateThreads->isEmpty() ? 'Du hast noch keine privaten Chats.' : 'Kein Chat ausgewählt. Deine archivierten Chats findest du links im Archiv.' }}</p>
                    @if ($canStart ?? false)<p><a class="btn btn-dark" href="{{ route('chat.private.create') }}">{!! \App\Support\Icon::svg('plus', 15) !!}Neuer Chat</a></p>@endif
                </div>
            @elseif ($channel)
                <header class="chat-head">
                    <div>
                        <h2 class="chat-title"><span class="chat-hash">{{ ['ideas' => '💡', 'tickets' => '🎫'][$channel->type] ?? '#' }}</span> {{ $channel->name }} <x-help :topic="['ideas' => 'chat-ideas', 'tickets' => 'chat-tickets'][$channel->type] ?? 'chat'" /></h2>
                        @if ($channel->description)<div class="muted small">{{ $channel->description }}</div>@endif
                    </div>
                </header>

                @if ($channel->type === 'ideas')
                    @include('chat._ideas')
                @elseif ($channel->type === 'tickets')
                    @include('chat._tickets')
                @else
                    @include('chat._chat')
                @endif
            @else
                <div class="pad"><p class="muted">Es gibt noch keinen Kanal.@if ($manage) <a href="{{ route('admin.support') }}">Kanal einrichten</a>@endif</p></div>
            @endif
        </section>
    </div>
@endsection
