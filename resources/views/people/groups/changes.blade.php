@extends('layouts.app')

@section('title', 'Rollen und Teams bestätigen')

@section('content')
    <a class="back" href="{{ route('people.groups') }}">← Gruppen</a>
    <div class="page-head">
        <div>
            <h1>Rollen und Teams bestätigen</h1>
            <p class="muted">Angestellte wünschen sich Änderungen bei «Ist eine Rolle», «Ist ein Team» und der Basisrolle einer Gruppe. Erst mit deiner Freigabe gelten sie.</p>
        </div>
    </div>
    <section class="card pad">
        @forelse ($rows as $r)
            @php $c = json_decode($r->changes, true) ?: []; @endphp
            <div class="actions" style="align-items:center;gap:12px;padding:8px 0;border-bottom:1px solid var(--line)">
                <div style="flex:1">
                    <a href="{{ route('people.groups.show', $r->group_id) }}"><b>{{ $r->name }}</b></a>
                    <div class="small">Wunsch: @include('people.groups._settings', ['s' => $c])</div>
                    <div class="muted small">Heute: @include('people.groups._settings', ['s' => ['is_role' => (bool) $r->is_role, 'is_team' => (bool) $r->is_team, 'grants_level' => $r->grants_level]])</div>
                    <div class="muted small">gewünscht von {{ $r->by ?? '–' }} am {{ \Illuminate\Support\Carbon::parse($r->created_at)->format('d.m.Y') }}</div>
                </div>
                <form method="post" action="{{ route('people.groups.changes.approve', $r->id) }}">@csrf <button class="btn btn-dark">Freigeben</button></form>
                <form method="post" action="{{ route('people.groups.changes.reject', $r->id) }}">@csrf <button class="btn">Ablehnen</button></form>
            </div>
        @empty
            <p class="muted">Keine offenen Wünsche.</p>
        @endforelse
    </section>
@endsection
