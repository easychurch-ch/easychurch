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

            @if ($manage)
                <details class="chat-new" @if ($errors->any() && old('_form') === 'new') open @endif>
                    <summary>+ Kanal einrichten</summary>
                    <form method="post" action="{{ route('chat.channels.store') }}" class="chat-form">
                        @csrf
                        <input type="hidden" name="_form" value="new">
                        <label>Name <input type="text" name="name" required maxlength="80" value="{{ old('_form') === 'new' ? old('name') : '' }}"></label>
                        <label>Art <select name="type">@foreach ($types as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select></label>
                        <label>Beschreibung <input type="text" name="description" maxlength="255" value="{{ old('_form') === 'new' ? old('description') : '' }}"></label>
                        <button class="btn btn-dark">Anlegen</button>
                    </form>
                </details>
            @endif
            @if ($errors->any())
                <div class="flash flash-err" role="alert">{{ $errors->first() }}</div>
            @endif
        </aside>

        <section class="chat-main card">
            @if ($channel)
                <header class="chat-head">
                    <div>
                        <h2 class="chat-title"><span class="chat-hash">{{ ['ideas' => '💡', 'tickets' => '🎫'][$channel->type] ?? '#' }}</span> {{ $channel->name }}</h2>
                        @if ($channel->description)<div class="muted small">{{ $channel->description }}</div>@endif
                    </div>
                    @if ($manage)
                        <details class="chat-edit">
                            <summary class="btn" title="Kanal bearbeiten">Bearbeiten</summary>
                            <div class="chat-pop">
                                <form method="post" action="{{ route('chat.channels.update', $channel->id) }}" class="chat-form">
                                    @csrf @method('PUT')
                                    <label>Name <input type="text" name="name" required maxlength="80" value="{{ $channel->name }}"></label>
                                    <label>Beschreibung <input type="text" name="description" maxlength="255" value="{{ $channel->description }}"></label>
                                    <button class="btn btn-dark">Speichern</button>
                                </form>
                                <form method="post" action="{{ route('chat.channels.destroy', $channel->id) }}" onsubmit="return confirm('Den Kanal «{{ $channel->name }}» mit allen Beiträgen löschen? Das lässt sich nicht rückgängig machen.')">
                                    @csrf @method('DELETE')
                                    <button class="btn" style="margin-top:8px">Kanal löschen</button>
                                </form>
                            </div>
                        </details>
                    @endif
                </header>

                @if ($channel->type === 'ideas')
                    @include('chat._ideas')
                @elseif ($channel->type === 'tickets')
                    @include('chat._tickets')
                @else
                    @include('chat._chat')
                @endif
            @else
                <div class="pad"><p class="muted">Es gibt noch keinen Kanal.@if ($manage) Richte links den ersten ein.@endif</p></div>
            @endif
        </section>
    </div>
@endsection
