@extends('layouts.app')

@section('title', 'Meine Gruppen')

@section('content')
    <div class="page-head">
        <div>
            <h1>Meine Gruppen</h1>
            <p class="muted">Gruppen und Kleingruppen, in denen du als Leiter oder Stellvertreter eingetragen bist. Du siehst die Mitglieder, trägst sie aus und schlägst neue Personen vor; das Sekretariat bestätigt die Aufnahme.</p>
        </div>
    </div>
    <div class="grid">
        <section class="card pad">
            <h2>Gruppen</h2>
            @forelse ($groups as $g)
                <p><a href="{{ route('people.groups.show', $g->id) }}"><b>{{ $g->name }}</b></a> <span class="tag">{{ $g->members }} {{ $g->members == 1 ? 'Mitglied' : 'Mitglieder' }}</span>@if (($pending[$g->id] ?? 0) > 0) <span class="tag">{{ $pending[$g->id] }} offen</span>@endif</p>
            @empty
                <p class="muted">Du leitest keine Gruppe.</p>
            @endforelse
        </section>
        <section class="card pad">
            <h2>Kleingruppen</h2>
            @forelse ($small as $g)
                <p><a href="{{ route('people.small.show', $g->id) }}"><b>{{ $g->name }}</b></a> <span class="tag">{{ $g->members }} {{ $g->members == 1 ? 'Mitglied' : 'Mitglieder' }}</span>@if (($pending[$g->id] ?? 0) > 0) <span class="tag">{{ $pending[$g->id] }} offen</span>@endif</p>
            @empty
                <p class="muted">Du leitest keine Kleingruppe.</p>
            @endforelse
        </section>
    </div>
@endsection
