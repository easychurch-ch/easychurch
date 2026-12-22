@extends('layouts.app')

@section('title', 'Austausch')

@section('content')
    <div class="page-head">
        <div>
            <h1>Austausch</h1>
            <p class="muted">Kanäle für Rückmeldungen, Ideen und Hilfe. Mit @ erwähnst du eine Person. Unter «Privat» schreibst du einzelnen oder mehreren Personen direkt.</p>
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
                @forelse ($privateThreads as $t)
                    <a class="chat-channel chat-private{{ $t->unread ? ' unread' : '' }}{{ $t->status === 'done' ? ' done' : '' }}{{ ! empty($private) && $private->id === $t->id ? ' active' : '' }}" href="{{ route('chat.private.show', $t->id) }}">
                        @if ($t->partner)
                            <span class="chat-partner">{{ \App\Support\Avatar::html($t->partner, $t->title, 24) }}{{ $t->title }}</span>
                        @else
                            <span>{{ $t->title }}<small>{{ $t->status === 'done' ? '✓ erledigt · ' : '' }}{{ $t->subject === '' ? (count($t->with) + 1).' Personen' : 'mit '.(implode(', ', $t->with) ?: 'niemandem') }}</small></span>
                        @endif
                        @if ($t->unread)<span class="dot" title="Neue Nachrichten"></span>@endif
                    </a>
                @empty
                    <p class="muted small">{{ ($canStart ?? false) ? 'Noch keine privaten Chats.' : 'Noch keine privaten Unterhaltungen. Eine Rückfrage startest du zum Beispiel bei einer Reservation mit dem Couvert.' }}</p>
                @endforelse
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
                    </div>
                    @if ($private->subject !== '')   {{-- «Erledigt» passt zu einer Frage oder einem Thema, nicht zum laufenden Chat mit Personen --}}
                    <form method="post" action="{{ route('chat.private.status', $private->id) }}">
                        @csrf @method('put')
                        @if ($private->status === 'open')
                            <input type="hidden" name="status" value="done"><button class="btn btn-light btn-sm">{!! \App\Support\Icon::svg('check', 14) !!}Erledigt</button>
                        @else
                            <input type="hidden" name="status" value="open"><button class="btn btn-light btn-sm">Wieder öffnen</button>
                        @endif
                    </form>
                    @endif
                </header>
                @include('chat._chat', ['chatPost' => route('chat.private.post', $private->id), 'chatPoll' => route('chat.private.messages', $private->id), 'chatPlaceholder' => 'Nachricht schreiben (Enter sendet, Umschalt+Enter macht eine neue Zeile)', 'chatMentions' => false])
            @elseif (! ($canChat ?? true))
                <div class="pad"><p class="muted">Hier erscheinen Rückfragen, die du gestellt oder bekommen hast.</p></div>
            @elseif ($privateHome ?? false)
                <div class="pad"><p class="muted">Du hast noch keine privaten Chats.</p>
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
