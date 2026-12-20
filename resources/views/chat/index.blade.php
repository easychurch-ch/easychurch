@extends('layouts.app')

@section('title', 'Austausch')

@section('content')
    <div class="page-head">
        <div>
            <h1>Austausch</h1>
            <p class="muted">Kanäle für Rückmeldungen, Ideen und Hilfe. Mit @ erwähnst du eine Person.</p>
        </div>
    </div>

    <div class="chat">
        <aside class="chat-channels card pad" aria-label="Kanäle">
            <h2 class="chat-h">Kanäle</h2>
            @forelse ($channels as $c)
                <a class="chat-channel{{ $channel && $channel->id === $c->id ? ' active' : '' }}" href="{{ route('chat.show', $c->slug) }}"><span class="chat-hash">{{ ['ideas' => '💡', 'tickets' => '🎫'][$c->type] ?? '#' }}</span> {{ $c->name }}</a>
            @empty
                <p class="muted small">Noch keine Kanäle.</p>
            @endforelse

            @if ($errors->any())
                <div class="flash flash-err" role="alert">{{ $errors->first() }}</div>
            @endif
        </aside>

        <section class="chat-main card">
            @if ($channel)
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
