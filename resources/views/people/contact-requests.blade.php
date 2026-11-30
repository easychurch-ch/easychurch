@extends('layouts.app')

@section('title', 'Kontaktanfragen')

@section('content')
    <a class="back" href="{{ route('people.index') }}">← Personen</a>
    <div class="page-head">
        <div>
            <h1>Kontaktanfragen</h1>
            <p class="muted">Mitarbeiter möchten die E-Mail-Adresse und Handynummer von Personen sehen, die noch kein Konto haben und deshalb nicht selbst gefragt werden können. Gibst du frei, sieht der Anfragende diese Angaben in der Personensuche.</p>
        </div>
    </div>
    @forelse ($rows as $r)
        <section class="card pad" style="margin-bottom:16px">
            <h2 style="margin-bottom:4px"><a href="{{ route('people.show', $r->person_id) }}">{{ $r->person }}</a></h2>
            <p class="muted small">Angefragt von <b>{{ $r->requester }}</b> am {{ \Illuminate\Support\Carbon::parse($r->created_at)->format('d.m.Y H:i') }}</p>
            @if ($r->contacts)
                <p class="small" style="margin:8px 0">Freigegeben würden:
                    @foreach ($r->contacts as $c)<span class="tag">{{ $c->type === 'email' ? 'E-Mail' : 'Handy' }}: {{ $c->value }}</span>@endforeach
                </p>
            @else
                <p class="small muted" style="margin:8px 0">Bei dieser Person ist keine E-Mail-Adresse und keine Handynummer erfasst.</p>
            @endif
            <div class="actions" style="margin-top:10px">
                <form method="post" action="{{ route('people.contact-requests.decide', [$r->id, 'approve']) }}">@csrf <button class="btn btn-dark">Freigeben</button></form>
                <form method="post" action="{{ route('people.contact-requests.decide', [$r->id, 'reject']) }}">@csrf <button class="btn">Ablehnen</button></form>
            </div>
        </section>
    @empty
        <p class="muted">Keine offenen Kontaktanfragen.</p>
    @endforelse
@endsection
