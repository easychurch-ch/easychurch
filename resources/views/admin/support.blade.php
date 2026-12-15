@extends('layouts.app')

@section('title', 'Austausch-Kanäle')

@section('content')
    <h1>Austausch-Kanäle</h1>
    <p class="muted" style="margin-bottom:16px">Kanäle einrichten, umbenennen und löschen. Bei Ticket-Kanälen kommen die Kategorien dazu: Die Gruppe oder das Team einer Kategorie bearbeitet deren Tickets; ohne Gruppe nur der Administrator.</p>
    @if ($errors->any())<div class="flash flash-err" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

    <section class="card pad" style="margin-bottom:16px">
        <h2>Neuer Kanal</h2>
        <form method="post" action="{{ route('chat.channels.store') }}" class="cat-row">
            @csrf
            <input type="text" name="name" required maxlength="80" placeholder="Name" aria-label="Name" value="{{ old('name') }}">
            <select name="type" aria-label="Art">@foreach ($types as $k => $label)<option value="{{ $k }}" @selected(old('type') === $k)>{{ $label }}</option>@endforeach</select>
            <input type="text" name="description" maxlength="255" placeholder="Beschreibung" aria-label="Beschreibung" value="{{ old('description') }}">
            <button class="btn btn-dark">Anlegen</button>
        </form>
    </section>

    @foreach ($channels as $channel)
        <section class="card pad" style="margin-bottom:16px">
            <h2><a href="{{ route('chat.show', $channel->slug) }}">{{ $channel->name }}</a> <small class="muted">{{ $types[$channel->type] ?? $channel->type }}</small></h2>
            <form method="post" action="{{ route('chat.channels.update', $channel->id) }}" class="cat-row">
                @csrf @method('PUT')
                <input type="text" name="name" value="{{ $channel->name }}" required maxlength="80" aria-label="Name">
                <input type="text" name="description" value="{{ $channel->description }}" maxlength="255" placeholder="Beschreibung" aria-label="Beschreibung">
                <button class="btn">Speichern</button>
                <button class="btn" form="ch-del-{{ $channel->id }}" data-confirm="Den Kanal «{{ $channel->name }}» mit allen Beiträgen löschen? Das lässt sich nicht rückgängig machen.">Kanal löschen</button>
            </form>
            <form id="ch-del-{{ $channel->id }}" method="post" action="{{ route('chat.channels.destroy', $channel->id) }}">@csrf @method('DELETE')</form>

            @if ($channel->type === 'tickets')
                <h3 style="margin:16px 0 4px">Kategorien und Moderatoren</h3>
                @foreach ($categories[$channel->id] ?? [] as $c)
                    <form method="post" action="{{ route('chat.categories.update', $c->id) }}" class="cat-row">
                        @csrf @method('PUT')
                        <input type="text" name="name" value="{{ $c->name }}" required maxlength="80" aria-label="Kategorie">
                        <select name="moderator_group_id" aria-label="Moderatoren">
                            <option value="">– nur Administrator –</option>
                            @foreach ($groups as $g)<option value="{{ $g->id }}" @selected($c->moderator_group_id === $g->id)>{{ $g->name }}</option>@endforeach
                        </select>
                        <button class="btn">Speichern</button>
                        @if (! $c->is_default)
                            <button class="btn" form="cat-del-{{ $c->id }}" data-confirm="Kategorie löschen? Ihre Tickets wandern in die Standardkategorie.">Löschen</button>
                        @else<span class="muted small">Standard</span>@endif
                    </form>
                    @if (! $c->is_default)<form id="cat-del-{{ $c->id }}" method="post" action="{{ route('chat.categories.destroy', $c->id) }}">@csrf @method('DELETE')</form>@endif
                @endforeach
                <form method="post" action="{{ route('chat.categories.store', $channel->slug) }}" class="cat-row">
                    @csrf
                    <input type="text" name="name" required maxlength="80" placeholder="Neue Kategorie" aria-label="Neue Kategorie">
                    <select name="moderator_group_id" aria-label="Moderatoren">
                        <option value="">– nur Administrator –</option>
                        @foreach ($groups as $g)<option value="{{ $g->id }}">{{ $g->name }}</option>@endforeach
                    </select>
                    <button class="btn">Kategorie anlegen</button>
                </form>
            @endif
        </section>
    @endforeach
@endsection
