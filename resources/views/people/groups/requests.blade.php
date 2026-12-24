@extends('layouts.app')

@section('title', 'Aufnahmen bestätigen')

@section('content')
    <a class="back" href="{{ route('people.groups') }}">← Gruppen</a>
    <div class="page-head">
        <div>
            <h1>Aufnahmen bestätigen</h1>
            <p class="muted">Gruppenleitungen schlagen neue Mitglieder vor. Erst mit deiner Bestätigung gehört die Person zur Gruppe, und die Leitung sieht ihre Daten (ohne sensible Felder).</p>
        </div>
    </div>
    @if ($errors->any())<div class="flash flash-err" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
    <section class="card pad">
        @forelse ($rows as $r)
            <div class="actions" style="align-items:center;gap:12px;padding:8px 0;border-bottom:1px solid var(--line)">
                <div style="flex:1">
                    <a href="{{ route('people.show', $r->person_id) }}"><b>{{ $r->first_name }} {{ $r->last_name }}</b></a>
                    → <a href="{{ $r->kind === 'small' ? route('people.small.show', $r->target_id) : route('people.groups.show', $r->target_id) }}">{{ $r->target }}</a>@if ($r->kind === 'small') <span class="tag">Kleingruppe</span>@endif
                    <div class="muted small">vorgeschlagen von {{ $r->by ?? '–' }} am {{ \Illuminate\Support\Carbon::parse($r->created_at)->format('d.m.Y') }}</div>
                </div>
                <form method="post" action="{{ route('people.groups.requests.approve', $r->id) }}">@csrf <button class="btn btn-dark">Bestätigen</button></form>
                <form method="post" action="{{ route('people.groups.requests.reject', $r->id) }}">@csrf <button class="btn">Ablehnen</button></form>
            </div>
        @empty
            <p class="muted">Keine offenen Vorschläge.</p>
        @endforelse
    </section>
@endsection
