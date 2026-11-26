@extends('layouts.app')

@section('title', 'Änderungen bestätigen')

@section('content')
    <a class="back" href="{{ route('people.index') }}">← Personen</a>
    <div class="page-head">
        <div>
            <h1>Änderungen bestätigen</h1>
            <p class="muted">Personen haben ihre Kontakt- und Adressdaten selbst geändert. Erst mit deiner Bestätigung werden sie in die Datenbank übernommen.</p>
        </div>
    </div>
    @forelse ($rows as $r)
        <section class="card pad" style="margin-bottom:16px">
            <h2><a href="{{ route('people.show', $r->person_id) }}">{{ $r->first_name }} {{ $r->last_name }}</a></h2>
            <p class="muted small">Gestellt am {{ \Illuminate\Support\Carbon::parse($r->created_at)->format('d.m.Y H:i') }}@if ($r->by) von {{ $r->by }}@endif</p>
            <table class="data">
                <thead><tr><th>Feld</th><th>Bisher</th><th>Neu</th></tr></thead>
                <tbody>
                    @foreach ($r->changes as $f => $new)
                        <tr><td>{{ \App\Support\PersonChanges::FIELDS[$f] ?? $f }}</td><td>{{ $r->current[$f] !== '' ? $r->current[$f] : '–' }}</td><td><b>{{ $new !== '' ? $new : '(entfernen)' }}</b></td></tr>
                    @endforeach
                </tbody>
            </table>
            <div class="actions" style="margin-top:10px">
                <form method="post" action="{{ route('people.changes.approve', $r->id) }}">@csrf <button class="btn btn-dark">Übernehmen</button></form>
                <form method="post" action="{{ route('people.changes.reject', $r->id) }}">@csrf <button class="btn">Ablehnen</button></form>
            </div>
        </section>
    @empty
        <p class="muted">Keine offenen Änderungen.</p>
    @endforelse
@endsection
