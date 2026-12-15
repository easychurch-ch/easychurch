@extends('layouts.app')

@section('title', 'Support-Kategorien')

@section('content')
    <h1>Support-Kategorien</h1>
    <p class="muted" style="margin-bottom:16px">Kategorien und Moderatoren der Support-Tickets. Die Gruppe oder das Team einer Kategorie bearbeitet deren Tickets (Status ändern, kommentieren). Ohne Gruppe bearbeitet nur der Administrator.</p>
    @if ($errors->any())<div class="flash flash-err" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

    @forelse ($channels as $channel)
        <section class="card pad" style="margin-bottom:16px">
            <h2>{{ $channel->name }}</h2>
            @foreach ($categories[$channel->id] ?? [] as $c)
                <form method="post" action="{{ route('chat.categories.update', $c->id) }}" class="cat-row">
                    @csrf @method('PUT')
                    <input type="text" name="name" value="{{ $c->name }}" required maxlength="80" aria-label="Name">
                    <select name="moderator_group_id" aria-label="Moderatoren">
                        <option value="">– nur Administrator –</option>
                        @foreach ($groups as $g)<option value="{{ $g->id }}" @selected($c->moderator_group_id === $g->id)>{{ $g->name }}</option>@endforeach
                    </select>
                    <button class="btn">Speichern</button>
                    @if (! $c->is_default)
                        <button class="btn" form="cat-del-{{ $c->id }}" onclick="return confirm('Kategorie löschen? Ihre Tickets wandern in die Standardkategorie.')">Löschen</button>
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
                <button class="btn btn-dark">Anlegen</button>
            </form>
        </section>
    @empty
        <p class="muted">Es gibt keinen Ticket-Kanal.</p>
    @endforelse
@endsection
